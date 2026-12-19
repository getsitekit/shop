<?php

declare(strict_types=1);

namespace Sitekit\Shop\Search;

use Sitekit\Contracts\Search\SearchFilterContract;
use Sitekit\Contracts\Search\SearchState;
use Sitekit\Shop\Model\ProductSku;
use Sitekit\Shop\Repository\SkuRepository;

/**
 * 价格过滤：filters[price] 支持 `10`（最低价）或 `10-50`（区间），单位为元。
 */
final class PriceFilter implements SearchFilterContract
{
    public function __construct(private readonly SkuRepository $skus)
    {
    }

    #[\Override]
    public function filter(SearchState $state, string $value, bool $negate = false): void
    {
        [$min, $max] = $this->parse($value);

        if ($min === null && $max === null) {
            return;
        }

        $conditions = ['status = ?'];
        $params = [ProductSku::STATUS_ENABLED];

        if ($min !== null) {
            $conditions[] = 'price >= ?';
            $params[] = $min;
        }

        if ($max !== null) {
            $conditions[] = 'price <= ?';
            $params[] = $max;
        }

        $ids = [];

        foreach ($this->skus->query()->where($conditions, $params)->get() as $sku) {
            $ids[(int) $sku->product_id] = true;
        }

        $ids = array_keys($ids);

        if ($ids === []) {
            if (!$negate) {
                $state->where('1 = 0');
            }

            return;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $not = $negate ? 'NOT ' : '';

        $state->where('id '.$not.'IN ('.$placeholders.')', $ids);
    }

    /**
     * @return array{0: int|null, 1: int|null} 单位：分
     */
    private function parse(string $value): array
    {
        $value = trim($value);

        if ($value === '') {
            return [null, null];
        }

        $parts = explode('-', $value, 2);
        $min = $this->cents($parts[0]);
        $max = isset($parts[1]) ? $this->cents($parts[1]) : null;

        if ($min !== null && $max !== null && $min > $max) {
            [$min, $max] = [$max, $min];
        }

        return [$min, $max];
    }

    private function cents(string $value): ?int
    {
        $value = trim($value);

        return is_numeric($value) ? max(0, (int) round((float) $value * 100)) : null;
    }
}
