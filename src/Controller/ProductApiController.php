<?php

declare(strict_types=1);

namespace Sitekit\Shop\Controller;

use Sitekit\Contracts\Http\AbortContract;
use Sitekit\Contracts\Http\Attribute\Request;
use Sitekit\Contracts\Http\Attribute\Route;
use Sitekit\Contracts\Sanitizer\SanitizerManagerContract;
use Sitekit\Contracts\Taxonomy\TaxonomyManagerContract;
use Sitekit\Contracts\User\AccessRule;
use Sitekit\Shop\Model\InventoryLog;
use Sitekit\Shop\Model\Product;
use Sitekit\Shop\Model\ProductSku;
use Sitekit\Shop\Repository\InventoryLogRepository;
use Sitekit\Shop\Repository\ProductRepository;
use Sitekit\Shop\Repository\SkuRepository;

/**
 * 商品后台接口：列表、详情、保存（含 SKU）、删除与批量上下架。
 */
#[Route('/api/shop/product', name: 'shop/api/product')]
#[AccessRule('shop.products.manage')]
class ProductApiController
{
    public function __construct(
        private readonly ProductRepository $products,
        private readonly SkuRepository $skus,
        private readonly InventoryLogRepository $logs,
        private readonly TaxonomyManagerContract $taxonomy,
        private readonly SanitizerManagerContract $sanitizer,
        private readonly AbortContract $abort
    ) {
    }

    /**
     * @param array<string, mixed> $filter
     * @param int $page
     * @return array<string, mixed>
     */
    #[Route('/', methods: 'GET')]
    #[Request(['filter' => 'array', 'page' => 'int'])]
    public function indexAction($filter = [], $page = 0)
    {
        $filter = array_merge(['search' => '', 'status' => '', 'order' => 'id desc'], $filter);
        $query = $this->products->query();

        $search = trim((string) ($filter['search'] ?? ''));

        if ($search !== '') {
            $query->where(function ($query) use ($search) {
                $query->orWhere(['title LIKE :search', 'slug LIKE :search'], ['search' => "%{$search}%"]);
            });
        }

        if (($filter['status'] ?? '') !== '' && is_numeric($filter['status'])) {
            $query->where(['status' => (int) $filter['status']]);
        }

        $order = (string) ($filter['order'] ?? '');

        if (!preg_match('/^(title|status|priority|created|modified|id)\s(asc|desc)$/i', $order, $matches)) {
            $matches = [1 => 'id', 2 => 'desc'];
        }

        $limit = 20;
        $count = $query->count();
        $pages = (int) ceil($count / $limit);
        $page = max(0, min(max(0, $pages - 1), (int) $page));

        $products = array_values($query
            ->related('skus')
            ->offset($page * $limit)
            ->limit($limit)
            ->orderBy($matches[1], strtoupper($matches[2]) === 'ASC' ? 'ASC' : 'DESC')
            ->get());

        return ['products' => $products, 'pages' => $pages, 'count' => $count];
    }

    /**
     * @param int $id
     * @return array<string, mixed>
     */
    #[Route('/{id}', methods: 'GET', requirements: ['id' => '\d+'])]
    #[Request(['id' => 'int'])]
    public function getAction($id)
    {
        $product = $this->products->query()->where(['id' => $id])->related('skus')->first();

        if (!$product) {
            $this->abort->abort(404, __('sitekit-shop.lib.product_not_found'));
        }

        return [
            'product' => $product,
            'terms' => $this->taxonomy->getSelection('shop_product', (int) $product->id),
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @param int $id
     * @param array<string, mixed>|null $terms
     * @return array<string, mixed>
     */
    #[Route('/', methods: 'POST')]
    #[Route('/{id}', methods: 'POST', requirements: ['id' => '\d+'])]
    #[Request(['post' => 'array', 'id' => 'int', 'terms' => 'array'])]
    public function saveAction($data, $id = 0, $terms = null)
    {
        $product = $id ? $this->products->find($id) : null;

        if ($id && !$product) {
            $this->abort->abort(404, __('sitekit-shop.lib.product_not_found'));
        }

        if (!$product) {
            $product = $this->products->create();
        }

        $title = trim((string) ($data['title'] ?? ''));

        if ($title === '') {
            $this->abort->abort(400, __('sitekit-shop.lib.title_required'));
        }

        $slug = $this->sanitizer->apply($data['slug'] ?? $title, 'slugify');

        if (!is_string($slug) || $slug === '') {
            $this->abort->abort(400, __('core.lib.invalid_slug'));
        }

        if ($duplicate = $this->findBySlug($slug, (int) ($product->id ?? 0))) {
            $this->abort->abort(400, __('sitekit-shop.lib.duplicate_slug'));
        }

        $data['title'] = $title;
        $data['slug'] = $slug;
        $data['status'] = $this->option($data['status'] ?? Product::STATUS_DRAFT, Product::statuses(), Product::STATUS_DRAFT);
        $data['product_type'] = $this->option($data['product_type'] ?? Product::TYPE_PHYSICAL, Product::productTypes(), Product::TYPE_PHYSICAL);
        $data['pricing_mode'] = $this->option($data['pricing_mode'] ?? Product::PRICING_FIXED, Product::pricingModes(), Product::PRICING_FIXED);
        $data['stock_mode'] = $this->option($data['stock_mode'] ?? Product::STOCK_FINITE, Product::stockModes(), Product::STOCK_FINITE);
        $data['fulfillment_type'] = $this->option($data['fulfillment_type'] ?? Product::FULFILLMENT_SHIPPING, Product::fulfillmentTypes(), Product::FULFILLMENT_SHIPPING);
        $data['priority'] = (int) ($data['priority'] ?? 0);

        // SKU 与分类关联单独处理；时间戳由仓储维护，不采用客户端回传值。
        $skuRows = isset($data['skus']) && is_array($data['skus']) ? $data['skus'] : [];
        unset($data['skus'], $data['terms'], $data['created'], $data['modified']);

        $this->products->save($product, $data);

        $this->saveSkus((int) $product->id, $skuRows);

        if ($terms !== null) {
            $this->taxonomy->sync('shop_product', (int) $product->id, $this->selection($terms));
        }

        return [
            'message' => 'success',
            'product' => $this->products->query()->where(['id' => $product->id])->related('skus')->first(),
            'terms' => $this->taxonomy->getSelection('shop_product', (int) $product->id),
        ];
    }

    /**
     * @param int $id
     * @return array<string, string>
     */
    #[Route('/{id}', methods: 'DELETE', requirements: ['id' => '\d+'])]
    #[Request(['id' => 'int'])]
    public function deleteAction($id)
    {
        if ($product = $this->products->find($id)) {
            $this->taxonomy->deleteEntity('shop_product', (int) $product->id);

            foreach ($this->skus->findByProduct((int) $product->id) as $sku) {
                $this->skus->remove($sku);
            }

            $this->products->remove($product);
        }

        return ['message' => 'success'];
    }

    /**
     * @param array<int, int|string> $ids
     * @param int $status
     * @return array<string, string>
     */
    #[Route('/bulk', methods: 'POST')]
    #[Request(['ids' => 'int[]', 'status' => 'int'])]
    public function bulkStatusAction($ids = [], $status = 0)
    {
        if (!array_key_exists((int) $status, Product::statuses())) {
            $this->abort->abort(400, __('sitekit-shop.lib.invalid_status'));
        }

        foreach (array_filter($ids) as $id) {
            if ($product = $this->products->find((int) $id)) {
                $this->products->save($product, ['status' => (int) $status]);
            }
        }

        return ['message' => 'success'];
    }

    /**
     * @param array<int, int|string> $ids
     * @return array<string, string>
     */
    #[Route('/bulk', methods: 'DELETE')]
    #[Request(['ids' => 'array'])]
    public function bulkDeleteAction($ids = [])
    {
        foreach (array_filter($ids) as $id) {
            $this->deleteAction((int) $id);
        }

        return ['message' => 'success'];
    }

    /**
     * 嵌套保存 SKU：按 id 更新、无 id 新建、未提交的删除。
     *
     * @param array<int, mixed> $rows
     */
    protected function saveSkus(int $productId, array $rows): void
    {
        $existing = [];

        foreach ($this->skus->findByProduct($productId) as $sku) {
            $existing[(int) $sku->id] = $sku;
        }

        $kept = [];

        foreach ($rows as $index => $row) {
            if (!is_array($row)) {
                continue;
            }

            $sku = null;
            $id = (int) ($row['id'] ?? 0);

            if ($id && isset($existing[$id])) {
                $sku = $existing[$id];
            } elseif ($id) {
                continue;
            }

            if (!$sku) {
                $sku = $this->skus->create(['product_id' => $productId]);
            }

            $code = trim((string) ($row['sku_code'] ?? ''));

            if ($code === '') {
                $code = 'SKU-'.$productId.'-'.($index + 1);
            }

            $code = $this->uniqueCode($code, (int) ($sku->id ?? 0));

            // 额度变化时才重置当日剩余库存，避免编辑其他字段消耗已售出的当天额度。
            $dailyQuota = max(0, (int) ($row['daily_quota'] ?? ($row['daily_stock'] ?? 0)));
            $quotaChanged = $dailyQuota !== (int) $sku->daily_quota;
            $stockBefore = (int) $sku->stock;
            $stockAfter = max(0, (int) ($row['stock'] ?? 0));

            $this->skus->save($sku, [
                'product_id' => $productId,
                'sku_code' => $code,
                'title' => trim((string) ($row['title'] ?? '')),
                'price' => max(0, (int) ($row['price'] ?? 0)),
                'compare_price' => max(0, (int) ($row['compare_price'] ?? 0)),
                'cost_price' => max(0, (int) ($row['cost_price'] ?? 0)),
                'unit' => $this->option($row['unit'] ?? ProductSku::UNIT_PIECE, ProductSku::units(), ProductSku::UNIT_PIECE),
                'weight' => max(0, (int) ($row['weight'] ?? 0)),
                'stock' => $stockAfter,
                'daily_quota' => $dailyQuota,
                'daily_stock' => $quotaChanged ? $dailyQuota : (int) $sku->daily_stock,
                'daily_date' => $quotaChanged
                    ? ($dailyQuota > 0 ? date('Y-m-d') : '')
                    : (string) $sku->daily_date,
                'status' => (int) ($row['status'] ?? ProductSku::STATUS_ENABLED) === ProductSku::STATUS_ENABLED
                    ? ProductSku::STATUS_ENABLED
                    : ProductSku::STATUS_DISABLED,
                'priority' => (int) ($row['priority'] ?? $index),
            ]);

            if ($stockBefore !== $stockAfter) {
                $this->logs->record(
                    (int) $sku->id,
                    InventoryLog::TYPE_ADJUST,
                    $stockAfter - $stockBefore,
                    $stockBefore,
                    $stockAfter,
                    0,
                    __('sitekit-shop.lib.inventory_note_adjust')
                );
            }

            $kept[] = $sku;
        }

        foreach ($existing as $id => $sku) {
            if (!in_array($sku, $kept, true)) {
                $this->skus->remove($sku);
            }
        }
    }

    protected function findBySlug(string $slug, int $excludeId = 0): ?Product
    {
        $query = $this->products->query()->where(['slug' => $slug]);

        if ($excludeId) {
            $query->where(['id <> :exclude'], ['exclude' => $excludeId]);
        }

        return $query->first();
    }

    protected function uniqueCode(string $code, int $excludeId = 0): string
    {
        $base = $code;
        $suffix = 2;

        while ($duplicate = $this->skus->findByCode($code)) {
            if ((int) $duplicate->id === $excludeId) {
                break;
            }

            $code = $base.'-'.$suffix++;
        }

        return $code;
    }

    /**
     * 分类选择归一化为「词表 => 术语 ID」。
     *
     * @param array<string, mixed> $terms
     * @return array<string, array<int, int>>
     */
    protected function selection(array $terms): array
    {
        $ids = $terms['product_category'] ?? $terms;

        if (!is_array($ids)) {
            $ids = [];
        }

        return ['product_category' => array_values(array_filter(array_map('intval', $ids)))];
    }

    /**
     * 从枚举标签中校验取值。
     *
     * @param mixed $value
     * @param array<string|int, string> $options
     * @return mixed
     */
    protected function option($value, array $options, $default)
    {
        return array_key_exists($value, $options) ? $value : $default;
    }
}
