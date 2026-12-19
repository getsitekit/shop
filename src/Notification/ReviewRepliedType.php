<?php

declare(strict_types=1);

namespace Sitekit\Shop\Notification;

use Sitekit\Contracts\Notification\NotificationTypeContract;

/**
 * 评价回复：通知评价客户。
 */
final class ReviewRepliedType extends AbstractShopNotificationType implements NotificationTypeContract
{
    #[\Override]
    public function key(): string
    {
        return 'shop.review.replied';
    }

    #[\Override]
    public function label(): string
    {
        return 'sitekit-shop.notification.review_replied';
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{title: string, body: string, url: string}
     */
    #[\Override]
    public function render(array $payload): array
    {
        return [
            'title' => (string) __('sitekit-shop.notification.review_replied_title'),
            'body' => (string) __('sitekit-shop.notification.review_replied_body', [
                '%order_no%' => (string) ($payload['order_no'] ?? ''),
                '%reply%' => (string) ($payload['reply'] ?? ''),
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
        $id = (int) ($payload['review_id'] ?? 0);

        return $id > 0
            ? 'review:'.$id.':'.$this->eventKey().':'.(string) ($payload['replied_at'] ?? '')
            : parent::dedupeKey($payload);
    }

    #[\Override]
    protected function eventKey(): string
    {
        return 'replied';
    }
}
