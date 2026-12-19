<?php

declare(strict_types=1);

namespace Sitekit\Shop\Notification;

use Psr\Log\LoggerInterface;
use Sitekit\Contracts\Extension\ModuleConfigContract;
use Sitekit\Contracts\Http\UrlGeneratorContract;
use Sitekit\Contracts\Mail\MailDispatcherContract;
use Sitekit\Contracts\Notification\NotificationDispatcherContract;
use Sitekit\Contracts\User\RoleContract;
use Sitekit\Contracts\User\RoleRepositoryContract;
use Sitekit\Contracts\User\UserContract;
use Sitekit\Contracts\User\UserRepositoryContract;
use Sitekit\Shop\Model\AfterSale;
use Sitekit\Shop\Model\AfterSaleMessage;
use Sitekit\Shop\Model\Invoice;
use Sitekit\Shop\Model\Order;
use Sitekit\Shop\Model\Review;

/**
 * 商店通知触发点：把交易事件翻译成核心通知或游客邮件。
 *
 * 通知失败不影响下单、支付、发货、退款、评价、发票与售后结果，只写日志。
 */
final class ShopNotifier
{
    public function __construct(
        private readonly NotificationDispatcherContract $dispatcher,
        private readonly MailDispatcherContract $mailer,
        private readonly UrlGeneratorContract $url,
        private readonly RoleRepositoryContract $roles,
        private readonly UserRepositoryContract $users,
        private readonly ModuleConfigContract $config,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * 新订单：通知有订单管理权限的管理员。
     */
    public function orderCreated(Order $order): void
    {
        if (!$this->enabled('admin_new_order')) {
            return;
        }

        try {
            $payload = $this->adminPayload($order);
            $payload['url'] = $this->url->route('shop/order-admin/detail', ['id' => (int) $order->id], 0);

            $this->notifyAdmins(
                'shop.orders.manage',
                'shop.order.created',
                $payload,
                'sitekit-shop.notification.new_order_title',
                'sitekit-shop.notification.new_order_body',
                $this->params($payload, $order)
            );
        } catch (\Throwable $error) {
            $this->log('shop.notification.created', 'order', (int) $order->id, $error);
        }
    }

    /**
     * 支付确认：通知下单客户。
     */
    public function orderPaid(Order $order): void
    {
        if (!$this->enabled('customer_paid')) {
            return;
        }

        try {
            $payload = $this->customerPayload($order);

            $this->notifyCustomer(
                $order,
                'shop.order.paid',
                $payload,
                'sitekit-shop.notification.paid_title',
                'sitekit-shop.notification.paid_body',
                $this->params($payload, $order)
            );
        } catch (\Throwable $error) {
            $this->log('shop.notification.paid', 'order', (int) $order->id, $error);
        }
    }

    /**
     * 订单发货：通知下单客户。
     */
    public function orderShipped(Order $order): void
    {
        if (!$this->enabled('customer_shipped')) {
            return;
        }

        try {
            $payload = $this->customerPayload($order);
            $params = $this->params($payload, $order) + [
                '%company%' => (string) $order->tracking_company,
                '%no%' => (string) $order->tracking_no,
            ];

            $this->notifyCustomer(
                $order,
                'shop.order.shipped',
                $payload,
                'sitekit-shop.notification.shipped_title',
                'sitekit-shop.notification.shipped_body',
                $params
            );
        } catch (\Throwable $error) {
            $this->log('shop.notification.shipped', 'order', (int) $order->id, $error);
        }
    }

    /**
     * 订单退款：通知下单客户。
     */
    public function orderRefunded(Order $order, int $amount): void
    {
        if (!$this->enabled('customer_refunded')) {
            return;
        }

        try {
            $payload = $this->customerPayload($order) + [
                'refund_amount' => $amount,
                'refund_display' => $this->money($amount),
            ];
            $params = $this->params($payload, $order) + ['%amount%' => $this->money($amount)];

            $this->notifyCustomer(
                $order,
                'shop.order.refunded',
                $payload,
                'sitekit-shop.notification.refunded_title',
                'sitekit-shop.notification.refunded_body',
                $params
            );
        } catch (\Throwable $error) {
            $this->log('shop.notification.refunded', 'order', (int) $order->id, $error);
        }
    }

    /**
     * 新评价：通知有评价管理权限的管理员。
     */
    public function reviewCreated(Review $review, Order $order): void
    {
        if (!$this->enabled('admin_new_review')) {
            return;
        }

        try {
            $author = $review->authorName();

            if ($author === '') {
                $author = (string) $order->contact_name;
            }

            if ($author === '') {
                $author = (string) __('sitekit-shop.lib.review_anonymous');
            }

            $payload = $this->adminPayload($order) + [
                'review_id' => (int) $review->id,
                'rating' => (int) $review->rating,
                'author' => $author,
                'url' => $this->url->route('shop/review-admin', [], 0),
            ];
            $params = $this->params($payload, $order) + [
                '%rating%' => (string) (int) $review->rating,
                '%author%' => $author,
            ];

            $this->notifyAdmins(
                'shop.reviews.manage',
                'shop.review.created',
                $payload,
                'sitekit-shop.notification.review_created_title',
                'sitekit-shop.notification.review_created_body',
                $params
            );
        } catch (\Throwable $error) {
            $this->log('shop.notification.review_created', 'review', (int) $review->id, $error);
        }
    }

    /**
     * 评价审核结果：通知评价客户。
     */
    public function reviewModerated(Review $review, Order $order): void
    {
        if (!$this->enabled('customer_review_moderated')) {
            return;
        }

        try {
            $statusLabel = (string) ($review->isApproved()
                ? __('sitekit-shop.lib.review_status.approved')
                : __('sitekit-shop.lib.review_status.rejected'));
            $payload = $this->customerPayload($order) + [
                'review_id' => (int) $review->id,
                'status' => (int) $review->status,
                'status_label' => $statusLabel,
            ];

            $this->notifyCustomer(
                $order,
                'shop.review.moderated',
                $payload,
                'sitekit-shop.notification.review_moderated_title',
                'sitekit-shop.notification.review_moderated_body',
                $this->params($payload, $order) + ['%status%' => $statusLabel]
            );
        } catch (\Throwable $error) {
            $this->log('shop.notification.review_moderated', 'review', (int) $review->id, $error);
        }
    }

    /**
     * 商家回复评价：通知评价客户。
     */
    public function reviewReplied(Review $review, Order $order): void
    {
        if (!$this->enabled('customer_review_replied')) {
            return;
        }

        try {
            $reply = mb_substr((string) $review->reply, 0, 120);
            $payload = $this->customerPayload($order) + [
                'review_id' => (int) $review->id,
                'reply' => $reply,
                'replied_at' => $review->replied_at?->format('c') ?? '',
            ];

            $this->notifyCustomer(
                $order,
                'shop.review.replied',
                $payload,
                'sitekit-shop.notification.review_replied_title',
                'sitekit-shop.notification.review_replied_body',
                $this->params($payload, $order) + ['%reply%' => $reply]
            );
        } catch (\Throwable $error) {
            $this->log('shop.notification.review_replied', 'review', (int) $review->id, $error);
        }
    }

    /**
     * 新发票申请：通知有发票管理权限的管理员。
     */
    public function invoiceCreated(Invoice $invoice, Order $order): void
    {
        if (!$this->enabled('admin_new_invoice')) {
            return;
        }

        try {
            $payload = $this->adminPayload($order) + [
                'invoice_id' => (int) $invoice->id,
                'invoice_title' => (string) $invoice->title,
                'amount_display' => $this->money((int) $invoice->amount),
                'url' => $this->url->route('shop/invoice-admin', [], 0),
            ];
            $params = $this->params($payload, $order) + [
                '%title%' => (string) $invoice->title,
                '%amount%' => $this->money((int) $invoice->amount),
            ];

            $this->notifyAdmins(
                'shop.invoices.manage',
                'shop.invoice.created',
                $payload,
                'sitekit-shop.notification.invoice_created_title',
                'sitekit-shop.notification.invoice_created_body',
                $params
            );
        } catch (\Throwable $error) {
            $this->log('shop.notification.invoice_created', 'invoice', (int) $invoice->id, $error);
        }
    }

    /**
     * 发票已开具：通知申请客户。
     */
    public function invoiceIssued(Invoice $invoice, Order $order): void
    {
        if (!$this->enabled('customer_invoice_issued')) {
            return;
        }

        try {
            $payload = $this->customerPayload($order) + [
                'invoice_id' => (int) $invoice->id,
                'invoice_no' => (string) $invoice->invoice_no,
                'note' => (string) $invoice->note,
                'status' => (string) $invoice->status,
            ];

            $this->notifyCustomer(
                $order,
                'shop.invoice.issued',
                $payload,
                'sitekit-shop.notification.invoice_issued_title',
                'sitekit-shop.notification.invoice_issued_body',
                $this->params($payload, $order) + ['%invoice_no%' => (string) $invoice->invoice_no]
            );
        } catch (\Throwable $error) {
            $this->log('shop.notification.invoice_issued', 'invoice', (int) $invoice->id, $error);
        }
    }

    /**
     * 发票被驳回：通知申请客户。
     */
    public function invoiceRejected(Invoice $invoice, Order $order): void
    {
        if (!$this->enabled('customer_invoice_rejected')) {
            return;
        }

        try {
            $note = trim((string) $invoice->note);
            $note = $note !== '' ? $note : (string) __('sitekit-shop.notification.invoice_rejected_no_note');
            $payload = $this->customerPayload($order) + [
                'invoice_id' => (int) $invoice->id,
                'note' => $note,
                'status' => (string) $invoice->status,
            ];

            $this->notifyCustomer(
                $order,
                'shop.invoice.rejected',
                $payload,
                'sitekit-shop.notification.invoice_rejected_title',
                'sitekit-shop.notification.invoice_rejected_body',
                $this->params($payload, $order) + ['%note%' => $note]
            );
        } catch (\Throwable $error) {
            $this->log('shop.notification.invoice_rejected', 'invoice', (int) $invoice->id, $error);
        }
    }

    /**
     * 新售后工单：通知有售后管理权限的管理员。
     */
    public function afterSaleCreated(AfterSale $ticket, Order $order): void
    {
        if (!$this->enabled('admin_new_after_sale')) {
            return;
        }

        try {
            $payload = $this->adminPayload($order) + [
                'after_sale_id' => (int) $ticket->id,
                'ticket_no' => (string) $ticket->ticket_no,
                'reason' => (string) $ticket->reason,
                'url' => $this->url->route('shop/after-sale-admin/detail', ['id' => (int) $ticket->id], 0),
            ];
            $params = $this->params($payload, $order) + [
                '%ticket_no%' => (string) $ticket->ticket_no,
                '%reason%' => (string) $ticket->reason,
            ];

            $this->notifyAdmins(
                'shop.after-sales.manage',
                'shop.after_sale.created',
                $payload,
                'sitekit-shop.notification.after_sale_created_title',
                'sitekit-shop.notification.after_sale_created_body',
                $params
            );
        } catch (\Throwable $error) {
            $this->log('shop.notification.after_sale_created', 'after_sale', (int) $ticket->id, $error);
        }
    }

    /**
     * 售后工单回复：商家回复通知客户，客户回复通知管理员。
     */
    public function afterSaleReplied(AfterSale $ticket, AfterSaleMessage $message, Order $order): void
    {
        $fromAdmin = (string) $message->author_type === AfterSaleMessage::AUTHOR_ADMIN;

        if (!$this->enabled($fromAdmin ? 'customer_after_sale_replied' : 'admin_after_sale_replied')) {
            return;
        }

        try {
            $payload = $this->customerPayload($order) + [
                'after_sale_id' => (int) $ticket->id,
                'ticket_no' => (string) $ticket->ticket_no,
                'message_id' => (int) $message->id,
                'from_admin' => $fromAdmin,
                'created' => $message->created?->format('c') ?? '',
                'url' => $fromAdmin
                    ? $this->url->route('shop/user/after-sales/detail', ['id' => (int) $ticket->id], 0)
                    : $this->url->route('shop/after-sale-admin/detail', ['id' => (int) $ticket->id], 0),
            ];
            $params = $this->params($payload, $order) + ['%ticket_no%' => (string) $ticket->ticket_no];

            if ($fromAdmin) {
                $this->notifyCustomer(
                    $order,
                    'shop.after_sale.replied',
                    $payload,
                    'sitekit-shop.notification.after_sale_replied_by_admin_title',
                    'sitekit-shop.notification.after_sale_replied_by_admin_body',
                    $params
                );

                return;
            }

            $this->notifyAdmins(
                'shop.after-sales.manage',
                'shop.after_sale.replied',
                $payload,
                'sitekit-shop.notification.after_sale_replied_by_customer_title',
                'sitekit-shop.notification.after_sale_replied_by_customer_body',
                $params
            );
        } catch (\Throwable $error) {
            $this->log('shop.notification.after_sale_replied', 'after_sale', (int) $ticket->id, $error);
        }
    }

    /**
     * 售后状态更新：通知工单客户。
     */
    public function afterSaleUpdated(AfterSale $ticket, Order $order): void
    {
        if (!$this->enabled('customer_after_sale_updated')) {
            return;
        }

        try {
            $statusLabel = (string) __('sitekit-shop.lib.after_sale_status.'.$ticket->status);
            $payload = $this->customerPayload($order) + [
                'after_sale_id' => (int) $ticket->id,
                'ticket_no' => (string) $ticket->ticket_no,
                'status' => (string) $ticket->status,
                'status_label' => $statusLabel,
                'resolution' => (string) $ticket->resolution,
                'url' => $this->url->route('shop/user/after-sales/detail', ['id' => (int) $ticket->id], 0),
            ];

            $this->notifyCustomer(
                $order,
                'shop.after_sale.updated',
                $payload,
                'sitekit-shop.notification.after_sale_updated_title',
                'sitekit-shop.notification.after_sale_updated_body',
                $this->params($payload, $order) + ['%status%' => $statusLabel]
            );
        } catch (\Throwable $error) {
            $this->log('shop.notification.after_sale_updated', 'after_sale', (int) $ticket->id, $error);
        }
    }

    /**
     * 注册用户走核心通知；游客订单使用邮件合同发送。
     *
     * @param array<string, mixed> $payload
     * @param array<string, string> $params
     */
    private function notifyCustomer(Order $order, string $type, array $payload, string $titleKey, string $bodyKey, array $params): void
    {
        $userId = (int) $order->user_id;

        if ($userId > 0) {
            $this->dispatcher->dispatch($userId, $type, $payload);

            return;
        }

        $this->mailGuest(
            (string) $order->contact_email,
            (string) __($titleKey),
            (string) __($bodyKey, $params)
        );
    }

    /**
     * 通知管理员；没有任何管理员时退化为给店铺邮箱发信。
     *
     * @param array<string, mixed> $payload
     * @param array<string, string> $params
     */
    private function notifyAdmins(string $ability, string $type, array $payload, string $titleKey, string $bodyKey, array $params): void
    {
        $recipients = $this->adminRecipients($ability);

        if ($recipients === []) {
            $this->mailStore((string) __($titleKey), (string) __($bodyKey, $params));

            return;
        }

        foreach ($recipients as $user) {
            $this->dispatcher->dispatch((int) $user->getId(), $type, $payload);
        }
    }

    /**
     * 拥有指定能力的管理员账号。
     *
     * @return list<UserContract>
     */
    private function adminRecipients(string $ability = 'shop.orders.manage'): array
    {
        $roleIds = [RoleContract::ROLE_ADMINISTRATOR];

        foreach ($this->roles->findWithAnyPermission([$ability]) as $role) {
            $roleIds[] = (int) $role->getId();
        }

        $roleIds = array_values(array_unique(array_filter($roleIds, static fn (int $id): bool => $id > 0)));

        if ($roleIds === []) {
            return [];
        }

        $recipients = [];
        $seen = [];

        foreach ($this->users->findByRoles($roleIds) as $user) {
            $id = (int) $user->getId();

            if ($id <= 0 || isset($seen[$id])) {
                continue;
            }

            if (!$user->isAdministrator() && !$user->can($ability)) {
                continue;
            }

            $seen[$id] = true;
            $recipients[] = $user;
        }

        return $recipients;
    }

    /**
     * @return array<string, mixed>
     */
    private function customerPayload(Order $order): array
    {
        return [
            'order_id' => (int) $order->id,
            'order_no' => (string) $order->order_no,
            'total_display' => $this->money((int) $order->total),
            'tracking_company' => (string) $order->tracking_company,
            'tracking_no' => (string) $order->tracking_no,
            'url' => $this->url->route('shop/order', ['token' => (string) $order->query_token], 0),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function adminPayload(Order $order): array
    {
        return $this->customerPayload($order) + [
            'contact_name' => (string) $order->contact_name,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, string>
     */
    private function params(array $payload, Order $order): array
    {
        return [
            '%order_no%' => (string) $order->order_no,
            '%total%' => (string) ($payload['total_display'] ?? $this->money((int) $order->total)),
            '%contact%' => (string) $order->contact_name,
        ];
    }

    private function mailGuest(string $email, string $subject, string $body): void
    {
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $errors = [];
        $message = $this->mailer->create($subject, $this->html($body), $email);
        $message->send($errors);

        if ($errors !== []) {
            $this->logger->warning('shop.notification.mail_failed', [
                'email' => $email,
                'errors' => implode('; ', $errors),
            ]);
        }
    }

    private function mailStore(string $subject, string $body): void
    {
        $config = $this->config->for('shop');
        $this->mailGuest(trim((string) $config->get('store.email', '')), $subject, $body);
    }

    private function html(string $body): string
    {
        return nl2br(htmlspecialchars($body, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }

    private function money(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    private function enabled(string $key): bool
    {
        return (bool) $this->config->for('shop')->get('notifications.'.$key, true);
    }

    private function log(string $event, string $entity, int $id, \Throwable $error): void
    {
        $this->logger->error($event.' failed: '.$error->getMessage(), [
            'entity' => $entity,
            'id' => $id,
        ]);
    }
}
