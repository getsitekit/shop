<?php

declare(strict_types=1);

namespace Sitekit\Shop\Search;

use Sitekit\Contracts\Search\SearchFilterContract;
use Sitekit\Contracts\Search\SearchState;
use Sitekit\Shop\Model\Product;
use Sitekit\Shop\Model\ProductSku;
use Sitekit\Shop\Repository\SkuRepository;

/**
 * 可售过滤：filters[available]=1 时只保留有库存或无限库存的商品。
 */
final class AvailableFilter implements SearchFilterContract
{
    public function __construct(private readonly SkuRepository $skus)
    {
    }

    #[\Override]
    public function filter(SearchState $state, string $value, bool $negate = false): void
    {
        if (trim($value) === '' || trim($value) === '0') {
            return;
        }

        $ids = [];

        foreach ($this->skus->query()
            ->where(['status = ?', 'stock > 0'], [ProductSku::STATUS_ENABLED])
            ->get() as $sku) {
            $ids[(int) $sku->product_id] = true;
        }

        $ids = array_keys($ids);
        $modes = [Product::STOCK_UNLIMITED, Product::STOCK_PREORDER];

        if ($ids === []) {
            $state->where(['stock_mode IN (?, ?)'], $modes);

            return;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $state->where(
            '(stock_mode IN (?, ?) OR id IN ('.$placeholders.'))',
            [...$modes, ...$ids]
        );
    }
}
