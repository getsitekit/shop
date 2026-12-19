<?php

declare(strict_types=1);

namespace Sitekit\Shop\Payment;

use Sitekit\Shop\Model\Order;
use Sitekit\Shop\Model\Payment;
use Sitekit\Shop\Repository\PaymentRepository;

/**
 * 线下人工支付：银行转账、微信转账与货到付款。
 *
 * 收款由后台人工确认；在线回调与自动退款不适用。
 */
class ManualProvider implements PaymentProviderContract
{
    public function __construct(private readonly PaymentRepository $payments)
    {
    }

    public function name(): string
    {
        return Payment::PROVIDER_MANUAL;
    }

    public function supports(string $method): bool
    {
        return in_array($method, [
            Payment::METHOD_BANK_TRANSFER,
            Payment::METHOD_WECHAT_TRANSFER,
            Payment::METHOD_COD,
        ], true);
    }

    public function create(Order $order): Payment
    {
        if ($payment = $this->payments->findPendingByOrder((int) $order->id)) {
            return $payment;
        }

        if ($payment = $this->payments->findConfirmedByOrder((int) $order->id)) {
            return $payment;
        }

        /** @var Payment $payment */
        $payment = $this->payments->create([
            'order_id' => (int) $order->id,
            'provider' => Payment::PROVIDER_MANUAL,
            'method' => (string) $order->payment_method,
            'status' => Payment::STATUS_PENDING,
            'amount' => max(0, $order->outstandingAmount()),
            'transaction_no' => '',
            'voucher_id' => 0,
            'note' => '',
        ]);

        $this->payments->save($payment);

        return $payment;
    }

    public function paymentUrl(Order $order, Payment $payment): string
    {
        throw new \LogicException('线下支付不支持收银台跳转。');
    }

    public function handleCallback(array $payload): array
    {
        throw new \LogicException('线下支付不支持异步回调。');
    }

    public function refund(Order $order, int $amount, array $options = []): array
    {
        return [
            'status' => 'manual',
            'requires_manual' => true,
            'amount' => $amount,
            'message' => __('sitekit-shop.lib.manual_refund_note'),
        ];
    }

    public function query(Order $order): array
    {
        $payment = $this->payments->findLatestByOrder((int) $order->id);

        return [
            'provider' => Payment::PROVIDER_MANUAL,
            'status' => $payment?->status ?? 'none',
            'payment_id' => (int) ($payment?->id ?? 0),
            'amount' => (int) ($payment?->amount ?? 0),
            'paid_amount' => (int) $order->paid_amount,
        ];
    }
}
