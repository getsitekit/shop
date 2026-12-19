<?php

declare(strict_types=1);

namespace Sitekit\Shop\Service;

use Sitekit\Shop\Model\Order;
use Sitekit\Shop\Model\OrderEvent;
use Sitekit\Shop\Repository\OrderEventRepository;
use Sitekit\Shop\Repository\OrderRepository;

/**
 * 订单状态机：集中定义合法流转并记录订单事件。
 */
class OrderStateMachine
{
    /**
     * 允许的状态流转。
     *
     * @var array<string, array<int, string>>
     */
    private const array TRANSITIONS = [
        Order::STATUS_PENDING_PAYMENT => [Order::STATUS_PAID, Order::STATUS_CANCELLED, Order::STATUS_REFUND_PENDING],
        Order::STATUS_PAID => [Order::STATUS_PROCESSING, Order::STATUS_CANCELLED, Order::STATUS_REFUND_PENDING],
        Order::STATUS_PROCESSING => [Order::STATUS_SHIPPED, Order::STATUS_CANCELLED, Order::STATUS_REFUND_PENDING],
        Order::STATUS_SHIPPED => [Order::STATUS_COMPLETED, Order::STATUS_REFUND_PENDING],
        Order::STATUS_COMPLETED => [Order::STATUS_REFUND_PENDING],
        Order::STATUS_CANCELLED => [],
        Order::STATUS_REFUND_PENDING => [Order::STATUS_REFUNDED, Order::STATUS_PARTIALLY_REFUNDED, Order::STATUS_PAID],
        Order::STATUS_REFUNDED => [],
        Order::STATUS_PARTIALLY_REFUNDED => [Order::STATUS_REFUND_PENDING],
    ];

    public function __construct(
        private readonly OrderRepository $orders,
        private readonly OrderEventRepository $events
    ) {
    }

    public function can(Order $order, string $to): bool
    {
        $from = (string) $order->status;

        return $from === $to || in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    /**
     * 执行状态流转；非法流转抛出 InvalidArgumentException。
     */
    public function transition(Order $order, string $to, int $actorId = 0, string $message = ''): Order
    {
        $from = (string) $order->status;

        if (!$this->can($order, $to)) {
            throw new \InvalidArgumentException(__('sitekit-shop.lib.invalid_transition', [
                '%from%' => __('sitekit-shop.lib.order_status.'.$from),
                '%to%' => __('sitekit-shop.lib.order_status.'.$to),
            ]));
        }

        if ($from === $to) {
            return $order;
        }

        $now = new \DateTime();
        $order->status = $to;

        match ($to) {
            Order::STATUS_PAID => $order->paid_at ??= $now,
            Order::STATUS_SHIPPED => $order->shipped_at = $now,
            Order::STATUS_COMPLETED => $order->completed_at = $now,
            Order::STATUS_CANCELLED => $order->cancelled_at = $now,
            default => null,
        };

        $this->orders->save($order);

        if ($message === '') {
            $message = __('sitekit-shop.lib.order_status.'.$to);
        }

        $this->events->record(
            (int) $order->id,
            $this->eventType($to),
            $from,
            $to,
            $message,
            $actorId
        );

        return $order;
    }

    protected function eventType(string $to): string
    {
        return match ($to) {
            Order::STATUS_PAID => OrderEvent::TYPE_PAID,
            Order::STATUS_SHIPPED => OrderEvent::TYPE_SHIPPED,
            Order::STATUS_COMPLETED => OrderEvent::TYPE_COMPLETED,
            Order::STATUS_CANCELLED => OrderEvent::TYPE_CANCELLED,
            Order::STATUS_REFUND_PENDING,
            Order::STATUS_REFUNDED,
            Order::STATUS_PARTIALLY_REFUNDED => OrderEvent::TYPE_REFUNDED,
            default => OrderEvent::TYPE_STATUS_CHANGED,
        };
    }
}
