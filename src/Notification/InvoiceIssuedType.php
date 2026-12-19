<?php

declare(strict_types=1);

namespace Sitekit\Shop\Notification;

use Sitekit\Contracts\Notification\NotificationTypeContract;

/**
 * 发票已开具：通知申请客户。
 */
final class InvoiceIssuedType extends AbstractShopNotificationType implements NotificationTypeContract
{
    #[\Override]
    public function key(): string
    {
        return 'shop.invoice.issued';
    }

    #[\Override]
    public function label(): string
    {
        return 'sitekit-shop.notification.invoice_issued';
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{title: string, body: string, url: string}
     */
    #[\Override]
    public function render(array $payload): array
    {
        return [
            'title' => (string) __('sitekit-shop.notification.invoice_issued_title'),
            'body' => (string) __('sitekit-shop.notification.invoice_issued_body', [
                '%order_no%' => (string) ($payload['order_no'] ?? ''),
                '%invoice_no%' => (string) ($payload['invoice_no'] ?? ''),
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

        return $id > 0
            ? 'invoice:'.$id.':'.$this->eventKey().':'.(string) ($payload['status'] ?? '')
            : parent::dedupeKey($payload);
    }

    #[\Override]
    protected function eventKey(): string
    {
        return 'issued';
    }
}
