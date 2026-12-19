<?php

declare(strict_types=1);

namespace Sitekit\Shop\Notification;

use Sitekit\Contracts\Notification\NotificationTypeContract;

/**
 * 售后状态更新：通知工单客户。
 */
final class AfterSaleUpdatedType extends AbstractShopNotificationType implements NotificationTypeContract
{
    #[\Override]
    public function key(): string
    {
        return 'shop.after_sale.updated';
    }

    #[\Override]
    public function label(): string
    {
        return 'sitekit-shop.notification.after_sale_updated';
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{title: string, body: string, url: string}
     */
    #[\Override]
    public function render(array $payload): array
    {
        return [
            'title' => (string) __('sitekit-shop.notification.after_sale_updated_title'),
            'body' => (string) __('sitekit-shop.notification.after_sale_updated_body', [
                '%ticket_no%' => (string) ($payload['ticket_no'] ?? ''),
                '%status%' => (string) ($payload['status_label'] ?? ''),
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

        return $id > 0
            ? 'after_sale:'.$id.':'.$this->eventKey().':'.(string) ($payload['status'] ?? '')
            : parent::dedupeKey($payload);
    }

    #[\Override]
    protected function eventKey(): string
    {
        return 'updated';
    }
}
