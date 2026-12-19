<?php

declare(strict_types=1);

namespace Sitekit\Shop\Repository;

use Sitekit\Shop\Model\CartItem;

/**
 * 购物车条目仓储。
 *
 * @extends ShopRepository<CartItem>
 */
final class CartItemRepository extends ShopRepository
{
    #[\Override]
    protected function entityClass(): string
    {
        return CartItem::class;
    }

    /**
     * @return array<int, CartItem>
     */
    public function findByCart(int $cartId): array
    {
        /** @var array<int, CartItem> $items */
        $items = array_values($this->query()
            ->where(['cart_id' => $cartId])
            ->orderBy('id', 'ASC')
            ->get());

        return $items;
    }

    public function findByCartSku(int $cartId, int $skuId): ?CartItem
    {
        /** @var CartItem|null $item */
        $item = $this->query()->where(['cart_id' => $cartId, 'sku_id' => $skuId])->first();

        return $item;
    }

    public function removeByCart(int $cartId): void
    {
        foreach ($this->findByCart($cartId) as $item) {
            $this->remove($item);
        }
    }
}
