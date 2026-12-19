<?php

declare(strict_types=1);

namespace Sitekit\Shop\Service;

use Sitekit\Contracts\Extension\ModuleConfigContract;
use Sitekit\Contracts\Http\AbortContract;
use Sitekit\Contracts\Http\UrlGeneratorContract;
use Sitekit\Contracts\User\CurrentUserContract;
use Sitekit\Shop\Model\Cart;
use Sitekit\Shop\Model\CartItem;
use Sitekit\Shop\Model\Product;
use Sitekit\Shop\Model\ProductSku;
use Sitekit\Shop\Repository\CartItemRepository;
use Sitekit\Shop\Repository\CartRepository;
use Sitekit\Shop\Repository\SkuRepository;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * 购物车服务：游客按会话 token、登录用户按 user_id 归属。
 *
 * 价格与库存一律以服务端数据为准，前端传入的数量只作为请求值。
 */
class CartService
{
    public function __construct(
        private readonly CartRepository $carts,
        private readonly CartItemRepository $items,
        private readonly SkuRepository $skus,
        private readonly CurrentUserContract $user,
        private readonly SessionInterface $session,
        private readonly ModuleConfigContract $config,
        private readonly UrlGeneratorContract $url,
        private readonly AbortContract $abort
    ) {
    }

    /**
     * 查找当前购物车；不创建空购物车。
     */
    public function find(): ?Cart
    {
        if ($this->isUser()) {
            return $this->carts->findByUser((int) $this->user->getId());
        }

        $token = $this->session->get($this->sessionKey());

        return is_string($token) && $token !== '' ? $this->carts->findByToken($token) : null;
    }

    /**
     * 获取当前购物车，必要时创建。
     */
    public function cart(): Cart
    {
        if ($this->isUser()) {
            return $this->carts->findOrCreateForUser((int) $this->user->getId());
        }

        $key = $this->sessionKey();
        $token = $this->session->get($key);

        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(16));
            $this->session->set($key, $token);
        }

        return $this->carts->findOrCreateForToken($token);
    }

    /**
     * 加入购物车；数量按可用库存与单件上限收敛。
     *
     * @return array<string, mixed>
     */
    public function add(int $skuId, int $quantity): array
    {
        $sku = $this->skus->query()->where(['id' => $skuId])->related('product')->first();

        if (!$sku instanceof ProductSku || !$sku->isEnabled()) {
            $this->abort->abort(404, __('sitekit-shop.lib.sku_not_found'));
        }

        if (!$sku->product instanceof Product || (int) $sku->product->status !== Product::STATUS_PUBLISHED) {
            $this->abort->abort(400, __('sitekit-shop.lib.product_unavailable'));
        }

        $available = $sku->availableStock();

        if ($available <= 0) {
            $this->abort->abort(400, __('sitekit-shop.lib.out_of_stock'));
        }

        $quantity = max(1, min((int) $this->config->for('shop')->get('cart.max_quantity', 99), $quantity));
        $cart = $this->cart();
        $item = $this->items->findByCartSku((int) $cart->id, $skuId);
        $target = (int) ($item->quantity ?? 0) + $quantity;

        if ($target > $available) {
            $this->abort->abort(400, __('sitekit-shop.lib.insufficient_stock', ['%available%' => $this->displayStock($available)]));
        }

        if (!$item) {
            $item = $this->items->create(['cart_id' => (int) $cart->id, 'sku_id' => $skuId]);
        }

        $this->items->save($item, ['quantity' => $target]);
        $this->carts->save($cart);

        return $this->payload($cart);
    }

    /**
     * 修改条目数量；0 视为删除。
     *
     * @return array<string, mixed>
     */
    public function update(int $itemId, int $quantity): array
    {
        $cart = $this->cart();
        $item = $this->items->query()->where(['id' => $itemId, 'cart_id' => (int) $cart->id])->first();

        if (!$item instanceof CartItem) {
            $this->abort->abort(404, __('sitekit-shop.lib.cart_item_not_found'));
        }

        if ($quantity <= 0) {
            $this->items->remove($item);
            $this->carts->save($cart);

            return $this->payload($cart);
        }

        $sku = $this->skus->query()->where(['id' => (int) $item->sku_id])->related('product')->first();

        if (!$sku instanceof ProductSku) {
            $this->items->remove($item);
            $this->carts->save($cart);

            return $this->payload($cart);
        }

        $available = $sku->availableStock();
        $quantity = max(1, min((int) $this->config->for('shop')->get('cart.max_quantity', 99), $quantity));

        if ($quantity > $available) {
            $this->abort->abort(400, __('sitekit-shop.lib.insufficient_stock', ['%available%' => $this->displayStock($available)]));
        }

        $this->items->save($item, ['quantity' => $quantity]);
        $this->carts->save($cart);

        return $this->payload($cart);
    }

    /**
     * @return array<string, mixed>
     */
    public function remove(int $itemId): array
    {
        $cart = $this->cart();
        $item = $this->items->query()->where(['id' => $itemId, 'cart_id' => (int) $cart->id])->first();

        if ($item instanceof CartItem) {
            $this->items->remove($item);
            $this->carts->save($cart);
        }

        return $this->payload($cart);
    }

    /**
     * @return array<string, mixed>
     */
    public function clear(): array
    {
        $cart = $this->cart();
        $this->items->removeByCart((int) $cart->id);
        $this->carts->save($cart);

        return $this->payload($cart);
    }

    /**
     * 购物车快照：商品信息、单价、数量、可用库存与小计。
     *
     * @return array<string, mixed>
     */
    public function payload(?Cart $cart = null): array
    {
        $items = [];
        $count = 0;
        $subtotal = 0;

        if ($cart?->id) {
            /** @var Cart|null $loaded */
            $loaded = $this->carts->query()
                ->where(['id' => (int) $cart->id])
                ->related('items.sku.product')
                ->first();

            foreach ($loaded?->allItems() ?? [] as $item) {
                $sku = $item->sku;

                if (!$sku instanceof ProductSku) {
                    continue;
                }

                $product = $sku->product;
                $quantity = max(0, (int) $item->quantity);
                $price = max(0, (int) $sku->price);
                $amount = $price * $quantity;
                $available = $sku->availableStock();

                $count += $quantity;
                $subtotal += $amount;

                $items[] = [
                    'id' => (int) $item->id,
                    'sku_id' => (int) $sku->id,
                    'quantity' => $quantity,
                    'price' => $price,
                    'amount' => $amount,
                    'in_stock' => $available >= $quantity && $sku->isEnabled(),
                    'available' => $this->displayStock($available),
                    'sku' => [
                        'id' => (int) $sku->id,
                        'sku_code' => (string) $sku->sku_code,
                        'title' => (string) $sku->title,
                        'unit' => (string) $sku->unit,
                        'weight' => (int) $sku->weight,
                    ],
                    'product' => [
                        'id' => $product instanceof Product ? (int) $product->id : 0,
                        'title' => $product instanceof Product ? (string) $product->title : '',
                        'slug' => $product instanceof Product ? (string) $product->slug : '',
                        'cover' => $product instanceof Product ? (string) $product->get('cover', '') : '',
                        'url' => $product instanceof Product
                            ? $this->url->route('shop/product', ['slug' => $product->slug])
                            : '',
                    ],
                ];
            }
        }

        return [
            'items' => $items,
            'count' => $count,
            'subtotal' => $subtotal,
            'currency' => (string) $this->config->for('shop')->get('currency', 'CNY'),
            'weight_visible' => (bool) $this->config->for('shop')->get('profile.weight_pricing', true),
            'max_quantity' => (int) $this->config->for('shop')->get('cart.max_quantity', 99),
            'cart_url' => $this->url->route('shop/cart'),
        ];
    }

    /**
     * 面向前台的库存显示值；不限库存用 0 表示，由前端显示为「有货」。
     */
    protected function displayStock(int $available): int
    {
        return $available === PHP_INT_MAX ? 0 : $available;
    }

    protected function isUser(): bool
    {
        return $this->user->isAuthenticated() && (int) $this->user->getId() > 0;
    }

    protected function sessionKey(): string
    {
        $key = (string) $this->config->for('shop')->get('cart.session_key', 'shop_cart');

        return $key !== '' ? $key : 'shop_cart';
    }
}
