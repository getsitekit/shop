<?php

declare(strict_types=1);

namespace Sitekit\Shop\Repository;

use Sitekit\Shop\Model\OrderEvent;

/**
 * 订单事件仓储。
 *
 * @extends ShopRepository<OrderEvent>
 */
final class OrderEventRepository extends ShopRepository
{
    #[\Override]
    protected function entityClass(): string
    {
        return OrderEvent::class;
    }

    /**
     * @return array<int, OrderEvent>
     */
    public function findByOrder(int $orderId): array
    {
        /** @var array<int, OrderEvent> $events */
        $events = array_values($this->query()
            ->where(['order_id' => $orderId])
            ->orderBy('id', 'ASC')
            ->get());

        return $events;
    }

    /**
     * 追加一条订单事件。
     *
     * @param array<string, mixed> $data
     */
    public function record(
        int $orderId,
        string $type,
        string $fromStatus = '',
        string $toStatus = '',
        string $message = '',
        int $actorId = 0,
        array $data = []
    ): OrderEvent {
        /** @var OrderEvent $event */
        $event = $this->create([
            'order_id' => $orderId,
            'type' => $type,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'actor_id' => $actorId,
            'message' => $message,
            'data' => $data,
        ]);

        $this->save($event);

        return $event;
    }
}
