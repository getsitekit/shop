<?php

declare(strict_types=1);

namespace Sitekit\Shop\UserCenter;

use Sitekit\Contracts\Http\AbortContract;
use Sitekit\Contracts\Http\Attribute\Request;
use Sitekit\Contracts\Http\Attribute\Route;
use Sitekit\Contracts\Http\RedirectorContract;
use Sitekit\Contracts\Http\UrlGeneratorContract;
use Sitekit\Contracts\Intl\DateFormatterContract;
use Sitekit\Contracts\User\CurrentUserContract;
use Sitekit\Contracts\UserCenter\UserCenterRegistryContract;
use Sitekit\Contracts\UserCenter\UserHeaderContract;
use Sitekit\Contracts\Http\CsrfTokenContract;
use Sitekit\Shop\Model\AfterSale;
use Sitekit\Shop\Model\Order;
use Sitekit\Shop\Repository\AfterSaleRepository;
use Sitekit\Shop\Repository\InvoiceRepository;
use Sitekit\Shop\Repository\OrderRepository;
use Sitekit\Shop\Repository\ReviewRepository;
use Sitekit\Shop\Service\AfterSaleService;
use Sitekit\Shop\Service\CheckoutService;
use Sitekit\Shop\Service\InvoiceService;
use Sitekit\Shop\Service\RefundService;
use Sitekit\Shop\Service\ReviewService;
use Symfony\Component\HttpFoundation\Request as HttpRequest;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * 用户中心：我的订单列表、详情与退款申请。
 *
 * 所有查询都按当前登录用户过滤，不接受客户端传入 user_id。
 */
#[Route('/user/orders', name: 'shop/user/orders')]
final class MyOrdersController
{
    public function __construct(
        private readonly CurrentUserContract $currentUser,
        private readonly RedirectorContract $redirector,
        private readonly UrlGeneratorContract $url,
        private readonly OrderRepository $orders,
        private readonly CheckoutService $checkout,
        private readonly RefundService $refunds,
        private readonly ReviewRepository $reviews,
        private readonly ReviewService $reviewService,
        private readonly InvoiceRepository $invoices,
        private readonly InvoiceService $invoiceService,
        private readonly AfterSaleRepository $afterSales,
        private readonly AfterSaleService $afterSaleService,
        private readonly UserCenterRegistryContract $sections,
        private readonly UserHeaderContract $header,
        private readonly DateFormatterContract $dateFormatter,
        private readonly CsrfTokenContract $csrf,
        private readonly AbortContract $abort,
        private readonly HttpRequest $request
    ) {
    }

    /**
     * @param int $page
     * @return array<string, mixed>|Response
     */
    #[Route('', methods: 'GET')]
    #[Request(['page' => 'int'])]
    public function indexAction($page = 0)
    {
        if (!$this->currentUser->isAuthenticated()) {
            return $this->login();
        }

        $userId = (int) $this->currentUser->getId();
        $limit = 20;
        $page = max(1, (int) $page);
        $total = $this->orders->query()->where(['user_id' => $userId])->count();
        $rows = $this->orders->findByUser($userId, $limit, ($page - 1) * $limit);
        $dateFormatter = $this->dateFormatter;
        $url = $this->url;

        $orders = array_map(static fn (Order $order): array => [
            'id' => (int) $order->id,
            'order_no' => (string) $order->order_no,
            'status' => (string) __('sitekit-shop.lib.order_status.'.$order->status),
            'total' => (int) $order->total,
            'date' => $order->created === null ? '' : $dateFormatter->formatDate($order->created, 'mediumDate'),
            'url' => $url->route('shop/user/orders/detail', ['id' => (int) $order->id]),
        ], $rows);

        return [
            '$view' => [
                'title' => __('sitekit-shop.user_center.my_orders'),
                'name' => 'shop/user-center/orders.php',
            ],
            'orders' => $orders,
            'total' => $total,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / $limit)),
            'userHeader' => $this->header->for($this->currentUser),
            'sections' => $this->sections->allowed($this->currentUser),
            'currentPath' => '/user/orders',
        ];
    }

    /**
     * @param int $id
     * @return array<string, mixed>|Response
     */
    #[Route('/{id}', name: 'detail', requirements: ['id' => '\d+'], methods: 'GET')]
    #[Request(['id' => 'int'])]
    public function detailAction($id = 0)
    {
        if (!$this->currentUser->isAuthenticated()) {
            return $this->login();
        }

        $order = $this->own((int) $id);
        $snapshot = $this->checkout->snapshot($order);
        $invoice = $this->invoices->findByOrder((int) $order->id);
        $reviews = [];

        foreach ($this->reviews->findByOrder((int) $order->id) as $review) {
            $reviews[(int) $review->order_item_id] = $this->reviewService->present($review);
        }

        return [
            '$view' => [
                'title' => __('sitekit-shop.user_center.order').' '.$order->order_no,
                'name' => 'shop/user-center/order.php',
            ],
            'order' => $snapshot,
            'refunds' => array_map(fn (array $refund): array => [
                'refund_no' => (string) $refund['refund_no'],
                'amount' => (int) $refund['amount'],
                'reason' => (string) $refund['reason'],
                'status' => (string) __('sitekit-shop.lib.refund_status.'.$refund['status']),
                'created' => (string) ($refund['created'] ?? ''),
            ], $this->refunds->refunds($order)),
            'invoice' => $invoice === null ? null : $this->invoiceService->present($invoice),
            'reviews' => $reviews,
            'canReview' => (string) $order->status === Order::STATUS_COMPLETED,
            'afterSales' => $this->afterSaleService->ticketsForOrder((int) $order->id),
            'canApplyAfterSale' => $this->afterSaleService->canApply($order),
            'afterSaleTypes' => AfterSale::types(),
            'canRequestRefund' => $this->canRequestRefund($order),
            'refundRequested' => $this->request->query->get('refund') === '1',
            'refundError' => (string) $this->request->query->get('error', ''),
            'reviewSubmitted' => $this->request->query->get('review') === '1',
            'reviewError' => $this->request->query->get('review_error') === '1',
            'afterSaleSubmitted' => $this->request->query->get('after_sale') === '1',
            'afterSaleError' => $this->request->query->get('after_sale_error') === '1',
            'csrf' => $this->csrf->generate(),
            'orderUrl' => $this->url->route('shop/order', ['token' => (string) $order->query_token]),
            'userHeader' => $this->header->for($this->currentUser),
            'sections' => $this->sections->allowed($this->currentUser),
            'currentPath' => '/user/orders',
        ];
    }

    /**
     * 提交退款申请：只登记待处理记录，实际退款仍由后台人工完成。
     *
     * @param int $id
     * @param string $reason
     * @return Response
     */
    #[Route('/{id}/refund', name: 'refund', requirements: ['id' => '\d+'], methods: 'POST')]
    #[Request(['id' => 'int', 'reason' => 'string'])]
    public function refundAction($id = 0, $reason = '')
    {
        if (!$this->currentUser->isAuthenticated()) {
            return $this->login();
        }

        $order = $this->own((int) $id);
        $detailUrl = $this->url->route('shop/user/orders/detail', ['id' => (int) $order->id]);

        if (trim((string) $reason) === '' || !$this->canRequestRefund($order)) {
            return $this->redirector->redirect($detailUrl, ['error' => '1']);
        }

        $this->refunds->request($order, (string) $reason, (int) $this->currentUser->getId());

        return $this->redirector->redirect($detailUrl, ['refund' => '1']);
    }

    /**
     * 提交订单项评价。
     *
     * @param int $id
     * @param int $itemId
     * @param int $rating
     * @param string $content
     * @return Response
     */
    #[Route('/{id}/review', name: 'review', requirements: ['id' => '\d+'], methods: 'POST')]
    #[Request(['id' => 'int', 'item_id' => 'int', 'rating' => 'int', 'content' => 'string'])]
    public function reviewAction($id = 0, $itemId = 0, $rating = 5, $content = '')
    {
        if (!$this->currentUser->isAuthenticated()) {
            return $this->login();
        }

        $order = $this->own((int) $id);
        $detailUrl = $this->url->route('shop/user/orders/detail', ['id' => (int) $order->id]);

        try {
            $this->reviewService->submit(
                $order,
                (int) $itemId,
                (int) $this->currentUser->getId(),
                (int) $rating,
                (string) $content
            );
        } catch (HttpExceptionInterface $error) {
            return $this->redirector->redirect($detailUrl, ['review_error' => '1']);
        }

        return $this->redirector->redirect($detailUrl, ['review' => '1']);
    }

    /**
     * 提交售后申请并跳转到工单详情。
     *
     * @param int $id
     * @param int $orderItemId
     * @param string $type
     * @param string $reason
     * @param string $description
     * @return Response
     */
    #[Route('/{id}/after-sale', name: 'after-sale', requirements: ['id' => '\d+'], methods: 'POST')]
    #[Request([
        'id' => 'int',
        'order_item_id' => 'int',
        'type' => 'string',
        'reason' => 'string',
        'description' => 'string',
    ])]
    public function afterSaleAction($id = 0, $orderItemId = 0, $type = 'other', $reason = '', $description = '')
    {
        if (!$this->currentUser->isAuthenticated()) {
            return $this->login();
        }

        $order = $this->own((int) $id);
        $detailUrl = $this->url->route('shop/user/orders/detail', ['id' => (int) $order->id]);

        try {
            $ticket = $this->afterSaleService->create($order, (int) $this->currentUser->getId(), [
                'order_item_id' => (int) $orderItemId,
                'type' => (string) $type,
                'reason' => (string) $reason,
                'description' => (string) $description,
            ]);
        } catch (HttpExceptionInterface $error) {
            return $this->redirector->redirect($detailUrl, ['after_sale_error' => '1']);
        }

        return $this->redirector->redirect(
            $this->url->route('shop/user/after-sales/detail', ['id' => (int) $ticket->id]),
            ['created' => '1']
        );
    }

    private function canRequestRefund(Order $order): bool
    {
        if ($order->refundableAmount() <= 0 || $this->refunds->hasPendingRequest($order)) {
            return false;
        }

        return in_array((string) $order->status, [
            Order::STATUS_PAID,
            Order::STATUS_PROCESSING,
            Order::STATUS_SHIPPED,
            Order::STATUS_COMPLETED,
            Order::STATUS_PARTIALLY_REFUNDED,
        ], true);
    }

    private function own(int $id): Order
    {
        $order = $this->orders->find($id);

        if (!$order instanceof Order || (int) $order->user_id !== (int) $this->currentUser->getId()) {
            $this->abort->abort(404, __('sitekit-shop.lib.order_not_found'));
        }

        return $order;
    }

    private function login(): Response
    {
        return $this->redirector->redirect($this->url->route('user/login'), ['redirect' => $this->url->current()]);
    }
}
