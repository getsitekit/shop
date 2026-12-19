<?php

declare(strict_types=1);

namespace Sitekit\Shop\Controller;

use Sitekit\Contracts\Http\AbortContract;
use Sitekit\Contracts\Http\Attribute\Request;
use Sitekit\Contracts\Http\Attribute\Route;
use Sitekit\Shop\Service\CheckoutService;

/**
 * 订单查询接口：订单号 + 邮箱 / 完整手机号。
 */
#[Route('/api/shop/order', name: 'shop/api/order')]
class OrderApiController
{
    public function __construct(
        private readonly CheckoutService $checkout,
        private readonly AbortContract $abort
    ) {
    }

    /**
     * @param string $orderNo
     * @param string $contact
     * @return array<string, mixed>
     */
    #[Route('/find', methods: 'GET')]
    #[Request(['orderNo' => 'string', 'contact' => 'string', 'cache' => false])]
    public function findAction($orderNo = '', $contact = '')
    {
        $order = $this->checkout->findForLookup((string) $orderNo, (string) $contact);

        if (!$order) {
            $this->abort->abort(404, __('sitekit-shop.lib.order_not_found'));
        }

        return [
            'order' => $this->checkout->snapshot($order),
            'token' => (string) $order->query_token,
        ];
    }
}
