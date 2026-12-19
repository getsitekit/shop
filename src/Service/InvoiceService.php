<?php

declare(strict_types=1);

namespace Sitekit\Shop\Service;

use Sitekit\Contracts\Http\AbortContract;
use Sitekit\Shop\Model\Invoice;
use Sitekit\Shop\Model\Order;
use Sitekit\Shop\Notification\ShopNotifier;
use Sitekit\Shop\Repository\InvoiceRepository;
use Sitekit\Shop\Repository\OrderRepository;

/**
 * 发票：下单时登记申请，付款后由后台人工开票或驳回。
 */
class InvoiceService
{
    public function __construct(
        private readonly InvoiceRepository $invoices,
        private readonly OrderRepository $orders,
        private readonly ShopNotifier $notifier,
        private readonly AbortContract $abort
    ) {
    }

    /**
     * 下单时创建发票申请；未填写抬头视为不需要发票。
     *
     * @param array<string, mixed> $data
     */
    public function createForOrder(Order $order, int $userId, array $data): ?Invoice
    {
        $title = trim((string) ($data['invoice_title'] ?? ''));
        $type = (string) ($data['invoice_type'] ?? Invoice::TYPE_PERSONAL);
        $taxNo = trim((string) ($data['invoice_tax_no'] ?? ''));
        $email = trim((string) ($data['invoice_email'] ?? ''));

        if ($title === '') {
            return null;
        }

        if (!array_key_exists($type, Invoice::types())) {
            $type = Invoice::TYPE_PERSONAL;
        }

        if ($type === Invoice::TYPE_COMPANY && $taxNo === '') {
            $this->abort->abort(400, __('sitekit-shop.lib.invoice_tax_no_required'));
        }

        if ($email === '') {
            $this->abort->abort(400, __('sitekit-shop.lib.invoice_email_required'));
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->abort->abort(400, __('sitekit-shop.lib.invoice_email_invalid'));
        }

        /** @var Invoice $invoice */
        $invoice = $this->invoices->create([
            'order_id' => (int) $order->id,
            'user_id' => $userId,
            'type' => $type,
            'title' => $title,
            'tax_no' => $taxNo,
            'email' => $email,
            'amount' => (int) $order->total,
            'status' => Invoice::STATUS_PENDING,
            'invoice_no' => '',
            'note' => '',
        ]);
        $this->invoices->save($invoice);

        $this->notifier->invoiceCreated($invoice, $order);

        return $invoice;
    }

    public function issue(Invoice $invoice, string $invoiceNo, string $note, int $actorId = 0): Invoice
    {
        $invoiceNo = trim($invoiceNo);

        if ($invoiceNo === '') {
            $this->abort->abort(400, __('sitekit-shop.lib.invoice_no_required'));
        }

        if ($invoice->isIssued()) {
            $this->abort->abort(400, __('sitekit-shop.lib.invoice_already_issued'));
        }

        $invoice->invoice_no = $invoiceNo;
        $invoice->note = trim($note);
        $invoice->status = Invoice::STATUS_ISSUED;
        $invoice->issued_at = new \DateTime();
        $this->invoices->save($invoice);

        $order = $this->orderFor($invoice);

        if ($order instanceof Order) {
            $this->notifier->invoiceIssued($invoice, $order);
        }

        return $invoice;
    }

    public function reject(Invoice $invoice, string $note, int $actorId = 0): Invoice
    {
        $invoice->note = trim($note);
        $invoice->status = Invoice::STATUS_REJECTED;
        $this->invoices->save($invoice);

        $order = $this->orderFor($invoice);

        if ($order instanceof Order) {
            $this->notifier->invoiceRejected($invoice, $order);
        }

        return $invoice;
    }

    private function orderFor(Invoice $invoice): ?Order
    {
        $order = $invoice->order instanceof Order ? $invoice->order : $this->orders->find((int) $invoice->order_id);

        return $order instanceof Order ? $order : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function present(Invoice $invoice): array
    {        return [
            'id' => (int) $invoice->id,
            'order_id' => (int) $invoice->order_id,
            'order_no' => $invoice->order instanceof Order ? (string) $invoice->order->order_no : '',
            'type' => (string) $invoice->type,
            'type_label' => __('sitekit-shop.lib.invoice_type.'.$invoice->type),
            'title' => (string) $invoice->title,
            'tax_no' => (string) $invoice->tax_no,
            'email' => (string) $invoice->email,
            'amount' => (int) $invoice->amount,
            'status' => (string) $invoice->status,
            'status_label' => __('sitekit-shop.lib.invoice_status.'.$invoice->status),
            'invoice_no' => (string) $invoice->invoice_no,
            'note' => (string) $invoice->note,
            'issued_at' => $invoice->issued_at?->format('c'),
            'created' => $invoice->created?->format('c'),
        ];
    }
}
