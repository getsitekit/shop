<?php

declare(strict_types=1);

namespace Sitekit\Shop\Controller;

use Sitekit\Contracts\Http\Attribute\Request;
use Sitekit\Contracts\Http\Attribute\Route;
use Sitekit\Shop\Service\CartService;

/**
 * 前台购物车接口。
 */
#[Route('/api/shop/cart', name: 'shop/api/cart')]
class CartApiController
{
    public function __construct(private readonly CartService $cart)
    {
    }

    /**
     * @return array<string, mixed>
     */
    #[Route('/', methods: 'GET')]
    public function indexAction()
    {
        return $this->cart->payload($this->cart->find());
    }

    /**
     * @return array<string, mixed>
     */
    #[Route('/add', methods: 'POST')]
    #[Request(['skuId' => 'int', 'quantity' => 'int'])]
    public function addAction($skuId = 0, $quantity = 1)
    {
        return $this->cart->add((int) $skuId, (int) $quantity);
    }

    /**
     * @param int $id
     * @return array<string, mixed>
     */
    #[Route('/update/{id}', methods: 'POST', requirements: ['id' => '\d+'])]
    #[Request(['id' => 'int', 'quantity' => 'int'])]
    public function updateAction($id, $quantity = 1)
    {
        return $this->cart->update((int) $id, (int) $quantity);
    }

    /**
     * @param int $id
     * @return array<string, mixed>
     */
    #[Route('/item/{id}', methods: 'DELETE', requirements: ['id' => '\d+'])]
    public function removeAction($id)
    {
        return $this->cart->remove((int) $id);
    }

    /**
     * @return array<string, mixed>
     */
    #[Route('/', methods: 'DELETE')]
    public function clearAction()
    {
        return $this->cart->clear();
    }
}
