<?php

declare(strict_types=1);

namespace Sitekit\Shop\Notification;

use Sitekit\Contracts\Notification\NotificationTypeContract;

/**
 * 评价审核结果：通知评价客户。
 */
final class ReviewModeratedType extends AbstractShopNotificationType implements NotificationTypeContract
{
    #[\Override]
    public function key(): string
    {
        return 'shop.review.moderated';
    }

    #[\Override]
    public function label(): string
    {
        return 'sitekit-shop.notification.review_moderated';
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{title: string, body: string, url: string}
     */
    #[\Override]
    public function render(array $payload): array
    {
        return [
            'title' => (string) __('sitekit-shop.notification.review_moderated_title'),
            'body' => (string) __('sitekit-shop.notification.review_moderated_body', [
                '%order_no%' => (string) ($payload['order_no'] ?? ''),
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
        $id = (int) ($payload['review_id'] ?? 0);

        return $id > 0
            ? 'review:'.$id.':'.$this->eventKey().':'.(string) ($payload['status'] ?? '')
            : parent::dedupeKey($payload);
    }

    #[\Override]
    protected function eventKey(): string
    {
        return 'moderated';
    }
}
