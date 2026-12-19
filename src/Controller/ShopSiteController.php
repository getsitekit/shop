<?php

declare(strict_types=1);

namespace Sitekit\Shop\Controller;

use Sitekit\Contracts\Extension\ModuleConfigContract;
use Sitekit\Contracts\Http\AbortContract;
use Sitekit\Contracts\Http\Attribute\Request;
use Sitekit\Contracts\Http\Attribute\Route;
use Sitekit\Contracts\Http\UrlGeneratorContract;
use Sitekit\Contracts\Taxonomy\TaxonomyManagerContract;
use Sitekit\Contracts\Taxonomy\TermContract;
use Sitekit\Contracts\Taxonomy\TermRepositoryContract;
use Sitekit\Shop\Model\Payment;
use Sitekit\Shop\Model\Product;
use Sitekit\Shop\Model\ProductSku;
use Sitekit\Shop\Repository\OrderRepository;
use Sitekit\Shop\Repository\ProductRepository;
use Sitekit\Shop\Service\CheckoutService;
use Sitekit\Shop\Service\PaymentService;
use Sitekit\Shop\Service\ReviewService;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * 前台商店：商品列表、分类、搜索、详情与购物车页。
 */
class ShopSiteController
{
    public function __construct(
        private readonly ProductRepository $products,
        private readonly TaxonomyManagerContract $taxonomy,
        private readonly TermRepositoryContract $terms,
        private readonly OrderRepository $orders,
        private readonly CheckoutService $checkout,
        private readonly PaymentService $payments,
        private readonly ReviewService $reviews,
        private readonly ModuleConfigContract $config,
        private readonly UrlGeneratorContract $url,
        private readonly AbortContract $abort
    ) {
    }

    /**
     * @param int $page
     * @return array<string, mixed>
     */
    #[Route('/')]
    #[Route('/page/{page}', name: 'page', requirements: ['page' => '\d+'])]
    public function indexAction($page = 1)
    {
        return $this->listing($page, 'shop/page', [], __('sitekit-shop.lib.products'));
    }

    /**
     * @param string $slug
     * @param int $page
     * @return array<string, mixed>
     */
    #[Route('/category/{slug}', name: 'category')]
    #[Route('/category/{slug}/page/{page}', name: 'category/page', requirements: ['page' => '\d+'])]
    public function categoryAction($slug = '', $page = 1)
    {
        if (!$term = $this->terms->findBySlug('product_category', (string) $slug)) {
            $this->abort->abort(404, __('sitekit-shop.lib.category_not_found'));
        }

        return $this->listing($page, 'shop/category/page', ['slug' => $slug], (string) $term->getTitle(), $term);
    }

    /**
     * @param string $q
     * @param int $page
     * @return array<string, mixed>
     */
    #[Route('/search', name: 'search')]
    #[Route('/search/page/{page}', name: 'search/page', requirements: ['page' => '\d+'])]
    #[Request(['q' => 'string'])]
    public function searchAction($q = '', $page = 1)
    {
        return $this->listing($page, 'shop/search/page', ['q' => (string) $q], __('sitekit-shop.lib.search_results'), null, (string) $q);
    }

    /**
     * @return array<string, mixed>
     */
    #[Route('/cart', name: 'cart')]
    #[Request(['cache' => false])]
    public function cartAction()
    {
        return [
            '$view' => [
                'title' => __('sitekit-shop.lib.cart'),
                'name' => 'shop/cart.php',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[Route('/checkout', name: 'checkout')]
    #[Request(['cache' => false])]
    public function checkoutAction()
    {
        $checkout = $this->checkout->quote();

        // 结算需登录时直接跳转登录页，避免游客填写完表单才被接口拒绝。
        if (($checkout['config']['require_login'] ?? false) && !($checkout['config']['is_authenticated'] ?? false)) {
            return new RedirectResponse($this->url->route('user/login', [
                'redirect' => $this->url->route('shop/checkout'),
            ]));
        }

        return [
            '$view' => [
                'title' => __('sitekit-shop.lib.checkout'),
                'name' => 'shop/checkout.php',
            ],
            'checkout' => $checkout,
            '$checkout' => $checkout,
        ];
    }

    /**
     * @param string $token
     * @return array<string, mixed>
     */
    #[Route('/order/{token}', name: 'order')]
    #[Request(['cache' => false])]
    public function orderAction($token = '')
    {
        $order = $this->orders->findByQueryToken((string) $token);

        if (!$order) {
            $this->abort->abort(404, __('sitekit-shop.lib.order_not_found'));
        }

        return [
            '$view' => [
                'title' => __('sitekit-shop.lib.order').' '.$order->order_no,
                'name' => 'shop/order.php',
            ],
            'order' => $order,
            'snapshot' => $this->checkout->snapshot($order),
        ];
    }

    /**
     * 订单支付页：线下收款信息与凭证上传。
     *
     * @param string $token
     * @return array<string, mixed>
     */
    #[Route('/order/{token}/pay', name: 'payment')]
    #[Request(['cache' => false])]
    public function paymentAction($token = '')
    {
        $order = $this->orders->findByQueryToken((string) $token);

        if (!$order) {
            $this->abort->abort(404, __('sitekit-shop.lib.order_not_found'));
        }

        $config = $this->config->for('shop');
        $manual = (array) $config->get('payment.manual', []);
        $outstanding = $order->outstandingAmount();
        $isCod = $order->payment_method === Payment::METHOD_COD;

        $payload = [
            'order' => [
                'id' => (int) $order->id,
                'order_no' => (string) $order->order_no,
                'status' => (string) $order->status,
                'status_label' => __('sitekit-shop.lib.order_status.'.$order->status),
                'total' => (int) $order->total,
                'paid_amount' => (int) $order->paid_amount,
                'outstanding' => $outstanding,
                'payment_method' => (string) $order->payment_method,
                'payment_method_label' => __('sitekit-shop.lib.payment_method.'.$order->payment_method),
                'is_cod' => $isCod,
                'is_paid' => $outstanding <= 0,
                'order_url' => $this->url->route('shop/order', ['token' => (string) $order->query_token]),
            ],
            'manual' => [
                'bank' => [
                    'account_name' => (string) ($manual['bank']['account_name'] ?? ''),
                    'bank_name' => (string) ($manual['bank']['bank_name'] ?? ''),
                    'account_no' => (string) ($manual['bank']['account_no'] ?? ''),
                ],
                'wechat' => [
                    'account' => (string) ($manual['wechat']['account'] ?? ''),
                ],
                'instructions' => (string) ($manual['instructions'] ?? ''),
            ],
            'currency' => (string) $config->get('currency', 'CNY'),
            'online' => [
                'enabled' => $order->payment_method === Payment::METHOD_ONLINE && $outstanding > 0,
                'provider' => (string) $order->payment_provider,
                'is_test' => (string) $order->payment_provider === Payment::PROVIDER_TEST,
                'pay_url' => 'api/shop/payment/online/'.rawurlencode((string) $order->query_token),
            ],
            'payments' => $this->payments->payments($order),
            'upload_url' => 'api/shop/payment/voucher/'.rawurlencode((string) $order->query_token),
        ];

        return [
            '$view' => [
                'title' => __('sitekit-shop.lib.payment').' '.$order->order_no,
                'name' => 'shop/payment.php',
            ],
            'payment' => $payload,
            '$shopPayment' => $payload,
        ];
    }

    /**
     * @param string $slug
     * @return array<string, mixed>
     */
    #[Route('/{slug}', name: 'product')]
    public function productAction($slug = '')
    {
        /** @var Product|null $product */
        $product = $this->products->query()
            ->where(['slug = ?', 'status = ?'], [(string) $slug, Product::STATUS_PUBLISHED])
            ->related('skus')
            ->first();

        if (!$product) {
            $this->abort->abort(404, __('sitekit-shop.lib.product_not_found'));
        }

        $skus = [];
        $cover = (string) $product->get('cover', '');

        $gallery = $product->get('gallery', []);
        $gallery = is_array($gallery) ? array_values(array_filter($gallery, 'is_string')) : [];

        if ($cover !== '') {
            $gallery = array_values(array_unique(array_merge([$cover], $gallery)));
        }

        $detailImages = $product->get('detail_images', []);
        $detailImages = is_array($detailImages) ? array_values(array_filter($detailImages, 'is_string')) : [];

        foreach ($product->skus ?? [] as $sku) {
            if (!$sku->isEnabled()) {
                continue;
            }

            $sku->product = $product;
            $available = $sku->availableStock();

            $skus[] = [
                'id' => (int) $sku->id,
                'title' => (string) $sku->title,
                'sku_code' => (string) $sku->sku_code,
                'price' => (int) $sku->price,
                'compare_price' => (int) $sku->compare_price,
                'unit' => (string) $sku->unit,
                'unit_label' => __('sitekit-shop.lib.unit.'.$sku->unit),
                'weight' => (int) $sku->weight,
                'available' => $available === PHP_INT_MAX ? 0 : $available,
                'in_stock' => $sku->isInStock(),
                'unlimited' => $available === PHP_INT_MAX,
            ];
        }

        $termLinks = [];

        foreach ($this->taxonomy->getEntityTerms('shop_product', (int) $product->id) as $term) {
            $termLinks[] = [
                'title' => (string) $term->getTitle(),
                'url' => $this->url->route('shop/category', ['slug' => $term->getSlug()]),
            ];
        }

        $description = (string) $product->seo_description;

        if ($description === '') {
            $description = trim(strip_tags((string) ($product->summary ?: $product->content)));
            $description = mb_substr($description, 0, 150);
        }

        return [
            '$view' => [
                'title' => (string) ($product->seo_title ?: $product->title),
                'name' => 'shop/product.php',
                'og:type' => 'product',
                'og:title' => (string) ($product->seo_title ?: $product->title),
                'og:description' => $description,
                'og:image' => $cover !== '' ? $this->url->getStatic($cover, [], 0) : false,
            ],
            'shopProduct' => $payload = [
                'product' => [
                    'id' => (int) $product->id,
                    'title' => (string) $product->title,
                    'slug' => (string) $product->slug,
                    'cover' => $cover,
                    'gallery' => $gallery,
                    'detail_images' => $detailImages,
                    'summary' => (string) $product->summary,
                ],
                'skus' => $skus,
                'currency' => (string) $this->config->for('shop')->get('currency', 'CNY'),
                'weight_visible' => (bool) $this->config->for('shop')->get('profile.weight_pricing', true),
                'max_quantity' => (int) $this->config->for('shop')->get('cart.max_quantity', 99),
                'cart_url' => $this->url->route('shop/cart'),
            ],
            '$shopProduct' => $payload,
            'product' => $product,
            'productTerms' => $termLinks,
            'reviews' => $this->reviews->productReviews((int) $product->id),
            'reviewSummary' => $this->reviews->summary((int) $product->id),
            'categories' => $this->categories(),
        ];
    }

    /**
     * 商品列表：分类、搜索、分页共用。
     *
     * @param array<string, mixed> $pagerParams
     * @return array<string, mixed>
     */
    protected function listing($page, string $pageRoute, array $pagerParams, string $title, ?TermContract $term = null, string $search = '')
    {
        $page = max(1, (int) $page);
        $perPage = max(1, (int) $this->config->for('shop')->get('product.per_page', 12));
        $query = $this->products->query()->where(['status = ?'], [Product::STATUS_PUBLISHED]);

        if ($term) {
            $ids = $this->terms->findEntityIdsByTerm('shop_product', (int) $term->getId());
            $query = $ids === []
                ? $this->products->query()->where('1 = 0')
                : $this->products->query()->whereIn('id', $ids)->where(['status = ?'], [Product::STATUS_PUBLISHED]);
        }

        if ($search !== '') {
            $query->where(['title LIKE ?'], ['%'.$search.'%']);
        }

        $count = $query->count();
        $total = (int) ceil($count / $perPage);
        $page = max(1, min(max(1, $total), $page));

        /** @var array<int, Product> $products */
        $products = array_values($query
            ->related('skus')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->orderBy('priority', 'DESC')
            ->orderBy('id', 'DESC')
            ->get());

        $items = array_map(fn (Product $product): array => $this->summarize($product), $products);

        return [
            '$view' => [
                'title' => $title,
                'name' => 'shop/index.php',
            ],
            'products' => $items,
            'category' => $term,
            'search' => $search,
            'categories' => $this->categories(),
            'currency' => (string) $this->config->for('shop')->get('currency', 'CNY'),
            'total' => $total,
            'page' => $page,
            'pager' => ['route' => $pageRoute, 'params' => $pagerParams],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function summarize(Product $product): array
    {
        $prices = [];
        $inStock = false;

        foreach ($product->skus ?? [] as $sku) {
            if (!$sku->isEnabled()) {
                continue;
            }

            $sku->product = $product;
            $prices[] = (int) $sku->price;

            if ($sku->isInStock()) {
                $inStock = true;
            }
        }

        $first = null;

        foreach ($product->skus ?? [] as $sku) {
            if ($sku->isEnabled()) {
                $first = $sku;
                break;
            }
        }

        return [
            'id' => (int) $product->id,
            'title' => (string) $product->title,
            'subtitle' => (string) $product->subtitle,
            'summary' => (string) $product->summary,
            'slug' => (string) $product->slug,
            'cover' => (string) $product->get('cover', ''),
            'url' => $this->url->route('shop/product', ['slug' => $product->slug]),
            'price_min' => $prices === [] ? 0 : min($prices),
            'price_max' => $prices === [] ? 0 : max($prices),
            'unit' => $first instanceof ProductSku ? (string) $first->unit : 'piece',
            'in_stock' => $inStock,
        ];
    }

    /**
     * 商品分类导航。
     *
     * @return array<int, array<string, mixed>>
     */
    protected function categories(): array
    {
        $categories = [];

        foreach ($this->taxonomy->getTerms('product_category') as $term) {
            if ((int) $term->getParentId() !== 0) {
                continue;
            }

            $categories[] = [
                'id' => (int) $term->getId(),
                'title' => (string) $term->getTitle(),
                'slug' => (string) $term->getSlug(),
                'url' => $this->url->route('shop/category', ['slug' => $term->getSlug()]),
            ];
        }

        return $categories;
    }
}
