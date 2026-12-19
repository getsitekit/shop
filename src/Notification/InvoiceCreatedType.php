<?php

declare(strict_types=1);

namespace Sitekit\Shop\Notification;

use Sitekit\Contracts\Notification\NotificationTypeContract;

/**
 * 新发票申请：通知有发票管理权限的管理员。
 */
final class InvoiceCreatedType extends AbstractShopNotificationType implements NotificationTypeContract
{
    #[\Override]
    public function key(): string
    {
        return 'shop.invoice.created';
    }

    #[\Override]
    public function label(): string
    {
        return 'sitekit-shop.notification.invoice_created';
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{title: string, body: string, url: string}
     */
    #[\Override]
    public function render(array $payload): array
    {
        return [
            'title' => (string) __('sitekit-shop.notification.invoice_created_title'),
            'body' => (string) __('sitekit-shop.notification.invoice_created_body', [
                '%order_no%' => (string) ($payload['order_no'] ?? ''),
                '%title%' => (string) ($payload['invoice_title'] ?? ''),
                '%amount%' => (string) ($payload['amount_display'] ?? ''),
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
        $id = (int) ($payload['invoice_id'] ?? 0);

        return $id > 0 ? 'invoice:'.$id.':'.$this->eventKey() : parent::dedupeKey($payload);
    }

    #[\Override]
    protected function eventKey(): string
    {
        return 'created';
    }
}
