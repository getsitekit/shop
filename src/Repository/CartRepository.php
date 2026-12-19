<?php

declare(strict_types=1);

namespace Sitekit\Shop\Repository;

use Sitekit\Shop\Model\Cart;

/**
 * 购物车仓储。
 *
 * @extends ShopRepository<Cart>
 */
final class CartRepository extends ShopRepository
{
    #[\Override]
    protected function entityClass(): string
    {
        return Cart::class;
    }

    public function findByToken(string $token): ?Cart
    {
        /** @var Cart|null $cart */
        $cart = $this->query()->where(['token' => $token])->first();

        return $cart;
    }

    public function findByUser(int $userId): ?Cart
    {
        /** @var Cart|null $cart */
        $cart = $this->query()->where(['user_id' => $userId])->first();

        return $cart;
    }

    /**
     * 游客购物车按 token 查找，不存在时创建。
     */
    public function findOrCreateForToken(string $token): Cart
    {
        $cart = $this->findByToken($token);

        if ($cart === null) {
            /** @var Cart $cart */
            $cart = $this->create(['token' => $token, 'user_id' => 0]);
            $this->save($cart);
        }

        return $cart;
    }

    /**
     * 登录用户购物车按 user_id 查找，不存在时创建。
     */
    public function findOrCreateForUser(int $userId): Cart
    {
        $cart = $this->findByUser($userId);

        if ($cart === null) {
            /** @var Cart $cart */
            $cart = $this->create([
                'user_id' => $userId,
                'token' => 'user-'.$userId.'-'.bin2hex(random_bytes(8)),
            ]);
            $this->save($cart);
        }

        return $cart;
    }
}
