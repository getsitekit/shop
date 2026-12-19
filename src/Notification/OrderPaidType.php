<?php

declare(strict_types=1);

namespace Sitekit\Shop\Notification;

use Sitekit\Contracts\Notification\NotificationTypeContract;

/**
 * 支付确认：通知下单客户。
 */
final class OrderPaidType extends AbstractShopNotificationType implements NotificationTypeContract
{
    #[\Override]
    public function key(): string
    {
        return 'shop.order.paid';
    }

    #[\Override]
    public function label(): string
    {
        return 'sitekit-shop.notification.paid';
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{title: string, body: string, url: string}
     */
    #[\Override]
    public function render(array $payload): array
    {
        return [
            'title' => (string) __('sitekit-shop.notification.paid_title'),
            'body' => (string) __('sitekit-shop.notification.paid_body', [
                '%order_no%' => (string) ($payload['order_no'] ?? ''),
                '%total%' => (string) ($payload['total_display'] ?? ''),
            ]),
            'url' => (string) ($payload['url'] ?? ''),
        ];
    }

    #[\Override]
    protected function eventKey(): string
    {
        return 'paid';
    }
}
