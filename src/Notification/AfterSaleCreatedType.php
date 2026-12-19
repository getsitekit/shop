<?php

declare(strict_types=1);

namespace Sitekit\Shop\Notification;

use Sitekit\Contracts\Notification\NotificationTypeContract;

/**
 * 新售后工单：通知有售后管理权限的管理员。
 */
final class AfterSaleCreatedType extends AbstractShopNotificationType implements NotificationTypeContract
{
    #[\Override]
    public function key(): string
    {
        return 'shop.after_sale.created';
    }

    #[\Override]
    public function label(): string
    {
        return 'sitekit-shop.notification.after_sale_created';
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{title: string, body: string, url: string}
     */
    #[\Override]
    public function render(array $payload): array
    {
        return [
            'title' => (string) __('sitekit-shop.notification.after_sale_created_title'),
            'body' => (string) __('sitekit-shop.notification.after_sale_created_body', [
                '%order_no%' => (string) ($payload['order_no'] ?? ''),
                '%ticket_no%' => (string) ($payload['ticket_no'] ?? ''),
                '%reason%' => (string) ($payload['reason'] ?? ''),
            ]),
            'url' => (string) ($payload['url'] ?? ''),
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[\Override]
    public function dedupeKey(array $payload): string
    {
        $id = (int) ($payload['after_sale_id'] ?? 0);

        return $id > 0 ? 'after_sale:'.$id.':'.$this->eventKey() : parent::dedupeKey($payload);
    }

    #[\Override]
    protected function eventKey(): string
    {
        return 'created';
    }
}
