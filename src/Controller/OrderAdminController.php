<?php

declare(strict_types=1);

namespace Sitekit\Shop\Controller;

use Sitekit\Contracts\Http\AbortContract;
use Sitekit\Contracts\Http\Attribute\Request;
use Sitekit\Contracts\Http\Attribute\Route;
use Sitekit\Contracts\User\AccessRule;
use Sitekit\Shop\Model\Courier;
use Sitekit\Shop\Model\Order;
use Sitekit\Shop\Model\Payment;
use Sitekit\Shop\Repository\OrderRepository;
use Sitekit\Shop\Service\CheckoutService;
use Sitekit\Shop\Service\PaymentService;
use Sitekit\Shop\Service\RefundService;

/**
 * 后台订单页面：列表、详情与打印拣货单。
 */
#[Route('/shop/order', name: 'shop/order-admin')]
#[AccessRule(admin: true)]
class OrderAdminController
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly CheckoutService $checkout,
        private readonly PaymentService $payments,
        private readonly RefundService $refunds,
        private readonly AbortContract $abort
    ) {
    }

    /**
     * @param array<string, mixed>|null $filter
     * @param int|null $page
     * @return array<string, mixed>
     */
    #[AccessRule('shop.orders.manage')]
    #[Request(['filter' => 'array', 'page' => 'int'])]
    public function indexAction($filter = null, $page = null)
    {
        return [
            '$view' => [
                'title' => __('sitekit-shop.lib.orders'),
                'name' => 'shop/admin/order-index.php',
            ],
            '$data' => [
                'statuses' => Order::statuses(),
                'paymentMethods' => Payment::methods(),
                'config' => [
                    'filter' => (object) $filter,
                    'page' => $page,
                ],
            ],
        ];
    }

    /**
     * @param int $id
     * @return array<string, mixed>
     */
    #[Route('/detail', name: 'detail')]
    #[AccessRule('shop.orders.manage')]
    #[Request(['id' => 'int'])]
    public function detailAction($id = 0)
    {
        $order = $this->order((int) $id);

        return [
            '$view' => [
                'title' => __('sitekit-shop.lib.order').' '.$order->order_no,
                'name' => 'shop/admin/order-detail.php',
            ],
            '$data' => [
                'order' => $this->checkout->snapshot($order),
                'payments' => $this->payments->payments($order),
                'refunds' => $this->refunds->refunds($order),
                'statuses' => Order::statuses(),
                'paymentMethods' => Payment::methods(),
                'couriers' => Courier::all(),
                'outstanding' => $order->outstandingAmount(),
                'refundable' => $order->refundableAmount(),
                'can' => [
                    'confirm' => $order->outstandingAmount() > 0
                        && !in_array((string) $order->status, [Order::STATUS_CANCELLED, Order::STATUS_REFUNDED], true),
                    'ship' => in_array((string) $order->status, [Order::STATUS_PAID, Order::STATUS_PROCESSING], true),
                    'cancel' => in_array((string) $order->status, [Order::STATUS_PENDING_PAYMENT, Order::STATUS_PROCESSING], true)
                        && (int) $order->paid_amount === 0,
                    'complete' => (string) $order->status === Order::STATUS_SHIPPED,
                    'refund' => $order->refundableAmount() > 0 && (string) $order->status !== Order::STATUS_CANCELLED,
                ],
            ],
        ];
    }

    /**
     * 打印拣货单 / 发货单。
     *
     * @param int $id
     * @return array<string, mixed>
     */
    #[Route('/print', name: 'print')]
    #[AccessRule('shop.orders.manage')]
    #[Request(['id' => 'int'])]
    public function printAction($id = 0)
    {
        $order = $this->order((int) $id);

        return [
            '$view' => [
                'title' => __('sitekit-shop.lib.picking_slip').' '.$order->order_no,
                'name' => 'shop/admin/order-print.php',
            ],
            'order' => $order,
            'snapshot' => $this->checkout->snapshot($order),
        ];
    }

    protected function order(int $id): Order
    {
        if (!$order = $this->orders->find($id)) {
            $this->abort->abort(404, __('sitekit-shop.lib.order_not_found'));
        }

        return $order;
    }
}
