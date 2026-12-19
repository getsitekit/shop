<?php

declare(strict_types=1);

namespace Sitekit\Shop\Repository;

use Sitekit\Shop\Model\OrderItem;

/**
 * 订单项仓储。
 *
 * @extends ShopRepository<OrderItem>
 */
final class OrderItemRepository extends ShopRepository
{
    #[\Override]
    protected function entityClass(): string
    {
        return OrderItem::class;
    }

    /**
     * @return array<int, OrderItem>
     */
    public function findByOrder(int $orderId): array
    {
        /** @var array<int, OrderItem> $items */
        $items = array_values($this->query()
            ->where(['order_id' => $orderId])
            ->orderBy('id', 'ASC')
            ->get());

        return $items;
    }
}
