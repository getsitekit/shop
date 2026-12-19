<?php

declare(strict_types=1);

namespace Sitekit\Shop\Service;

use Psr\Log\LoggerInterface;
use Sitekit\Contracts\Http\AbortContract;
use Sitekit\SDK\Persistence\DatabaseConnection;
use Sitekit\Shop\Model\Order;
use Sitekit\Shop\Model\Payment;
use Sitekit\Shop\Model\ProductSku;
use Sitekit\Shop\Model\Refund;
use Sitekit\Shop\Notification\ShopNotifier;
use Sitekit\Shop\Payment\AlipayProvider;
use Sitekit\Shop\Payment\ManualProvider;
use Sitekit\Shop\Payment\PaymentProviderContract;
use Sitekit\Shop\Payment\TestPaymentProvider;
use Sitekit\Shop\Repository\OrderItemRepository;
use Sitekit\Shop\Repository\PaymentRepository;
use Sitekit\Shop\Repository\RefundRepository;
use Sitekit\Shop\Repository\SkuRepository;

/**
 * 退款：整单 / 部分退款，渠道退款并记录凭证。
 */
class RefundService
{
    public function __construct(
        private readonly RefundRepository $refunds,
        private readonly PaymentRepository $payments,
        private readonly OrderItemRepository $items,
        private readonly SkuRepository $skus,
        private readonly StockService $stock,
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

    /**
     * 创建退款记录并更新订单状态。
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function create(Order $order, array $data, int $actorId = 0): array
    {
        $refundable = $order->refundableAmount();

        if ($refundable <= 0 || (string) $order->status === Order::STATUS_CANCELLED) {
            $this->abort->abort(400, __('sitekit-shop.lib.order_not_refundable'));
        }

        $amount = array_key_exists('amount', $data) ? (int) $data['amount'] : $refundable;

        if ($amount <= 0) {
            $this->abort->abort(400, __('sitekit-shop.lib.invalid_refund_amount'));
        }

        if ($amount > $refundable) {
            $this->abort->abort(400, __('sitekit-shop.lib.refund_amount_exceeds'));
        }

        $reason = trim((string) ($data['reason'] ?? ''));

        if ($reason === '') {
            $this->abort->abort(400, __('sitekit-shop.lib.refund_reason_required'));
        }

        // 客户已提交的退款申请直接转为已完成退款，避免重复记录。
        $refund = $this->refunds->findPendingByOrder((int) $order->id);
        $refundNo = $refund instanceof Refund ? (string) $refund->refund_no : $this->uniqueRefundNo();

        try {
            $providerResult = $this->provider($order)->refund($order, $amount, [
                'reason' => $reason,
                'refund_no' => $refundNo,
            ]);
        } catch (\RuntimeException $error) {
            $this->abort->abort(400, $error->getMessage());
        }

        $now = new \DateTime();
        $payment = $this->payments->findLatestByOrder((int) $order->id);

        $this->db->beginTransaction();

        try {
            if ($refund === null) {
                /** @var Refund $refund */
                $refund = $this->refunds->create([
                    'order_id' => (int) $order->id,
                    'payment_id' => (int) ($payment?->id ?? 0),
                    'refund_no' => $refundNo,
                    'amount' => $amount,
                    'reason' => $reason,
                    'status' => Refund::STATUS_COMPLETED,
                    'voucher_id' => 0,
                    'operator_id' => $actorId,
                    'completed_at' => $now,
                    'note' => trim((string) ($data['note'] ?? '')),
                    'data' => ['provider' => $providerResult],
                ]);
            } else {
                $refund->payment_id = (int) ($payment?->id ?? 0);
                $refund->amount = $amount;
                $refund->reason = $reason;
                $refund->status = Refund::STATUS_COMPLETED;
                $refund->operator_id = $actorId;
                $refund->completed_at = $now;
                $refund->note = trim((string) ($data['note'] ?? ''));
            }

            $voucher = trim((string) ($data['voucher'] ?? ''));

            if ($voucher !== '') {
                $refund->set('voucher', $voucher);
            }

            $this->refunds->save($refund);

            $order->refunded_amount = (int) $order->refunded_amount + $amount;

            if (in_array((string) $order->status, [
                Order::STATUS_PENDING_PAYMENT,
                Order::STATUS_PAID,
                Order::STATUS_PROCESSING,
                Order::STATUS_SHIPPED,
                Order::STATUS_COMPLETED,
                Order::STATUS_PARTIALLY_REFUNDED,
            ], true)) {
                $this->state->transition($order, Order::STATUS_REFUND_PENDING, $actorId);
            }

            $target = $order->refundableAmount() <= 0 ? Order::STATUS_REFUNDED : Order::STATUS_PARTIALLY_REFUNDED;

            // 整单退款视为交易关闭，归还全部商品库存；部分退款不改变库存。
            if ($target === Order::STATUS_REFUNDED) {
                $this->restoreStock($order);
            }

            $message = __('sitekit-shop.lib.refund_completed', [
                '%amount%' => number_format($amount / 100, 2, '.', ''),
                '%reason%' => $reason,
            ]);

            $this->state->transition($order, $target, $actorId, $message);

            $this->db->commit();
        } catch (\Throwable $error) {
            if ($this->db->isTransactionActive()) {
                $this->db->rollBack();
            }

            throw $error;
        }

        $this->logger->info('shop.refund.created', [
            'order_id' => (int) $order->id,
            'order_no' => (string) $order->order_no,
            'refund_id' => (int) $refund->id,
            'amount' => $amount,
            'actor_id' => $actorId,
        ]);

        $this->notifier->orderRefunded($order, $amount);

        return [
            'refund' => $this->present($refund),
            'order' => [
                'id' => (int) $order->id,
                'order_no' => (string) $order->order_no,
                'status' => (string) $order->status,
                'total' => (int) $order->total,
                'paid_amount' => (int) $order->paid_amount,
                'refunded_amount' => (int) $order->refunded_amount,
                'refundable' => $order->refundableAmount(),
            ],
        ];
    }

    /**
     * 按订单实际支付渠道执行退款。
     */
    private function provider(Order $order): PaymentProviderContract
    {
        return match ((string) $order->payment_provider) {
            Payment::PROVIDER_ALIPAY => $this->alipay,
            Payment::PROVIDER_TEST => $this->test,
            default => $this->manual,
        };
    }

    /**
     * 归还整单商品库存（仅整单退款调用）。
     */
    private function restoreStock(Order $order): void
    {
        foreach ($this->items->findByOrder((int) $order->id) as $item) {
            /** @var ProductSku|null $sku */
            $sku = $this->skus->query()->where(['id' => (int) $item->sku_id])->related('product')->first();

            if ($sku instanceof ProductSku) {
                $this->stock->restore(
                    $sku,
                    (int) $item->quantity,
                    (int) $order->id,
                    __('sitekit-shop.lib.inventory_note_refund')
                );
            }
        }
    }

    /**
     * 驳回客户的退款申请，订单回到已支付状态。
     *
     * @return array<string, mixed>
     */
    public function reject(Order $order, int $refundId, string $reason, int $actorId = 0): array
    {
        $reason = trim($reason);

        if ($reason === '') {
            $this->abort->abort(400, __('sitekit-shop.lib.refund_reject_reason_required'));
        }

        $refund = $this->refunds->find($refundId);

        if (!$refund instanceof Refund
            || (int) $refund->order_id !== (int) $order->id
            || (string) $refund->status !== Refund::STATUS_PENDING
        ) {
            $this->abort->abort(400, __('sitekit-shop.lib.refund_reject_not_pending'));
        }

        $now = new \DateTime();
        $this->db->beginTransaction();

        try {
            $refund->status = Refund::STATUS_REJECTED;
            $refund->operator_id = $actorId;
            $refund->note = $reason;
            $refund->completed_at = $now;
            $this->refunds->save($refund);

            if ((string) $order->status === Order::STATUS_REFUND_PENDING) {
                $this->state->transition(
                    $order,
                    Order::STATUS_PAID,
                    $actorId,
                    __('sitekit-shop.lib.refund_rejected_completed', ['%reason%' => $reason])
                );
            }

            $this->db->commit();
        } catch (\Throwable $error) {
            if ($this->db->isTransactionActive()) {
                $this->db->rollBack();
            }

            throw $error;
        }

        $this->logger->info('shop.refund.rejected', [
            'order_id' => (int) $order->id,
            'order_no' => (string) $order->order_no,
            'refund_id' => (int) $refund->id,
            'actor_id' => $actorId,
        ]);

        return [
            'refund' => $this->present($refund),
            'order' => [
                'id' => (int) $order->id,
                'order_no' => (string) $order->order_no,
                'status' => (string) $order->status,
                'refundable' => $order->refundableAmount(),
            ],
        ];
    }

    /**
     * 客户在用户中心提交退款申请：只登记待处理记录，不立即退款。
     *
     * @return array<string, mixed>
     */
    public function request(Order $order, string $reason, int $actorId = 0): array
    {
        $reason = trim($reason);

        if ($reason === '') {
            $this->abort->abort(400, __('sitekit-shop.lib.refund_reason_required'));
        }

        $status = (string) $order->status;

        if (!in_array($status, [
            Order::STATUS_PAID,
            Order::STATUS_PROCESSING,
            Order::STATUS_SHIPPED,
            Order::STATUS_COMPLETED,
            Order::STATUS_PARTIALLY_REFUNDED,
        ], true)) {
            $this->abort->abort(400, __('sitekit-shop.lib.order_not_refundable'));
        }

        $refundable = $order->refundableAmount();

        if ($refundable <= 0) {
            $this->abort->abort(400, __('sitekit-shop.lib.order_not_refundable'));
        }

        if ($this->refunds->findPendingByOrder((int) $order->id) !== null) {
            $this->abort->abort(400, __('sitekit-shop.lib.refund_request_pending'));
        }

        $this->db->beginTransaction();

        try {
            /** @var Refund $refund */
            $refund = $this->refunds->create([
                'order_id' => (int) $order->id,
                'payment_id' => (int) ($this->payments->findLatestByOrder((int) $order->id)?->id ?? 0),
                'refund_no' => $this->uniqueRefundNo(),
                'amount' => $refundable,
                'reason' => $reason,
                'status' => Refund::STATUS_PENDING,
                'voucher_id' => 0,
                'operator_id' => $actorId,
                'note' => '',
                'data' => ['requested' => true],
            ]);

            $this->refunds->save($refund);

            if ($status !== Order::STATUS_REFUND_PENDING) {
                $this->state->transition($order, Order::STATUS_REFUND_PENDING, $actorId, __('sitekit-shop.lib.refund_requested', [
                    '%reason%' => $reason,
                ]));
            }

            $this->db->commit();
        } catch (\Throwable $error) {
            if ($this->db->isTransactionActive()) {
                $this->db->rollBack();
            }

            throw $error;
        }

        $this->logger->info('shop.refund.requested', [
            'order_id' => (int) $order->id,
            'order_no' => (string) $order->order_no,
            'refund_id' => (int) $refund->id,
            'user_id' => $actorId,
        ]);

        return [
            'refund' => $this->present($refund),
            'order' => [
                'id' => (int) $order->id,
                'order_no' => (string) $order->order_no,
                'status' => (string) $order->status,
                'refundable' => $order->refundableAmount(),
            ],
        ];
    }

    /**
     * 是否已有待处理的客户退款申请。
     */
    public function hasPendingRequest(Order $order): bool
    {
        return $this->refunds->findPendingByOrder((int) $order->id) !== null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function refunds(Order $order): array
    {
        return array_map(fn (Refund $refund): array => $this->present($refund), $this->refunds->findByOrder((int) $order->id));
    }

    /**
     * @return array<string, mixed>
     */
    protected function present(Refund $refund): array
    {
        return [
            'id' => (int) $refund->id,
            'refund_no' => (string) $refund->refund_no,
            'amount' => (int) $refund->amount,
            'reason' => (string) $refund->reason,
            'status' => (string) $refund->status,
            'voucher' => (string) $refund->get('voucher', ''),
            'note' => (string) $refund->note,
            'completed_at' => $refund->completed_at?->format('c'),
            'created' => $refund->created?->format('c'),
        ];
    }

    protected function uniqueRefundNo(): string
    {
        do {
            $refundNo = 'RF'.date('YmdHis').strtoupper(bin2hex(random_bytes(3)));
        } while ($this->refunds->findByRefundNo($refundNo));

        return $refundNo;
    }
}
