<?php

declare(strict_types=1);

namespace Sitekit\Shop\Controller;

use Sitekit\Contracts\Http\AbortContract;
use Sitekit\Contracts\Http\Attribute\Request;
use Sitekit\Contracts\Http\Attribute\Route;
use Sitekit\Contracts\User\AccessRule;
use Sitekit\Contracts\User\CurrentUserContract;
use Sitekit\Shop\Model\Order;
use Sitekit\Shop\Model\Payment;
use Sitekit\Shop\Repository\OrderRepository;
use Sitekit\Shop\Service\CheckoutService;
use Sitekit\Shop\Service\OrderStateMachine;
use Sitekit\Shop\Service\PaymentService;

/**
 * 后台支付接口：支付记录、确认收款与订单状态流转。
 */
#[Route('/api/shop/payment', name: 'shop/api/payment')]
#[AccessRule('shop.orders.manage')]
class PaymentAdminController
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly PaymentService $payments,
        private readonly OrderStateMachine $state,
        private readonly CheckoutService $checkout,
        private readonly CurrentUserContract $user,
        private readonly AbortContract $abort
    ) {
    }

    /**
     * @param int $id
     * @return array<string, mixed>
     */
    #[Route('/order/{id}', methods: 'GET', requirements: ['id' => '\d+'])]
    public function paymentsAction($id)
    {
        $order = $this->order((int) $id);

        return [
            'order' => $this->checkout->snapshot($order),
            'payments' => $this->payments->payments($order),
        ];
    }

    /**
     * @param int $id
     * @return array<string, mixed>
     */
    #[Route('/order/{id}/prepare', methods: 'POST', requirements: ['id' => '\d+'])]
    public function prepareAction($id)
    {
        $payment = $this->payments->prepare($this->order((int) $id));

        return ['payment' => $payment->toArray()];
    }

    /**
     * @param int $id
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    #[Route('/order/{id}/confirm', methods: 'POST', requirements: ['id' => '\d+'])]
    #[Request(['id' => 'int', 'data' => 'array'])]
    public function confirmAction($id, $data = [])
    {
        return $this->payments->confirm($this->order((int) $id), (array) $data, (int) $this->user->getId());
    }

    /**
     * @param int $id
     * @param string $status
     * @param string $message
     * @return array<string, mixed>
     */
    #[Route('/order/{id}/transition', methods: 'POST', requirements: ['id' => '\d+'])]
    #[Request(['id' => 'int', 'status' => 'string', 'message' => 'string'])]
    public function transitionAction($id, $status = '', $message = '')
    {
        $order = $this->order((int) $id);

        if (!array_key_exists((string) $status, Order::statuses())) {
            $this->abort->abort(400, __('sitekit-shop.lib.invalid_status'));
        }

        try {
            $this->state->transition($order, (string) $status, (int) $this->user->getId(), (string) $message);
        } catch (\InvalidArgumentException $error) {
            $this->abort->abort(400, $error->getMessage());
        }

        return ['order' => $this->checkout->snapshot($order)];
    }

    protected function order(int $id): Order
    {
        if (!$order = $this->orders->find($id)) {
            $this->abort->abort(404, __('sitekit-shop.lib.order_not_found'));
        }

        return $order;
    }
}
