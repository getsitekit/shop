<?php

declare(strict_types=1);

namespace Sitekit\Shop\Repository;

use Sitekit\Shop\Model\Payment;

/**
 * 支付记录仓储。
 *
 * @extends ShopRepository<Payment>
 */
final class PaymentRepository extends ShopRepository
{
    #[\Override]
    protected function entityClass(): string
    {
        return Payment::class;
    }

    /**
     * @return array<int, Payment>
     */
    public function findByOrder(int $orderId): array
    {
        /** @var array<int, Payment> $payments */
        $payments = array_values($this->query()
            ->where(['order_id' => $orderId])
            ->orderBy('id', 'ASC')
            ->get());

        return $payments;
    }

    public function findConfirmedByOrder(int $orderId): ?Payment
    {
        /** @var Payment|null $payment */
        $payment = $this->query()
            ->where(['order_id' => $orderId, 'status' => Payment::STATUS_CONFIRMED])
            ->first();

        return $payment;
    }

    public function findPendingByOrder(int $orderId): ?Payment
    {
        /** @var Payment|null $payment */
        $payment = $this->query()
            ->where(['order_id' => $orderId, 'status' => Payment::STATUS_PENDING])
            ->orderBy('id', 'DESC')
            ->first();

        return $payment;
    }

    public function findLatestByOrder(int $orderId): ?Payment
    {
        /** @var Payment|null $payment */
        $payment = $this->query()
            ->where(['order_id' => $orderId])
            ->orderBy('id', 'DESC')
            ->first();

        return $payment;
    }
}
