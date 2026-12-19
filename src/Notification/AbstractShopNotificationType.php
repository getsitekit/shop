<?php

declare(strict_types=1);

namespace Sitekit\Shop\Notification;

use Sitekit\Contracts\Notification\NotificationTypeContract;

/**
 * 商店通知类型的公共部分：分类、默认渠道与去重键。
 */
abstract class AbstractShopNotificationType implements NotificationTypeContract
{
    #[\Override]
    public function category(): string
    {
        return 'shop';
    }

    /**
     * @return list<string>
     */
    #[\Override]
    public function defaultChannels(): array
    {
        return ['database', 'mail'];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[\Override]
    public function dedupeKey(array $payload): string
    {
        $orderId = (int) ($payload['order_id'] ?? 0);

        if ($orderId <= 0) {
            return '';
        }

        $key = 'order:'.$orderId.':'.$this->eventKey();

        // 同一订单可能发生多次部分退款，按金额区分。
        $refundAmount = (int) ($payload['refund_amount'] ?? 0);

        if ($refundAmount > 0) {
            $key .= ':'.$refundAmount;
        }

        return $key;
    }

    /**
     * 同一订单上的事件段，用于去重。
     */
    abstract protected function eventKey(): string;
}
