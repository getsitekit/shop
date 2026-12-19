<?php

declare(strict_types=1);

namespace Sitekit\Shop\Notification;

use Sitekit\Contracts\Notification\NotificationTypeContract;

/**
 * 订单发货：通知下单客户。
 */
final class OrderShippedType extends AbstractShopNotificationType implements NotificationTypeContract
{
    #[\Override]
    public function key(): string
    {
        return 'shop.order.shipped';
    }

    #[\Override]
    public function label(): string
    {
        return 'sitekit-shop.notification.shipped';
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{title: string, body: string, url: string}
     */
    #[\Override]
    public function render(array $payload): array
    {
        return [
            'title' => (string) __('sitekit-shop.notification.shipped_title'),
            'body' => (string) __('sitekit-shop.notification.shipped_body', [
                '%order_no%' => (string) ($payload['order_no'] ?? ''),
                '%company%' => (string) ($payload['tracking_company'] ?? ''),
                '%no%' => (string) ($payload['tracking_no'] ?? ''),
            ]),
            'url' => (string) ($payload['url'] ?? ''),
        ];
    }

    #[\Override]
    protected function eventKey(): string
    {
        return 'shipped';
    }
}
