<?php

declare(strict_types=1);

namespace Sitekit\Shop\Notification;

use Sitekit\Contracts\Notification\NotificationTypeContract;

/**
 * 新订单：通知有订单管理权限的管理员。
 */
final class NewOrderType extends AbstractShopNotificationType implements NotificationTypeContract
{
    #[\Override]
    public function key(): string
    {
        return 'shop.order.created';
    }

    #[\Override]
    public function label(): string
    {
        return 'sitekit-shop.notification.new_order';
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{title: string, body: string, url: string}
     */
    #[\Override]
    public function render(array $payload): array
    {
        return [
            'title' => (string) __('sitekit-shop.notification.new_order_title'),
            'body' => (string) __('sitekit-shop.notification.new_order_body', [
                '%order_no%' => (string) ($payload['order_no'] ?? ''),
                '%total%' => (string) ($payload['total_display'] ?? ''),
                '%contact%' => (string) ($payload['contact_name'] ?? ''),
            ]),
            'url' => (string) ($payload['url'] ?? ''),
        ];
    }

    #[\Override]
    protected function eventKey(): string
    {
        return 'created';
    }
}
