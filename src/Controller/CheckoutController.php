<?php

declare(strict_types=1);

namespace Sitekit\Shop\Controller;

use Sitekit\Contracts\Http\Attribute\Request;
use Sitekit\Contracts\Http\Attribute\Route;
use Sitekit\Shop\Service\CheckoutService;

/**
 * 结算接口：服务端报价与下单。
 */
#[Route('/api/shop/checkout', name: 'shop/api/checkout')]
class CheckoutController
{
    public function __construct(private readonly CheckoutService $checkout)
    {
    }

    /**
     * @param string $deliveryMethod
     * @return array<string, mixed>
     */
    #[Route('/', methods: 'GET')]
    #[Request(['delivery_method' => 'string'])]
    public function indexAction($deliveryMethod = 'shipping')
    {
        return $this->checkout->quote((string) $deliveryMethod);
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    #[Route('/', methods: 'POST')]
    #[Request(['data' => 'array'])]
    public function placeAction($data = [])
    {
        return $this->checkout->place((array) $data);
    }
}
