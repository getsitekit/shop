<?php

declare(strict_types=1);

namespace Sitekit\Shop\Repository;

use Sitekit\SDK\Persistence\EntityQuery;
use Sitekit\Shop\Model\Invoice;

/**
 * 发票申请仓储。
 *
 * @extends ShopRepository<Invoice>
 */
final class InvoiceRepository extends ShopRepository
{
    #[\Override]
    protected function entityClass(): string
    {
        return Invoice::class;
    }

    public function findByOrder(int $orderId): ?Invoice
    {
        /** @var Invoice|null $invoice */
        $invoice = $this->query()->where(['order_id' => $orderId])->first();

        return $invoice;
    }

    /**
     * 后台筛选：状态、类型与关键词（抬头 / 税号 / 发票号）。
     *
     * @param array<string, mixed> $filter
     */
    public function filteredQuery(array $filter): EntityQuery
    {
        $query = $this->query();

        $status = trim((string) ($filter['status'] ?? ''));

        if ($status !== '') {
            $query->where(['status = ?'], [$status]);
        }

        $type = trim((string) ($filter['type'] ?? ''));

        if ($type !== '') {
            $query->where(['type = ?'], [$type]);
        }

        $search = trim((string) ($filter['search'] ?? ''));

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($query) use ($like): void {
                $query->orWhere(['title LIKE ?'], [$like])
                    ->orWhere(['tax_no LIKE ?'], [$like])
                    ->orWhere(['invoice_no LIKE ?'], [$like]);
            });
        }

        return $query;
    }

    /**
     * @param array<string, mixed> $filter
     * @return array<int, Invoice>
     */
    public function filtered(array $filter, int $limit = 20, int $offset = 0): array
    {
        /** @var array<int, Invoice> $invoices */
        $invoices = array_values($this->filteredQuery($filter)
            ->related('order', 'user')
            ->orderBy('id', 'DESC')
            ->limit($limit)
            ->offset($offset)
            ->get());

        return $invoices;
    }

    /**
     * @param array<string, mixed> $filter
     */
    public function countFiltered(array $filter): int
    {
        return $this->filteredQuery($filter)->count();
    }
}
