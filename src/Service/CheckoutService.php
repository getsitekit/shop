<?php

declare(strict_types=1);

namespace Sitekit\Shop\Service;

use Sitekit\Contracts\Extension\ModuleConfigContract;
use Sitekit\Contracts\Http\AbortContract;
use Sitekit\Contracts\Http\UrlGeneratorContract;
use Sitekit\Contracts\User\CurrentUserContract;
use Sitekit\SDK\Persistence\DatabaseConnection;
use Sitekit\Shop\Model\Cart;
use Sitekit\Shop\Model\Order;
use Sitekit\Shop\Model\OrderEvent;
use Sitekit\Shop\Model\Payment;
use Sitekit\Shop\Model\Product;
use Sitekit\Shop\Model\ProductSku;
use Sitekit\Shop\Notification\ShopNotifier;
use Sitekit\Shop\Repository\CartItemRepository;
use Sitekit\Shop\Repository\CartRepository;
use Sitekit\Shop\Repository\OrderEventRepository;
use Sitekit\Shop\Repository\OrderItemRepository;
use Sitekit\Shop\Repository\OrderRepository;

/**
 * 结算与下单服务。
 *
 * 所有金额与库存以服务端为准；下单在事务内完成库存扣减、订单写入与购物车清空。
 */
class CheckoutService
{
    public function __construct(
        private readonly CartRepository $carts,
        private readonly CartService $cartService,
        private readonly CartItemRepository $cartItems,
        private readonly OrderRepository $orders,
        private readonly OrderItemRepository $orderItems,
        private readonly OrderEventRepository $orderEvents,
        private readonly StockService $stock,
        private readonly PricingService $pricing,
        private readonly CurrentUserContract $user,
        private readonly ModuleConfigContract $config,
        private readonly DatabaseConnection $db,
        private readonly UrlGeneratorContract $url,
        private readonly AbortContract $abort,
        private readonly ShopNotifier $notifier,
        private readonly InvoiceService $invoices
    ) {
    }

    /**
     * 结算页预览：明细、金额与可选支付/配送方式。
     *
     * @return array<string, mixed>
     */
    public function quote(string $deliveryMethod = 'shipping'): array
    {
        $cart = $this->cartService->find();
        $lines = $this->lines($cart);
        $subtotal = array_sum(array_column($lines, 'amount'));
        $fulfillment = $this->fulfillment($lines);
        $requiresShipping = $fulfillment === Product::FULFILLMENT_SHIPPING;
        $quote = $this->pricing->quote((int) $subtotal, $requiresShipping ? $deliveryMethod : $fulfillment);
        $config = $this->config->for('shop');

        return [
            'items' => array_map(fn (array $line): array => $this->lineSnapshot($line), $lines),
            'count' => array_sum(array_column($lines, 'quantity')),
            'subtotal' => (int) $subtotal,
            'quote' => $quote,
            'empty' => $lines === [],
            'config' => [
                'currency' => (string) $config->get('currency', 'CNY'),
                'payment_methods' => $this->paymentMethods(),
                'delivery_methods' => $requiresShipping
                    ? array_values((array) $config->get('checkout.delivery_methods', ['shipping']))
                    : [$fulfillment],
                'requires_shipping' => $requiresShipping,
                'fulfillment_type' => $fulfillment,
                'delivery_slots' => $requiresShipping && (bool) $config->get('profile.delivery_slots', false),
                'weight_visible' => (bool) $config->get('profile.weight_pricing', true),
                'require_login' => (bool) $config->get('checkout.require_login', true),
                'is_authenticated' => $this->user->isAuthenticated(),
            ],
        ];
    }

    /**
     * 创建订单。
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function place(array $data): array
    {
        $config = $this->config->for('shop');

        if ((bool) $config->get('checkout.require_login', true) && !$this->user->isAuthenticated()) {
            $this->abort->abort(403, __('sitekit-shop.lib.login_required'));
        }

        $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));

        if ($idempotencyKey !== '' && $existing = $this->orders->findByIdempotencyKey($idempotencyKey)) {
            return $this->result($existing);
        }

        $cart = $this->cartService->find();
        $lines = $this->lines($cart);

        if ($cart === null || $lines === []) {
            $this->abort->abort(400, __('sitekit-shop.lib.cart_empty_checkout'));
        }

        foreach ($lines as $line) {
            if (!$line['sku']->isEnabled()) {
                $this->abort->abort(400, __('sitekit-shop.lib.product_unavailable'));
            }

            if (!$line['product'] instanceof Product || (int) $line['product']->status !== Product::STATUS_PUBLISHED) {
                $this->abort->abort(400, __('sitekit-shop.lib.product_unavailable'));
            }

            if (!$line['unlimited'] && $line['available'] < $line['quantity']) {
                $this->abort->abort(400, __('sitekit-shop.lib.stock_changed', [
                    '%product%' => (string) $line['product']->title,
                ]));
            }
        }

        $fulfillment = $this->fulfillment($lines);
        $requiresShipping = $fulfillment === Product::FULFILLMENT_SHIPPING;

        if ($requiresShipping) {
            $deliveryMethod = $this->allow($data['delivery_method'] ?? 'shipping', (array) $config->get('checkout.delivery_methods', ['shipping']), 'shipping');
        } else {
            // 数字商品 / 服务无物流，履约方式由商品类型决定。
            $deliveryMethod = $fulfillment;
        }

        $paymentMethods = $this->paymentMethods();
        $paymentMethod = $this->allow($data['payment_method'] ?? ($paymentMethods[0] ?? 'bank_transfer'), $paymentMethods, 'bank_transfer');
        $paymentProvider = Payment::PROVIDER_MANUAL;

        if ($paymentMethod === Payment::METHOD_ONLINE) {
            $paymentProvider = (string) $config->get('payment.online.provider', Payment::PROVIDER_TEST);

            if (!in_array($paymentProvider, [Payment::PROVIDER_ALIPAY, Payment::PROVIDER_TEST], true)) {
                $paymentProvider = Payment::PROVIDER_TEST;
            }
        }

        $contactName = trim((string) ($data['contact_name'] ?? ''));
        $contactPhone = trim((string) ($data['contact_phone'] ?? ''));
        $contactEmail = trim((string) ($data['contact_email'] ?? ''));
        $address = trim((string) ($data['shipping_address'] ?? ''));

        if ($contactName === '') {
            $this->abort->abort(400, __('sitekit-shop.lib.contact_name_required'));
        }

        if ($contactPhone === '') {
            $this->abort->abort(400, __('sitekit-shop.lib.contact_phone_required'));
        }

        if ($contactEmail !== '' && !filter_var($contactEmail, FILTER_VALIDATE_EMAIL)) {
            $this->abort->abort(400, __('sitekit-shop.lib.contact_email_invalid'));
        }

        if ($requiresShipping && $deliveryMethod !== 'pickup' && $address === '') {
            $this->abort->abort(400, __('sitekit-shop.lib.shipping_address_required'));
        }

        $subtotal = (int) array_sum(array_column($lines, 'amount'));
        $quote = $this->pricing->quote($subtotal, $deliveryMethod);
        $status = $paymentMethod === Payment::METHOD_COD ? Order::STATUS_PROCESSING : Order::STATUS_PENDING_PAYMENT;
        $userId = $this->user->isAuthenticated() ? (int) $this->user->getId() : 0;

        $this->db->beginTransaction();

        try {
            foreach ($lines as $line) {
                if (!$this->stock->reserve($line['sku'], (int) $line['quantity'])) {
                    $this->abort->abort(400, __('sitekit-shop.lib.stock_changed', [
                        '%product%' => (string) $line['product']->title,
                    ]));
                }
            }

            $order = $this->orders->create([
                'order_no' => $this->uniqueOrderNo(),
                'user_id' => $userId,
                'status' => $status,
                'payment_method' => $paymentMethod,
                'payment_provider' => $paymentProvider,
                'currency' => (string) $quote['currency'],
                'subtotal' => (int) $quote['subtotal'],
                'shipping_fee' => (int) $quote['shipping_fee'],
                'discount' => (int) $quote['discount'],
                'adjustment' => (int) $quote['adjustment'],
                'total' => (int) $quote['total'],
                'paid_amount' => 0,
                'refunded_amount' => 0,
                'contact_name' => $contactName,
                'contact_phone' => $contactPhone,
                'contact_email' => $contactEmail,
                'shipping_address' => $address,
                'delivery_method' => $deliveryMethod,
                'delivery_date' => trim((string) ($data['delivery_date'] ?? '')),
                'delivery_slot' => trim((string) ($data['delivery_slot'] ?? '')),
                'customer_note' => trim((string) ($data['customer_note'] ?? '')),
                'idempotency_key' => $idempotencyKey !== '' ? $idempotencyKey : null,
                'query_token' => bin2hex(random_bytes(16)),
                'data' => [
                    'invoice' => [
                        'title' => trim((string) ($data['invoice_title'] ?? '')),
                        'tax_no' => trim((string) ($data['invoice_tax_no'] ?? '')),
                    ],
                ],
            ]);

            $this->orders->save($order);

            foreach ($lines as $line) {
                $item = $this->orderItems->create([
                    'order_id' => (int) $order->id,
                    'product_id' => (int) $line['product']->id,
                    'sku_id' => (int) $line['sku']->id,
                    'product_title' => (string) $line['product']->title,
                    'sku_title' => (string) $line['sku']->title,
                    'sku_code' => (string) $line['sku']->sku_code,
                    'unit' => (string) $line['sku']->unit,
                    'price' => (int) $line['price'],
                    'quantity' => (int) $line['quantity'],
                    'weight' => (int) $line['sku']->weight * (int) $line['quantity'],
                    'amount' => (int) $line['amount'],
                ]);

                $this->orderItems->save($item);
            }

            // 下单时登记的发票申请；未填写抬头时不会创建记录。
            $this->invoices->createForOrder($order, $userId, $data);

            $this->orderEvents->record(
                (int) $order->id,
                OrderEvent::TYPE_CREATED,
                '',
                $status,
                __('sitekit-shop.lib.order_created'),
                $userId
            );

            $this->cartItems->removeByCart((int) $cart->id);
            $this->carts->save($cart);

            $this->db->commit();
        } catch (\Throwable $error) {
            if ($this->db->isTransactionActive()) {
                $this->db->rollBack();
            }

            if ($idempotencyKey !== '' && $existing = $this->orders->findByIdempotencyKey($idempotencyKey)) {
                return $this->result($existing);
            }

            throw $error;
        }

        // 事务提交后再发通知，避免通知失败回滚订单。
        $this->notifier->orderCreated($order);

        return $this->result($order);
    }

    /**
     * 订单快照：详情、明细与时间线。
     *
     * @return array<string, mixed>
     */
    public function snapshot(Order $order): array
    {
        /** @var Order|null $loaded */
        $loaded = $this->orders->query()
            ->where(['id' => (int) $order->id])
            ->related('items', 'events')
            ->first();

        $loaded ??= $order;

        return [
            'id' => (int) $loaded->id,
            'order_no' => (string) $loaded->order_no,
            'status' => (string) $loaded->status,
            'status_label' => __('sitekit-shop.lib.order_status.'.$loaded->status),
            'payment_method' => (string) $loaded->payment_method,
            'currency' => (string) $loaded->currency,
            'subtotal' => (int) $loaded->subtotal,
            'shipping_fee' => (int) $loaded->shipping_fee,
            'discount' => (int) $loaded->discount,
            'adjustment' => (int) $loaded->adjustment,
            'total' => (int) $loaded->total,
            'paid_amount' => (int) $loaded->paid_amount,
            'refunded_amount' => (int) $loaded->refunded_amount,
            'contact_name' => (string) $loaded->contact_name,
            'contact_phone' => (string) $loaded->contact_phone,
            'contact_email' => (string) $loaded->contact_email,
            'shipping_address' => (string) $loaded->shipping_address,
            'delivery_method' => (string) $loaded->delivery_method,
            'delivery_date' => (string) $loaded->delivery_date,
            'delivery_slot' => (string) $loaded->delivery_slot,
            'customer_note' => (string) $loaded->customer_note,
            'tracking_company' => (string) $loaded->tracking_company,
            'tracking_no' => (string) $loaded->tracking_no,
            'weight_visible' => (bool) $this->config->for('shop')->get('profile.weight_pricing', true),
            'created' => $loaded->created?->format('c'),
            'items' => array_map(fn ($item): array => [
                'id' => (int) $item->id,
                'product_id' => (int) $item->product_id,
                'sku_id' => (int) $item->sku_id,
                'product_title' => (string) $item->product_title,
                'sku_title' => (string) $item->sku_title,
                'sku_code' => (string) $item->sku_code,
                'unit' => (string) $item->unit,
                'price' => (int) $item->price,
                'quantity' => (int) $item->quantity,
                'weight' => (int) $item->weight,
                'amount' => (int) $item->amount,
            ], $loaded->allItems()),
            'events' => array_map(fn ($event): array => [
                'id' => (int) $event->id,
                'type' => (string) $event->type,
                'from_status' => (string) $event->from_status,
                'to_status' => (string) $event->to_status,
                'message' => (string) $event->message,
                'created' => $event->created?->format('c'),
            ], array_values($loaded->events ?? [])),
        ];
    }

    /**
     * 订单号 + 邮箱 / 完整手机号查询。
     */
    public function findForLookup(string $orderNo, string $contact): ?Order
    {
        $orderNo = trim($orderNo);
        $contact = trim($contact);

        if ($orderNo === '' || $contact === '') {
            return null;
        }

        $order = $this->orders->findByOrderNo($orderNo);

        if (!$order) {
            return null;
        }

        if ($order->contact_email !== '' && mb_strtolower($order->contact_email) === mb_strtolower($contact)) {
            return $order;
        }

        $stored = preg_replace('/\D+/', '', (string) $order->contact_phone) ?? '';
        $digits = preg_replace('/\D+/', '', $contact) ?? '';

        return $stored !== '' && $digits !== '' && hash_equals($stored, $digits) ? $order : null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function result(Order $order): array
    {
        return [
            'order' => $this->snapshot($order),
            'token' => (string) $order->query_token,
            'query_url' => $this->url->route('shop/order', ['token' => (string) $order->query_token]),
        ];
    }

    /**
     * 合并购物车明细并读取最新商品 / 价格 / 库存。
     *
     * @return array<int, array<string, mixed>>
     */
    protected function lines(?Cart $cart): array
    {
        if (!$cart?->id) {
            return [];
        }

        /** @var Cart|null $loaded */
        $loaded = $this->carts->query()
            ->where(['id' => (int) $cart->id])
            ->related('items.sku.product')
            ->first();

        $lines = [];

        foreach ($loaded?->allItems() ?? [] as $item) {
            $sku = $item->sku;

            if (!$sku instanceof ProductSku) {
                continue;
            }

            $quantity = max(0, (int) $item->quantity);

            if ($quantity === 0) {
                continue;
            }

            $available = $sku->availableStock();
            $price = max(0, (int) $sku->price);

            $lines[] = [
                'item' => $item,
                'sku' => $sku,
                'product' => $sku->product,
                'quantity' => $quantity,
                'price' => $price,
                'amount' => $price * $quantity,
                'available' => $available === PHP_INT_MAX ? 0 : $available,
                'unlimited' => $available === PHP_INT_MAX,
            ];
        }

        return $lines;
    }

    /**
     * @param array<string, mixed> $line
     * @return array<string, mixed>
     */
    protected function lineSnapshot(array $line): array
    {
        $product = $line['product'];
        $sku = $line['sku'];
        $cover = $product instanceof Product ? (string) $product->get('cover', '') : '';

        return [
            'product_id' => $product instanceof Product ? (int) $product->id : 0,
            'title' => $product instanceof Product ? (string) $product->title : '',
            'slug' => $product instanceof Product ? (string) $product->slug : '',
            'cover' => $cover,
            'url' => $product instanceof Product ? $this->url->route('shop/product', ['slug' => $product->slug]) : '',
            'sku_title' => (string) $sku->title,
            'sku_code' => (string) $sku->sku_code,
            'unit' => (string) $sku->unit,
            'weight' => (int) $sku->weight,
            'quantity' => (int) $line['quantity'],
            'price' => (int) $line['price'],
            'amount' => (int) $line['amount'],
            'in_stock' => (bool) ($line['unlimited'] || $line['available'] >= $line['quantity']),
            'available' => (int) $line['available'],
        ];
    }

    /**
     * 由购物车商品推导整单履约方式。
     *
     * 只要包含需要物流的商品就按快递处理；否则返回数字发货或服务履约。
     *
     * @param array<int, array<string, mixed>> $lines
     */
    protected function fulfillment(array $lines): string
    {
        if ($lines === []) {
            return Product::FULFILLMENT_SHIPPING;
        }

        $service = false;

        foreach ($lines as $line) {
            $product = $line['product'];

            if (!$product instanceof Product) {
                continue;
            }

            if ($product->requiresShipping()) {
                return Product::FULFILLMENT_SHIPPING;
            }

            if ($product->fulfillment_type === Product::FULFILLMENT_SERVICE) {
                $service = true;
            }
        }

        return $service ? Product::FULFILLMENT_SERVICE : Product::FULFILLMENT_DIGITAL;
    }

    /**
     * 可用支付方式；在线支付启用时自动并入，避免旧配置缺少该选项。
     *
     * @return array<int, string>
     */
    protected function paymentMethods(): array
    {
        $config = $this->config->for('shop');
        $methods = array_values((array) $config->get('checkout.payment_methods', ['bank_transfer']));
        $online = (bool) $config->get('payment.online.enabled', true);

        if ($online && !in_array(Payment::METHOD_ONLINE, $methods, true)) {
            $methods[] = Payment::METHOD_ONLINE;
        }

        if (!$online) {
            $methods = array_values(array_diff($methods, [Payment::METHOD_ONLINE]));
        }

        return $methods;
    }

    protected function uniqueOrderNo(): string
    {
        do {
            $orderNo = 'SK'.date('YmdHis').strtoupper(bin2hex(random_bytes(3)));
        } while ($this->orders->findByOrderNo($orderNo));

        return $orderNo;
    }

    /**
     * @param mixed $value
     * @param array<int, string> $allowed
     */
    protected function allow($value, array $allowed, string $default): string
    {
        $value = (string) $value;

        return in_array($value, $allowed, true) ? $value : $default;
    }
}
