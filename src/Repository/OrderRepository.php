<?php

declare(strict_types=1);

namespace Sitekit\Shop\Repository;

use Sitekit\SDK\Persistence\EntityQuery;
use Sitekit\Shop\Model\Order;

/**
 * 订单仓储。
 *
 * @extends ShopRepository<Order>
 */
final class OrderRepository extends ShopRepository
{
    #[\Override]
    protected function entityClass(): string
    {
        return Order::class;
    }

    public function findByOrderNo(string $orderNo): ?Order
    {
        /** @var Order|null $order */
        $order = $this->query()->where(['order_no' => $orderNo])->first();

        return $order;
    }

    public function findByIdempotencyKey(string $key): ?Order
    {
        /** @var Order|null $order */
        $order = $this->query()->where(['idempotency_key' => $key])->first();

        return $order;
    }

    public function findByQueryToken(string $token): ?Order
    {
        /** @var Order|null $order */
        $order = $this->query()->where(['query_token' => $token])->first();

        return $order;
    }

    /**
     * @return array<int, Order>
     */
    public function findByUser(int $userId, int $limit = 20, int $offset = 0): array
    {
        /** @var array<int, Order> $orders */
        $orders = array_values($this->query()
            ->where(['user_id' => $userId])
            ->orderBy('id', 'DESC')
            ->limit($limit)
            ->offset($offset)
            ->get());

        return $orders;
    }

    /**
     * @return array<int, Order>
     */
    public function recent(int $limit = 20): array
    {
        /** @var array<int, Order> $orders */
        $orders = array_values($this->query()
            ->orderBy('id', 'DESC')
            ->limit($limit)
            ->get());

        return $orders;
    }

    /**
     * 超时未支付的订单。
     *
     * @return array<int, Order>
     */
    public function expiredPending(string $before, int $limit = 200): array
    {
        /** @var array<int, Order> $orders */
        $orders = array_values($this->query()
            ->where(['status = ? AND created < ?'], [Order::STATUS_PENDING_PAYMENT, $before])
            ->orderBy('id', 'ASC')
            ->limit($limit)
            ->get());

        return $orders;
    }

    /**
     * 后台筛选：状态、支付方式、下单日期、配送日期与关键词。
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

        $method = trim((string) ($filter['payment_method'] ?? ''));

        if ($method !== '') {
            $query->where(['payment_method = ?'], [$method]);
        }

        $search = trim((string) ($filter['search'] ?? ''));

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($query) use ($like): void {
                $query->orWhere(['order_no LIKE ?'], [$like])
                    ->orWhere(['contact_name LIKE ?'], [$like])
                    ->orWhere(['contact_phone LIKE ?'], [$like]);
            });
        }

        $from = trim((string) ($filter['date_from'] ?? ''));

        if ($from !== '') {
            $query->where(['created >= ?'], [$from.' 00:00:00']);
        }

        $to = trim((string) ($filter['date_to'] ?? ''));

        if ($to !== '') {
            $query->where(['created <= ?'], [$to.' 23:59:59']);
        }

        $delivery = trim((string) ($filter['delivery_date'] ?? ''));

        if ($delivery !== '') {
            $query->where(['delivery_date = ?'], [$delivery]);
        }

        return $query;
    }

    /**
     * @param array<string, mixed> $filter
     * @return array<int, Order>
     */
    public function filtered(array $filter, int $limit = 20, int $offset = 0): array
    {
        /** @var array<int, Order> $orders */
        $orders = array_values($this->filteredQuery($filter)
            ->orderBy('id', 'DESC')
            ->limit($limit)
            ->offset($offset)
            ->get());

        return $orders;
    }

    /**
     * @param array<string, mixed> $filter
     */
    public function countFiltered(array $filter): int
    {
        return $this->filteredQuery($filter)->count();
    }
}
