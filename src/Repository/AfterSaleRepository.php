<?php

declare(strict_types=1);

namespace Sitekit\Shop\Repository;

use Sitekit\SDK\Persistence\EntityQuery;
use Sitekit\Shop\Model\AfterSale;

/**
 * 售后工单仓储。
 *
 * @extends ShopRepository<AfterSale>
 */
final class AfterSaleRepository extends ShopRepository
{
    #[\Override]
    protected function entityClass(): string
    {
        return AfterSale::class;
    }

    public function findByTicketNo(string $ticketNo): ?AfterSale
    {
        /** @var AfterSale|null $ticket */
        $ticket = $this->query()->where(['ticket_no' => $ticketNo])->first();

        return $ticket;
    }

    /**
     * @return array<int, AfterSale>
     */
    public function findByOrder(int $orderId): array
    {
        /** @var array<int, AfterSale> $tickets */
        $tickets = array_values($this->query()
            ->where(['order_id' => $orderId])
            ->orderBy('id', 'DESC')
            ->get());

        return $tickets;
    }

    /**
     * @return array<int, AfterSale>
     */
    public function findByUser(int $userId, int $limit = 20, int $offset = 0): array
    {
        /** @var array<int, AfterSale> $tickets */
        $tickets = array_values($this->query()
            ->where(['user_id' => $userId])
            ->related('order')
            ->orderBy('id', 'DESC')
            ->limit($limit)
            ->offset($offset)
            ->get());

        return $tickets;
    }

    public function countByUser(int $userId): int
    {
        return $this->query()->where(['user_id' => $userId])->count();
    }

    public function findDetailed(int $id): ?AfterSale
    {
        /** @var AfterSale|null $ticket */
        $ticket = $this->query()
            ->where(['id' => $id])
            ->related('order', 'user', 'messages')
            ->first();

        return $ticket;
    }

    /**
     * 后台筛选：状态、类型与关键词（工单号 / 原因 / 描述）。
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
                $query->orWhere(['ticket_no LIKE ?'], [$like])
                    ->orWhere(['reason LIKE ?'], [$like])
                    ->orWhere(['description LIKE ?'], [$like]);
            });
        }

        return $query;
    }

    /**
     * @param array<string, mixed> $filter
     * @return array<int, AfterSale>
     */
    public function filtered(array $filter, int $limit = 20, int $offset = 0): array
    {
        /** @var array<int, AfterSale> $tickets */
        $tickets = array_values($this->filteredQuery($filter)
            ->related('order', 'user')
            ->orderBy('id', 'DESC')
            ->limit($limit)
            ->offset($offset)
            ->get());

        return $tickets;
    }

    /**
     * @param array<string, mixed> $filter
     */
    public function countFiltered(array $filter): int
    {
        return $this->filteredQuery($filter)->count();
    }
}
