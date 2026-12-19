<?php

declare(strict_types=1);

namespace Sitekit\Shop\Controller;

use Sitekit\Contracts\Extension\ModuleConfigContract;
use Sitekit\Contracts\Http\AbortContract;
use Sitekit\Contracts\Http\Attribute\Request;
use Sitekit\Contracts\Http\Attribute\Route;
use Sitekit\Contracts\Http\RedirectorContract;
use Sitekit\Contracts\Http\UrlGeneratorContract;
use Sitekit\Shop\Model\Order;
use Sitekit\Shop\Model\Payment;
use Sitekit\Shop\Repository\OrderRepository;
use Sitekit\Shop\Service\PaymentService;

/**
 * 测试支付收银台：仅用于开发与演示，点击按钮即模拟支付成功。
 */
#[Route('/shop/order/{token}/test-pay', name: 'shop/payment')]
final class TestPaymentController
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly PaymentService $payments,
        private readonly ModuleConfigContract $config,
        private readonly UrlGeneratorContract $url,
        private readonly RedirectorContract $redirect,
        private readonly AbortContract $abort
    ) {
    }

    /**
     * @param string $token
     * @return array<string, mixed>
     */
    #[Route('/', name: 'test', methods: 'GET')]
    public function pageAction($token = '')
    {
        $order = $this->order((string) $token);

        return [
            '$view' => [
                'title' => __('sitekit-shop.lib.test_payment').' '.$order->order_no,
                'name' => 'shop/test-payment.php',
            ],
            'order' => $order,
            'amount' => $order->outstandingAmount(),
            'action' => $this->url->route('shop/payment/test', ['token' => (string) $order->query_token]),
            'back' => $this->url->route('shop/order', ['token' => (string) $order->query_token]),
        ];
    }

    /**
     * @param string $token
     */
    #[Route('/', name: 'test/pay', methods: 'POST')]
    #[Request(['csrf' => false])]
    public function payAction($token = '')
    {
        $order = $this->order((string) $token);

        $this->payments->handleCallback(Payment::PROVIDER_TEST, [
            'out_trade_no' => (string) $order->order_no,
            'amount' => $order->outstandingAmount(),
        ]);

        return $this->redirect->redirect($this->url->route('shop/order', [
            'token' => (string) $order->query_token,
        ]));
    }

    private function order(string $token): Order
    {
        if (!(bool) $this->config->for('shop')->get('payment.online.test.enabled', false)) {
            $this->abort->abort(404, __('sitekit-shop.lib.order_not_found'));
        }

        $order = $this->orders->findByQueryToken($token);

        if (!$order instanceof Order) {
            $this->abort->abort(404, __('sitekit-shop.lib.order_not_found'));
        }

        if ((string) $order->payment_method !== Payment::METHOD_ONLINE
            || (string) $order->payment_provider !== Payment::PROVIDER_TEST
        ) {
            $this->abort->abort(404, __('sitekit-shop.lib.order_not_found'));
        }

        return $order;
    }
}
