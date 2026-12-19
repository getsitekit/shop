<?php

declare(strict_types=1);

namespace Sitekit\Shop\Service;

use Sitekit\Contracts\Extension\ModuleConfigContract;
use Sitekit\Contracts\Http\AbortContract;
use Sitekit\Shop\Model\AfterSale;
use Sitekit\Shop\Model\AfterSaleMessage;
use Sitekit\Shop\Model\Order;
use Sitekit\Shop\Model\OrderItem;
use Sitekit\Shop\Notification\ShopNotifier;
use Sitekit\Shop\Repository\AfterSaleMessageRepository;
use Sitekit\Shop\Repository\AfterSaleRepository;
use Sitekit\Shop\Repository\OrderItemRepository;
use Sitekit\Shop\Repository\OrderRepository;

/**
 * 售后工单：申请、消息往来、状态流转与直接发起退款。
 */
class AfterSaleService
{
    public function __construct(
        private readonly AfterSaleRepository $tickets,
        private readonly AfterSaleMessageRepository $messages,
        private readonly OrderItemRepository $orderItems,
        private readonly RefundService $refunds,
        private readonly ModuleConfigContract $config,
        private readonly AbortContract $abort,
        private readonly OrderRepository $orders,
        private readonly ShopNotifier $notifier
    ) {
    }

    /**
     * 是否处于可申请售后的订单状态。
     */
    public function canApply(Order $order): bool
    {
        if (!in_array((string) $order->status, [
            Order::STATUS_PAID,
            Order::STATUS_PROCESSING,
            Order::STATUS_SHIPPED,
            Order::STATUS_COMPLETED,
            Order::STATUS_PARTIALLY_REFUNDED,
        ], true)) {
            return false;
        }

        $days = (int) $this->config->for('shop')->get('after_sale.apply_days', 30);

        if ($days > 0 && $order->created instanceof \DateTime) {
            $deadline = (clone $order->created)->modify('+'.$days.' days');

            return $deadline >= new \DateTime();
        }

        return true;
    }

    /**
     * 创建售后工单。
     *
     * @param array<string, mixed> $data
     */
    public function create(Order $order, int $userId, array $data): AfterSale
    {
        if (!$this->canApply($order)) {
            $this->abort->abort(400, __('sitekit-shop.lib.after_sale_not_available'));
        }

        $type = (string) ($data['type'] ?? AfterSale::TYPE_OTHER);

        if (!array_key_exists($type, AfterSale::types())) {
            $type = AfterSale::TYPE_OTHER;
        }

        $reason = trim((string) ($data['reason'] ?? ''));

        if ($reason === '') {
            $this->abort->abort(400, __('sitekit-shop.lib.after_sale_reason_required'));
        }

        $orderItemId = (int) ($data['order_item_id'] ?? 0);

        if ($orderItemId > 0) {
            /** @var OrderItem|null $item */
            $item = $this->orderItems->find($orderItemId);

            if (!$item instanceof OrderItem || (int) $item->order_id !== (int) $order->id) {
                $this->abort->abort(404, __('sitekit-shop.lib.after_sale_item_not_found'));
            }
        }

        /** @var AfterSale $ticket */
        $ticket = $this->tickets->create([
            'ticket_no' => $this->uniqueTicketNo(),
            'order_id' => (int) $order->id,
            'order_item_id' => $orderItemId,
            'user_id' => $userId,
            'type' => $type,
            'reason' => mb_substr($reason, 0, 255),
            'description' => trim((string) ($data['description'] ?? '')),
            'status' => AfterSale::STATUS_PENDING,
            'resolution' => '',
            'refund_id' => 0,
        ]);
        $this->tickets->save($ticket);

        $this->notifier->afterSaleCreated($ticket, $order);

        return $ticket;
    }

    public function addMessage(AfterSale $ticket, string $authorType, int $authorId, string $content): AfterSaleMessage
    {
        $content = trim($content);

        if ($content === '') {
            $this->abort->abort(400, __('sitekit-shop.lib.after_sale_message_required'));
        }

        if ($ticket->status === AfterSale::STATUS_CLOSED) {
            $this->abort->abort(400, __('sitekit-shop.lib.after_sale_closed'));
        }

        /** @var AfterSaleMessage $message */
        $message = $this->messages->create([
            'after_sale_id' => (int) $ticket->id,
            'author_type' => $authorType === AfterSaleMessage::AUTHOR_ADMIN
                ? AfterSaleMessage::AUTHOR_ADMIN
                : AfterSaleMessage::AUTHOR_CUSTOMER,
            'author_id' => $authorId,
            'content' => $content,
        ]);
        $this->messages->save($message);

        $order = $this->orderFor($ticket);

        if ($order instanceof Order) {
            $this->notifier->afterSaleReplied($ticket, $message, $order);
        }

        return $message;
    }

    public function updateStatus(AfterSale $ticket, string $status, string $resolution, int $actorId = 0): AfterSale
    {
        if (!array_key_exists($status, AfterSale::statuses())) {
            $this->abort->abort(400, __('sitekit-shop.lib.after_sale_invalid_status'));
        }

        $allowed = [
            AfterSale::STATUS_PENDING => [
                AfterSale::STATUS_PROCESSING,
                AfterSale::STATUS_RESOLVED,
                AfterSale::STATUS_CLOSED,
            ],
            AfterSale::STATUS_PROCESSING => [
                AfterSale::STATUS_RESOLVED,
                AfterSale::STATUS_CLOSED,
            ],
            AfterSale::STATUS_RESOLVED => [AfterSale::STATUS_CLOSED],
            AfterSale::STATUS_CLOSED => [],
        ];

        if ($status !== $ticket->status && !in_array($status, $allowed[$ticket->status] ?? [], true)) {
            $this->abort->abort(400, __('sitekit-shop.lib.after_sale_invalid_transition'));
        }

        $ticket->status = $status;
        $ticket->resolution = trim($resolution) !== '' ? trim($resolution) : $ticket->resolution;
        $ticket->handled_by = $actorId;
        $ticket->handled_at = new \DateTime();

        if ($status === AfterSale::STATUS_CLOSED && $ticket->resolution === '') {
            $ticket->resolution = __('sitekit-shop.lib.after_sale_closed_note');
        }

        $this->tickets->save($ticket);

        $order = $this->orderFor($ticket);

        if ($order instanceof Order) {
            $this->notifier->afterSaleUpdated($ticket, $order);
        }

        return $ticket;
    }

    /**
     * 从工单直接发起退款，并回写退款单号与工单状态。
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function refund(AfterSale $ticket, Order $order, int $actorId, array $data): array
    {
        if (!$ticket->isOpen()) {
            $this->abort->abort(400, __('sitekit-shop.lib.after_sale_not_refundable'));
        }

        $data['reason'] = trim((string) ($data['reason'] ?? '')) !== ''
            ? (string) $data['reason']
            : (string) $ticket->reason;

        $result = $this->refunds->create($order, $data, $actorId);

        $ticket->refund_id = (int) ($result['refund']['id'] ?? 0);
        $ticket->status = AfterSale::STATUS_RESOLVED;
        $ticket->resolution = __('sitekit-shop.lib.after_sale_refunded_note', [
            '%no%' => (string) ($result['refund']['refund_no'] ?? ''),
        ]);
        $ticket->handled_by = $actorId;
        $ticket->handled_at = new \DateTime();
        $this->tickets->save($ticket);

        return $result;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function ticketsForOrder(int $orderId): array
    {
        return array_map(
            fn (AfterSale $ticket): array => $this->present($ticket),
            $this->tickets->findByOrder($orderId)
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function messages(AfterSale $ticket): array
    {
        return array_map(
            fn (AfterSaleMessage $message): array => $this->presentMessage($message),
            $this->messages->findByTicket((int) $ticket->id)
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function present(AfterSale $ticket): array
    {
        $order = $ticket->order instanceof Order ? $ticket->order : null;

        return [
            'id' => (int) $ticket->id,
            'ticket_no' => (string) $ticket->ticket_no,
            'order_id' => (int) $ticket->order_id,
            'order_no' => $order instanceof Order ? (string) $order->order_no : '',
            'order_item_id' => (int) $ticket->order_item_id,
            'user_id' => (int) $ticket->user_id,
            'type' => (string) $ticket->type,
            'type_label' => __('sitekit-shop.lib.after_sale_type.'.$ticket->type),
            'reason' => (string) $ticket->reason,
            'description' => (string) $ticket->description,
            'status' => (string) $ticket->status,
            'status_label' => __('sitekit-shop.lib.after_sale_status.'.$ticket->status),
            'resolution' => (string) $ticket->resolution,
            'refund_id' => (int) $ticket->refund_id,
            'handled_at' => $ticket->handled_at?->format('c'),
            'created' => $ticket->created?->format('c'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function presentMessage(AfterSaleMessage $message): array
    {
        return [
            'id' => (int) $message->id,
            'author_type' => (string) $message->author_type,
            'from_admin' => $message->isFromAdmin(),
            'content' => (string) $message->content,
            'created' => $message->created?->format('c'),
        ];
    }

    private function orderFor(AfterSale $ticket): ?Order
    {
        $order = $ticket->order instanceof Order ? $ticket->order : $this->orders->find((int) $ticket->order_id);

        return $order instanceof Order ? $order : null;
    }

    protected function uniqueTicketNo(): string
    {        do {
            $ticketNo = 'AS'.date('YmdHis').strtoupper(bin2hex(random_bytes(3)));
        } while ($this->tickets->findByTicketNo($ticketNo));

        return $ticketNo;
    }
}
