<?php

declare(strict_types=1);

namespace Sitekit\Shop\Notification;

use Sitekit\Contracts\Notification\NotificationTypeContract;

/**
 * 新评价：通知有评价管理权限的管理员。
 */
final class ReviewCreatedType extends AbstractShopNotificationType implements NotificationTypeContract
{
    #[\Override]
    public function key(): string
    {
        return 'shop.review.created';
    }

    #[\Override]
    public function label(): string
    {
        return 'sitekit-shop.notification.review_created';
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{title: string, body: string, url: string}
     */
    #[\Override]
    public function render(array $payload): array
    {
        return [
            'title' => (string) __('sitekit-shop.notification.review_created_title'),
            'body' => (string) __('sitekit-shop.notification.review_created_body', [
                '%order_no%' => (string) ($payload['order_no'] ?? ''),
                '%rating%' => (string) ($payload['rating'] ?? ''),
                '%author%' => (string) ($payload['author'] ?? ''),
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

        return $id > 0 ? 'review:'.$id.':'.$this->eventKey() : parent::dedupeKey($payload);
    }

    #[\Override]
    protected function eventKey(): string
    {
        return 'created';
    }
}
