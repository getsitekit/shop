<?php

declare(strict_types=1);

namespace Sitekit\Shop\Controller;

use Sitekit\Contracts\Http\AbortContract;
use Sitekit\Contracts\Http\Attribute\Request;
use Sitekit\Contracts\Http\Attribute\Route;
use Sitekit\Contracts\Taxonomy\TaxonomyManagerContract;
use Sitekit\Contracts\User\AccessRule;
use Sitekit\Shop\Model\Product;
use Sitekit\Shop\Model\ProductSku;
use Sitekit\Shop\Repository\ProductRepository;

/**
 * 商店后台页面：商品列表、商品编辑与分类管理。
 */
#[Route('/shop', name: 'shop/admin')]
#[AccessRule(admin: true)]
class ShopAdminController
{
    public function __construct(
        private readonly ProductRepository $products,
        private readonly TaxonomyManagerContract $taxonomy,
        private readonly AbortContract $abort
    ) {
    }

    /**
     * @param array<string, mixed>|null $filter
     * @param int|null $page
     * @return array<string, mixed>
     */
    #[AccessRule('shop.products.manage')]
    #[Request(['filter' => 'array', 'page' => 'int'])]
    public function productAction($filter = null, $page = null)
    {
        return [
            '$view' => [
                'title' => __('sitekit-shop.lib.products'),
                'name' => 'shop/admin/product-index.php',
            ],
            '$data' => [
                'statuses' => Product::statuses(),
                'config' => [
                    'filter' => (object) $filter,
                    'page' => $page,
                ],
            ],
        ];
    }

    /**
     * @param int $id
     * @return array<string, mixed>
     */
    #[Route('/product/edit', name: 'product/edit')]
    #[AccessRule('shop.products.manage')]
    #[Request(['id' => 'int'])]
    public function productEditAction($id = 0)
    {
        $product = $id ? $this->products->query()->where(['id' => $id])->related('skus')->first() : null;

        if ($id && !$product) {
            $this->abort->abort(404, __('sitekit-shop.lib.product_not_found'));
        }

        if (!$product) {
            $product = $this->products->create([
                'status' => Product::STATUS_DRAFT,
                'product_type' => Product::TYPE_PHYSICAL,
                'pricing_mode' => Product::PRICING_FIXED,
                'stock_mode' => Product::STOCK_FINITE,
                'fulfillment_type' => Product::FULFILLMENT_SHIPPING,
            ]);
        }

        return [
            '$view' => [
                'title' => $id ? __('sitekit-shop.lib.edit_product') : __('sitekit-shop.lib.add_product'),
                'name' => 'shop/admin/product-edit.php',
            ],
            '$data' => [
                'product' => $product,
                'statuses' => Product::statuses(),
                'productTypes' => Product::productTypes(),
                'pricingModes' => Product::pricingModes(),
                'stockModes' => Product::stockModes(),
                'fulfillmentTypes' => Product::fulfillmentTypes(),
                'units' => ProductSku::units(),
                'taxonomy' => $this->taxonomy->get('product_category'),
                'terms' => $this->taxonomy->getTerms('product_category'),
                'selection' => $this->taxonomy->getSelection('shop_product', (int) ($product->id ?? 0)),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[AccessRule('shop.categories.manage')]
    public function categoryAction()
    {
        return [
            '$view' => [
                'title' => __('sitekit-shop.lib.product_categories'),
                'name' => 'shop/admin/category.php',
            ],
            '$data' => [
                'taxonomy' => $this->taxonomy->get('product_category'),
                'terms' => $this->taxonomy->getTerms('product_category'),
            ],
        ];
    }
}
