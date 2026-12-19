<?php

declare(strict_types=1);

namespace Sitekit\Shop\Repository;

use Sitekit\Shop\Model\Refund;

/**
 * 退款仓储。
 *
 * @extends ShopRepository<Refund>
 */
final class RefundRepository extends ShopRepository
{
    #[\Override]
    protected function entityClass(): string
    {
        return Refund::class;
    }

    public function findByRefundNo(string $refundNo): ?Refund
    {
        /** @var Refund|null $refund */
        $refund = $this->query()->where(['refund_no' => $refundNo])->first();

        return $refund;
    }

    /**
     * @return array<int, Refund>
     */
    public function findByOrder(int $orderId): array
    {
        /** @var array<int, Refund> $refunds */
        $refunds = array_values($this->query()
            ->where(['order_id' => $orderId])
            ->orderBy('id', 'ASC')
            ->get());

        return $refunds;
    }

    /**
     * 客户提交且尚未处理的退款申请。
     */
    public function findPendingByOrder(int $orderId): ?Refund
    {
        /** @var Refund|null $refund */
        $refund = $this->query()
            ->where(['order_id' => $orderId, 'status' => Refund::STATUS_PENDING])
            ->orderBy('id', 'ASC')
            ->first();

        return $refund;
    }
}
