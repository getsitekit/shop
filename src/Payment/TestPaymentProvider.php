<?php

declare(strict_types=1);

namespace Sitekit\Shop\Payment;

use Sitekit\Contracts\Extension\ModuleConfigContract;
use Sitekit\Contracts\Http\UrlGeneratorContract;
use Sitekit\Shop\Model\Order;
use Sitekit\Shop\Model\Payment;
use Sitekit\Shop\Repository\PaymentRepository;

/**
 * 测试在线支付通道。
 *
 * 仅用于开发、演示与联调：不产生真实扣款，回调直接确认支付。
 * 生产环境应在商店配置中关闭 payment.online.test.enabled。
 */
final class TestPaymentProvider implements PaymentProviderContract
{
    public function __construct(
        private readonly PaymentRepository $payments,
        private readonly ModuleConfigContract $config,
        private readonly UrlGeneratorContract $url
    ) {
    }

    public function name(): string
    {
        return Payment::PROVIDER_TEST;
    }

    public function supports(string $method): bool
    {
        return $method === Payment::METHOD_ONLINE;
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
            'provider' => Payment::PROVIDER_TEST,
            'method' => Payment::METHOD_ONLINE,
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
        $config = $this->config->for('shop');

        if (!(bool) $config->get('payment.online.test.enabled', false)) {
            throw new \RuntimeException(__('sitekit-shop.lib.online_test_disabled'));
        }

        return $this->url->route('shop/payment/test', [
            'token' => (string) $order->query_token,
        ]);
    }

    public function handleCallback(array $payload): array
    {
        $config = $this->config->for('shop');

        if (!(bool) $config->get('payment.online.test.enabled', false)) {
            throw new \RuntimeException(__('sitekit-shop.lib.online_test_disabled'));
        }

        return [
            'paid' => true,
            'order_no' => trim((string) ($payload['out_trade_no'] ?? '')),
            'transaction_no' => 'TEST-'.date('YmdHis').'-'.bin2hex(random_bytes(3)),
            'amount' => (int) ($payload['amount'] ?? 0),
            'paid_at' => (new \DateTime())->format('c'),
        ];
    }

    public function refund(Order $order, int $amount, array $options = []): array
    {
        return [
            'status' => 'completed',
            'provider' => Payment::PROVIDER_TEST,
            'amount' => $amount,
            'transaction_no' => 'TEST-REFUND-'.date('YmdHis').'-'.bin2hex(random_bytes(3)),
            'message' => __('sitekit-shop.lib.test_refund_completed'),
        ];
    }

    public function query(Order $order): array
    {
        $payment = $this->payments->findLatestByOrder((int) $order->id);

        return [
            'provider' => Payment::PROVIDER_TEST,
            'status' => $payment?->status ?? 'none',
            'payment_id' => (int) ($payment?->id ?? 0),
            'amount' => (int) ($payment?->amount ?? 0),
            'paid_amount' => (int) $order->paid_amount,
        ];
    }
}
