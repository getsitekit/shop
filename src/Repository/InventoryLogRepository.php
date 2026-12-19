<?php

declare(strict_types=1);

namespace Sitekit\Shop\Repository;

use Sitekit\SDK\Persistence\EntityQuery;
use Sitekit\Shop\Model\InventoryLog;

/**
 * 库存流水仓储。
 *
 * @extends ShopRepository<InventoryLog>
 */
final class InventoryLogRepository extends ShopRepository
{
    #[\Override]
    protected function entityClass(): string
    {
        return InventoryLog::class;
    }

    /**
     * 追加一条库存流水。
     */
    public function record(
        int $skuId,
        string $type,
        int $quantity,
        int $stockBefore,
        int $stockAfter,
        int $orderId = 0,
        string $note = ''
    ): InventoryLog {
        /** @var InventoryLog $log */
        $log = $this->create([
            'sku_id' => $skuId,
            'order_id' => $orderId,
            'type' => $type,
            'quantity' => $quantity,
            'stock_before' => $stockBefore,
            'stock_after' => $stockAfter,
            'note' => $note,
        ]);

        $this->save($log);

        return $log;
    }

    /**
     * @return array<int, InventoryLog>
     */
    public function findBySku(int $skuId, int $limit = 50): array
    {
        /** @var array<int, InventoryLog> $logs */
        $logs = array_values($this->query()
            ->where(['sku_id' => $skuId])
            ->orderBy('id', 'DESC')
            ->limit($limit)
            ->get());

        return $logs;
    }

    /**
     * 后台筛选：变动类型、时间区间与 SKU 关键词。
     *
     * @param array<string, mixed> $filter
     */
    public function filteredQuery(array $filter): EntityQuery
    {
        $query = $this->query();

        $type = trim((string) ($filter['type'] ?? ''));

        if ($type !== '') {
            $query->where(['type = ?'], [$type]);
        }

        $from = trim((string) ($filter['date_from'] ?? ''));

        if ($from !== '') {
            $query->where(['created >= ?'], [$from.' 00:00:00']);
        }

        $to = trim((string) ($filter['date_to'] ?? ''));

        if ($to !== '') {
            $query->where(['created <= ?'], [$to.' 23:59:59']);
        }

        $search = trim((string) ($filter['search'] ?? ''));

        if ($search !== '') {
            $skuTable = $this->connection()->table('shop_product_sku');
            $like = '%'.$search.'%';
            $query->where(
                ['sku_id IN (SELECT id FROM '.$skuTable.' WHERE sku_code LIKE ? OR title LIKE ?)'],
                [$like, $like]
            );
        }

        return $query;
    }

    /**
     * @param array<string, mixed> $filter
     * @return array<int, InventoryLog>
     */
    public function filtered(array $filter, int $limit = 20, int $offset = 0): array
    {
        /** @var array<int, InventoryLog> $logs */
        $logs = array_values($this->filteredQuery($filter)
            ->related('sku')
            ->orderBy('id', 'DESC')
            ->limit($limit)
            ->offset($offset)
            ->get());

        return $logs;
    }

    /**
     * @param array<string, mixed> $filter
     */
    public function countFiltered(array $filter): int
    {
        return $this->filteredQuery($filter)->count();
    }
}
