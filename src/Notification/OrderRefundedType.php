<?php

declare(strict_types=1);

namespace Sitekit\Shop\Notification;

use Sitekit\Contracts\Notification\NotificationTypeContract;

/**
 * 订单退款：通知下单客户。
 */
final class OrderRefundedType extends AbstractShopNotificationType implements NotificationTypeContract
{
    #[\Override]
    public function key(): string
    {
        return 'shop.order.refunded';
    }

    #[\Override]
    public function label(): string
    {
        return 'sitekit-shop.notification.refunded';
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{title: string, body: string, url: string}
     */
    #[\Override]
    public function render(array $payload): array
    {
        return [
            'title' => (string) __('sitekit-shop.notification.refunded_title'),
            'body' => (string) __('sitekit-shop.notification.refunded_body', [
                '%order_no%' => (string) ($payload['order_no'] ?? ''),
                '%amount%' => (string) ($payload['refund_display'] ?? ''),
            ]),
            'url' => (string) ($payload['url'] ?? ''),
        ];
    }

    #[\Override]
    protected function eventKey(): string
    {
        return 'refunded';
    }
}
