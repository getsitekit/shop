<?php

declare(strict_types=1);

namespace Sitekit\Shop\Service;

use Psr\Log\LoggerInterface;
use Sitekit\Contracts\Http\AbortContract;
use Sitekit\SDK\Persistence\DatabaseConnection;
use Sitekit\Shop\Model\Order;
use Sitekit\Shop\Model\OrderEvent;
use Sitekit\Shop\Model\Payment;
use Sitekit\Shop\Notification\ShopNotifier;
use Sitekit\Shop\Payment\AlipayProvider;
use Sitekit\Shop\Payment\ManualProvider;
use Sitekit\Shop\Payment\PaymentProviderContract;
use Sitekit\Shop\Payment\TestPaymentProvider;
use Sitekit\Shop\Repository\OrderEventRepository;
use Sitekit\Shop\Repository\OrderRepository;
use Sitekit\Shop\Repository\PaymentRepository;

/**
 * 支付编排：选择渠道、人工确认收款、上传凭证与审计记录。
 */
class PaymentService
{
    public function __construct(
        private readonly PaymentRepository $payments,
        private readonly OrderRepository $orders,
        private readonly OrderEventRepository $events,
        private readonly OrderStateMachine $state,
        private readonly ManualProvider $manual,
        private readonly AlipayProvider $alipay,
        private readonly TestPaymentProvider $test,
        private readonly DatabaseConnection $db,
        private readonly AbortContract $abort,
        private readonly LoggerInterface $logger,
        private readonly ShopNotifier $notifier
    ) {
    }

    public function provider(Order $order): PaymentProviderContract
    {
        return match ((string) $order->payment_provider) {
            Payment::PROVIDER_ALIPAY => $this->alipay,
            Payment::PROVIDER_TEST => $this->test,
            Payment::PROVIDER_MANUAL, '' => $this->manual,
            default => $this->abort->abort(400, __('sitekit-shop.lib.payment_provider_unsupported')),
        };
    }

    /**
     * 创建在线支付并返回收银台地址。
     *
     * @return array<string, mixed>
     */
    public function startOnline(Order $order): array
    {
        if ((string) $order->payment_method !== Payment::METHOD_ONLINE) {
            $this->abort->abort(400, __('sitekit-shop.lib.online_payment_unavailable'));
        }

        if (in_array((string) $order->status, [Order::STATUS_CANCELLED, Order::STATUS_REFUNDED], true)) {
            $this->abort->abort(400, __('sitekit-shop.lib.order_not_payable'));
        }

        if ($order->outstandingAmount() <= 0) {
            $this->abort->abort(400, __('sitekit-shop.lib.order_already_paid'));
        }

        $provider = $this->provider($order);
        $payment = $provider->create($order);

        try {
            $url = $provider->paymentUrl($order, $payment);
        } catch (\RuntimeException $error) {
            $this->abort->abort(400, $error->getMessage());
        }

        return [
            'url' => $url,
            'provider' => $provider->name(),
            'payment_id' => (int) $payment->id,
            'amount' => (int) $payment->amount,
        ];
    }

    /**
     * 处理在线支付回调：校验渠道结果并落账。
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function handleCallback(string $providerName, array $payload): array
    {
        $provider = match ($providerName) {
            Payment::PROVIDER_ALIPAY => $this->alipay,
            Payment::PROVIDER_TEST => $this->test,
            default => null,
        };

        if ($provider === null) {
            throw new \RuntimeException(__('sitekit-shop.lib.payment_provider_unsupported'));
        }

        $result = $provider->handleCallback($payload);

        if (!(bool) ($result['paid'] ?? false)) {
            return ['handled' => false, 'reason' => 'not_paid'];
        }

        $orderNo = trim((string) ($result['order_no'] ?? ''));
        $amount = (int) ($result['amount'] ?? 0);

        if ($orderNo === '' || $amount <= 0) {
            throw new \RuntimeException(__('sitekit-shop.lib.invalid_payment_amount'));
        }

        $order = $this->orders->findByOrderNo($orderNo);

        if ($order === null) {
            throw new \RuntimeException(__('sitekit-shop.lib.order_not_found'));
        }

        if (in_array((string) $order->status, [Order::STATUS_CANCELLED, Order::STATUS_REFUNDED], true)) {
            return ['handled' => false, 'reason' => 'closed'];
        }

        if ($order->outstandingAmount() <= 0) {
            return ['handled' => false, 'reason' => 'paid'];
        }

        if ($amount > $order->outstandingAmount()) {
            throw new \RuntimeException(__('sitekit-shop.lib.payment_amount_exceeds'));
        }

        $now = new \DateTime();
        $this->db->beginTransaction();

        try {
            $payment = $this->payments->findPendingByOrder((int) $order->id);

            if ($payment === null) {
                /** @var Payment $payment */
                $payment = $this->payments->create([
                    'order_id' => (int) $order->id,
                    'provider' => $providerName,
                    'method' => Payment::METHOD_ONLINE,
                    'status' => Payment::STATUS_PENDING,
                    'amount' => $amount,
                    'transaction_no' => '',
                    'voucher_id' => 0,
                    'note' => '',
                ]);
            }

            $payment->provider = $providerName;
            $payment->method = Payment::METHOD_ONLINE;
            $payment->status = Payment::STATUS_CONFIRMED;
            $payment->amount = $amount;
            $payment->transaction_no = (string) ($result['transaction_no'] ?? '');
            $payment->paid_at = $now;
            $payment->confirmed_at = $now;
            $payment->note = __('sitekit-shop.lib.online_payment_confirmed');

            $this->payments->save($payment);

            $order->paid_amount = (int) $order->paid_amount + $amount;

            if ($order->isPaid()) {
                $order->paid_at ??= $now;
            }

            if ((string) $order->status === Order::STATUS_PENDING_PAYMENT && $order->isPaid()) {
                $this->state->transition($order, Order::STATUS_PAID, 0, __('sitekit-shop.lib.payment_confirmed'));
            } else {
                $this->orders->save($order);
                $this->events->record(
                    (int) $order->id,
                    OrderEvent::TYPE_PAID,
                    (string) $order->status,
                    (string) $order->status,
                    __('sitekit-shop.lib.payment_confirmed'),
                    0
                );
            }

            $this->db->commit();
        } catch (\Throwable $error) {
            if ($this->db->isTransactionActive()) {
                $this->db->rollBack();
            }

            throw $error;
        }

        $this->logger->info('shop.payment.online_confirmed', [
            'order_id' => (int) $order->id,
            'order_no' => (string) $order->order_no,
            'provider' => $providerName,
            'amount' => $amount,
            'transaction_no' => (string) ($result['transaction_no'] ?? ''),
        ]);

        if ($order->isPaid()) {
            $this->notifier->orderPaid($order);
        }

        return [
            'handled' => true,
            'order_id' => (int) $order->id,
            'order_no' => (string) $order->order_no,
            'status' => (string) $order->status,
        ];
    }

    /**
     * 创建或复用待支付记录。
     */
    public function prepare(Order $order): Payment
    {
        return $this->provider($order)->create($order);
    }

    /**
     * 后台人工确认收款。
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function confirm(Order $order, array $data, int $actorId = 0): array
    {
        $status = (string) $order->status;

        if (in_array($status, [Order::STATUS_CANCELLED, Order::STATUS_REFUNDED], true)) {
            $this->abort->abort(400, __('sitekit-shop.lib.order_not_payable'));
        }

        $outstanding = $order->outstandingAmount();

        if ($outstanding <= 0) {
            $this->abort->abort(400, __('sitekit-shop.lib.order_already_paid'));
        }

        $amount = array_key_exists('amount', $data) ? (int) $data['amount'] : $outstanding;

        if ($amount <= 0) {
            $this->abort->abort(400, __('sitekit-shop.lib.invalid_payment_amount'));
        }

        if ($amount > $outstanding) {
            $this->abort->abort(400, __('sitekit-shop.lib.payment_amount_exceeds'));
        }

        $now = new \DateTime();
        $this->db->beginTransaction();

        try {
            // 复用客户上传凭证时创建的待确认记录，避免重复支付条目。
            $payment = $this->payments->findPendingByOrder((int) $order->id);

            if ($payment === null) {
                /** @var Payment $payment */
                $payment = $this->payments->create([
                    'order_id' => (int) $order->id,
                    'provider' => Payment::PROVIDER_MANUAL,
                    'method' => (string) $order->payment_method,
                    'status' => Payment::STATUS_PENDING,
                    'amount' => $amount,
                    'transaction_no' => '',
                    'voucher_id' => 0,
                    'note' => '',
                ]);
            }

            $voucher = trim((string) ($data['voucher'] ?? ''));

            $payment->provider = Payment::PROVIDER_MANUAL;
            $payment->method = (string) $order->payment_method;
            $payment->status = Payment::STATUS_CONFIRMED;
            $payment->amount = $amount;
            $payment->transaction_no = trim((string) ($data['transaction_no'] ?? ''));
            $payment->paid_at = $now;
            $payment->confirmed_by = $actorId;
            $payment->confirmed_at = $now;
            $payment->note = trim((string) ($data['note'] ?? ''));

            if ($voucher !== '') {
                $payment->set('voucher', $voucher);
            }

            $this->payments->save($payment);

            $order->paid_amount = (int) $order->paid_amount + $amount;

            if ($order->isPaid()) {
                $order->paid_at ??= $now;
            }

            if ($status === Order::STATUS_PENDING_PAYMENT && $order->isPaid()) {
                $this->state->transition($order, Order::STATUS_PAID, $actorId, __('sitekit-shop.lib.payment_confirmed'));
            } else {
                $this->orders->save($order);
                $this->events->record(
                    (int) $order->id,
                    OrderEvent::TYPE_PAID,
                    $status,
                    (string) $order->status,
                    __('sitekit-shop.lib.payment_confirmed'),
                    $actorId
                );
            }

            $this->db->commit();
        } catch (\Throwable $error) {
            if ($this->db->isTransactionActive()) {
                $this->db->rollBack();
            }

            throw $error;
        }

        $this->logger->info('shop.payment.confirmed', [
            'order_id' => (int) $order->id,
            'order_no' => (string) $order->order_no,
            'payment_id' => (int) $payment->id,
            'amount' => $amount,
            'actor_id' => $actorId,
        ]);

        if ($order->isPaid()) {
            $this->notifier->orderPaid($order);
        }

        return [
            'payment' => $payment->toArray(),
            'order' => [
                'id' => (int) $order->id,
                'order_no' => (string) $order->order_no,
                'status' => (string) $order->status,
                'paid_amount' => (int) $order->paid_amount,
                'total' => (int) $order->total,
                'outstanding' => $order->outstandingAmount(),
            ],
        ];
    }

    /**
     * 客户上传支付凭证。
     */
    public function attachVoucher(Order $order, string $path): Payment
    {
        if (in_array((string) $order->status, [Order::STATUS_CANCELLED, Order::STATUS_REFUNDED], true)) {
            $this->abort->abort(400, __('sitekit-shop.lib.order_not_payable'));
        }

        if ((string) $order->payment_method === Payment::METHOD_ONLINE) {
            $this->abort->abort(400, __('sitekit-shop.lib.voucher_not_supported'));
        }

        if ($order->outstandingAmount() <= 0) {
            $this->abort->abort(400, __('sitekit-shop.lib.order_already_paid'));
        }

        $payment = $this->payments->findPendingByOrder((int) $order->id) ?? $this->prepare($order);
        $payment->set('voucher', $path);

        $this->payments->save($payment);

        $this->events->record(
            (int) $order->id,
            OrderEvent::TYPE_NOTE,
            '',
            (string) $order->status,
            __('sitekit-shop.lib.payment_voucher_uploaded'),
            0
        );

        return $payment;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function payments(Order $order): array
    {
        $items = [];

        foreach ($this->payments->findByOrder((int) $order->id) as $payment) {
            $items[] = [
                'id' => (int) $payment->id,
                'method' => (string) $payment->method,
                'status' => (string) $payment->status,
                'amount' => (int) $payment->amount,
                'transaction_no' => (string) $payment->transaction_no,
                'voucher' => (string) $payment->get('voucher', ''),
                'paid_at' => $payment->paid_at?->format('c'),
                'confirmed_at' => $payment->confirmed_at?->format('c'),
                'note' => (string) $payment->note,
            ];
        }

        return $items;
    }

    public function latestPayment(Order $order): ?Payment
    {
        return $this->payments->findLatestByOrder((int) $order->id);
    }
}
