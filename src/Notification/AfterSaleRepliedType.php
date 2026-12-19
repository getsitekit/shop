<?php

declare(strict_types=1);

namespace Sitekit\Shop\Notification;

use Sitekit\Contracts\Notification\NotificationTypeContract;

/**
 * 售后工单回复：商家回复通知客户，客户回复通知管理员。
 */
final class AfterSaleRepliedType extends AbstractShopNotificationType implements NotificationTypeContract
{
    #[\Override]
    public function key(): string
    {
        return 'shop.after_sale.replied';
    }

    #[\Override]
    public function label(): string
    {
        return 'sitekit-shop.notification.after_sale_replied';
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{title: string, body: string, url: string}
     */
    #[\Override]
    public function render(array $payload): array
    {
        $fromAdmin = (bool) ($payload['from_admin'] ?? false);

        return [
            'title' => (string) __($fromAdmin
                ? 'sitekit-shop.notification.after_sale_replied_by_admin_title'
                : 'sitekit-shop.notification.after_sale_replied_by_customer_title'),
            'body' => (string) __($fromAdmin
                ? 'sitekit-shop.notification.after_sale_replied_by_admin_body'
                : 'sitekit-shop.notification.after_sale_replied_by_customer_body', [
                    '%order_no%' => (string) ($payload['order_no'] ?? ''),
                    '%ticket_no%' => (string) ($payload['ticket_no'] ?? ''),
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
        $messageId = (int) ($payload['message_id'] ?? 0);

        if ($messageId > 0) {
            return 'after_sale_message:'.$messageId.':'.$this->eventKey();
        }

        $ticketId = (int) ($payload['after_sale_id'] ?? 0);

        return $ticketId > 0
            ? 'after_sale:'.$ticketId.':'.$this->eventKey().':'.(string) ($payload['created'] ?? '')
            : parent::dedupeKey($payload);
    }

    #[\Override]
    protected function eventKey(): string
    {
        return 'replied';
    }
}
