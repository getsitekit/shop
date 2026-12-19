<?php

declare(strict_types=1);

namespace Sitekit\Shop\Tests;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Types\Type;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Sitekit\Contracts\Extension\ModuleConfigContract;
use Sitekit\Contracts\Extension\ModuleSettingsContract;
use Sitekit\Contracts\Http\AbortContract;
use Sitekit\Contracts\Http\UrlGeneratorContract;
use Sitekit\Contracts\Mail\MailDispatcherContract;
use Sitekit\Contracts\Notification\NotificationDispatcherContract;
use Sitekit\Contracts\User\CurrentUserContract;
use Sitekit\Contracts\User\RoleRepositoryContract;
use Sitekit\Contracts\User\UserRepositoryContract;
use Sitekit\SDK\Event\PrefixedEventBus;
use Sitekit\SDK\Persistence\DatabaseConnection;
use Sitekit\SDK\Persistence\Loader\MappingAnnotationLoader;
use Sitekit\SDK\Persistence\MetadataRegistry;
use Sitekit\SDK\Persistence\UnitOfWork;
use Sitekit\SDK\Persistence\Types\JsonArrayFieldType;
use Sitekit\Shop\Model\Cart;
use Sitekit\Shop\Model\CartItem;
use Sitekit\Shop\Model\Courier;
use Sitekit\Shop\Model\Invoice;
use Sitekit\Shop\Model\InventoryLog;
use Sitekit\Shop\Model\Order;
use Sitekit\Shop\Model\OrderEvent;
use Sitekit\Shop\Model\OrderItem;
use Sitekit\Shop\Model\Product;
use Sitekit\Shop\Model\ProductSku;
use Sitekit\Shop\Notification\ShopNotifier;
use Sitekit\Shop\Repository\CartItemRepository;
use Sitekit\Shop\Repository\CartRepository;
use Sitekit\Shop\Repository\InvoiceRepository;
use Sitekit\Shop\Repository\InventoryLogRepository;
use Sitekit\Shop\Repository\OrderEventRepository;
use Sitekit\Shop\Repository\OrderItemRepository;
use Sitekit\Shop\Repository\OrderRepository;
use Sitekit\Shop\Repository\ProductRepository;
use Sitekit\Shop\Repository\SkuRepository;
use Sitekit\Shop\Service\CartService;
use Sitekit\Shop\Service\CheckoutService;
use Sitekit\Shop\Service\InvoiceService;
use Sitekit\Shop\Service\OrderStateMachine;
use Sitekit\Shop\Service\PricingService;
use Sitekit\Shop\Service\StockService;

/**
 * 交易核心单元测试：金额、重量、库存、状态机与幂等。
 */
final class ServiceTest extends TestCase
{
    private DatabaseConnection $connection;

    private UnitOfWork $manager;

    protected function setUp(): void
    {
        if (!Type::hasType('json_array')) {
            Type::addType('json_array', JsonArrayFieldType::class);
        }

        $connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
            'wrapperClass' => DatabaseConnection::class,
        ]);

        self::assertInstanceOf(DatabaseConnection::class, $connection);

        $this->connection = $connection;

        $events = new PrefixedEventBus('model.');
        $metadata = new MetadataRegistry($connection, $events);
        $metadata->loader = new MappingAnnotationLoader();
        $this->manager = new UnitOfWork($connection, $metadata, $events);

        $container = new class ($connection) {
            public function __construct(private readonly DatabaseConnection $db)
            {
            }

            public function get(string $id): mixed
            {
                return $this->db;
            }
        };

        foreach ([
            '0001_product.php',
            '0002_cart.php',
            '0003_order.php',
            '0004_inventory_event.php',
            '0005_review.php',
            '0006_invoice.php',
            '0007_after_sale.php',
            '0008_daily_quota.php',
            '0009_drop_reserved.php',
        ] as $file) {
            $migration = require dirname(__DIR__).'/migrations/'.$file;

            self::assertIsArray($migration);
            ($migration['up'])($container);
        }
    }

    public function testPricingQuoteAppliesShippingDiscountAndAdjustment(): void
    {
        $pricing = new PricingService($this->config([
            'currency' => 'CNY',
            'checkout' => [
                'shipping_fee' => 500,
                'free_shipping_threshold' => 3000,
            ],
        ]));

        $normal = $pricing->quote(2000);

        self::assertSame(500, $normal['shipping_fee']);
        self::assertSame(2500, $normal['total']);

        $freeByThreshold = $pricing->quote(3000);

        self::assertSame(0, $freeByThreshold['shipping_fee']);
        self::assertSame(3000, $freeByThreshold['total']);

        self::assertSame(0, $pricing->quote(2000, 'pickup')['shipping_fee']);
        self::assertSame(2300, $pricing->quote(2000, 'shipping', 300, 100)['total']);
        self::assertSame(0, $pricing->quote(1000, 'shipping', 999999)['total']);
    }

    public function testOrderItemWeightAdjustmentAndRecalculate(): void
    {
        $item = new OrderItem();
        $item->price = 1200;
        $item->quantity = 2;
        $item->weight = 500;

        self::assertSame(500, $item->effectiveWeight());

        $item->actual_weight = 480;
        self::assertSame(480, $item->effectiveWeight());

        $item->recalculate();
        self::assertSame(2400, $item->amount);
    }

    public function testStockReserveAndRestore(): void
    {
        [$product, $sku] = $this->sku(Product::STOCK_FINITE, stock: 5);
        $stock = $this->stockService();

        self::assertTrue($stock->reserve($sku, 2));
        self::assertSame(3, $this->freshSku($sku)->stock);

        self::assertFalse($stock->reserve($sku, 4));
        self::assertSame(3, $this->freshSku($sku)->stock);

        $stock->restore($sku, 2);
        self::assertSame(5, $this->freshSku($sku)->stock);
    }

    public function testStockSkipsUnlimitedProducts(): void
    {
        [, $sku] = $this->sku(Product::STOCK_UNLIMITED, stock: 0);
        $stock = $this->stockService();

        self::assertTrue($stock->reserve($sku, 99));

        $stock->restore($sku, 99);
        self::assertSame(0, $this->freshSku($sku)->stock);
    }

    public function testStockDailyRespectsDailyLimit(): void
    {
        [, $sku] = $this->sku(Product::STOCK_DAILY, stock: 10, dailyStock: 3, dailyQuota: 3);
        $stock = $this->stockService();

        self::assertTrue($stock->reserve($sku, 2));
        $fresh = $this->freshSku($sku);
        self::assertSame(1, $fresh->daily_stock);
        self::assertSame(8, $fresh->stock);

        self::assertFalse($stock->reserve($sku, 2));
    }

    public function testStockDailyAutoResetsBeforeReserving(): void
    {
        [, $sku] = $this->sku(
            Product::STOCK_DAILY,
            stock: 10,
            dailyStock: 1,
            dailyQuota: 5,
            dailyDate: date('Y-m-d', strtotime('-1 day'))
        );
        $stock = $this->stockService();

        self::assertTrue($stock->reserve($sku, 2));

        $fresh = $this->freshSku($sku);
        self::assertSame(3, $fresh->daily_stock);
        self::assertSame(8, $fresh->stock);
        self::assertSame(date('Y-m-d'), $fresh->daily_date);

        $logs = (new InventoryLogRepository($this->manager))->findBySku((int) $sku->id);
        self::assertCount(2, $logs);
        self::assertSame(InventoryLog::TYPE_RESERVE, $logs[0]->type);
        self::assertSame(InventoryLog::TYPE_DAILY_RESET, $logs[1]->type);
        self::assertSame(4, $logs[1]->quantity);
    }

    public function testCourierDictionaryValidatesCompany(): void
    {
        self::assertNotEmpty(Courier::all());
        self::assertTrue(Courier::isValid('顺丰速运'));
        self::assertFalse(Courier::isValid('丰顺'));
        self::assertFalse(Courier::isValid(''));
    }

    public function testStockWritesInventoryLogs(): void
    {
        [, $sku] = $this->sku(Product::STOCK_FINITE, stock: 5);
        $stock = $this->stockService();

        self::assertTrue($stock->reserve($sku, 2));
        $stock->restore($sku, 2, 42, '取消订单');

        $logs = (new InventoryLogRepository($this->manager))->findBySku((int) $sku->id);

        self::assertCount(2, $logs);
        self::assertSame(InventoryLog::TYPE_RESTORE, $logs[0]->type);
        self::assertSame(2, $logs[0]->quantity);
        self::assertSame(3, $logs[0]->stock_before);
        self::assertSame(5, $logs[0]->stock_after);
        self::assertSame(42, $logs[0]->order_id);
        self::assertSame('取消订单', $logs[0]->note);

        self::assertSame(InventoryLog::TYPE_RESERVE, $logs[1]->type);
        self::assertSame(-2, $logs[1]->quantity);
        self::assertSame(5, $logs[1]->stock_before);
        self::assertSame(3, $logs[1]->stock_after);
    }

    public function testDailyResetRestoresQuotaForNewDay(): void
    {
        [, $sku] = $this->sku(
            Product::STOCK_DAILY,
            stock: 10,
            dailyStock: 1,
            dailyQuota: 3,
            dailyDate: date('Y-m-d', strtotime('-1 day'))
        );

        $stock = $this->stockService();

        self::assertSame(1, $stock->resetDaily());

        $fresh = $this->freshSku($sku);

        self::assertSame(3, $fresh->daily_stock);
        self::assertSame(date('Y-m-d'), $fresh->daily_date);

        $logs = (new InventoryLogRepository($this->manager))->findBySku((int) $sku->id);

        self::assertCount(1, $logs);
        self::assertSame(InventoryLog::TYPE_DAILY_RESET, $logs[0]->type);
        self::assertSame(2, $logs[0]->quantity);
        self::assertSame(10, $logs[0]->stock_before);
        self::assertSame(10, $logs[0]->stock_after);

        // 同一天重复执行不再重置。
        self::assertSame(0, $stock->resetDaily());
    }

    public function testStateMachineAllowsLegalTransitionsAndRecordsEvents(): void
    {
        $orders = new OrderRepository($this->manager);
        $events = new OrderEventRepository($this->manager);
        $state = new OrderStateMachine($orders, $events);

        /** @var Order $order */
        $order = $orders->create(['order_no' => 'SK-M8-0001', 'query_token' => 'm8-token']);
        $orders->save($order);

        self::assertTrue($state->can($order, Order::STATUS_PAID));
        self::assertFalse($state->can($order, Order::STATUS_COMPLETED));

        $state->transition($order, Order::STATUS_PAID, 7, '确认收款');
        self::assertSame(Order::STATUS_PAID, $order->status);
        self::assertNotNull($order->paid_at);
        self::assertCount(1, $events->findByOrder((int) $order->id));
        self::assertSame(OrderEvent::TYPE_PAID, $events->findByOrder((int) $order->id)[0]->type);

        // 相同状态不重复记录。
        $state->transition($order, Order::STATUS_PAID);
        self::assertCount(1, $events->findByOrder((int) $order->id));

        $this->expectException(\InvalidArgumentException::class);
        $state->transition($order, Order::STATUS_COMPLETED);
    }

    public function testGenericityAllowsDigitalAndServiceCheckoutWithoutAddress(): void
    {
        $carts = new CartRepository($this->manager);
        $cartItems = new CartItemRepository($this->manager);
        $orders = new OrderRepository($this->manager);
        $config = $this->config([
            'checkout' => ['shipping_fee' => 500, 'require_login' => false],
            'profile' => ['weight_pricing' => false, 'delivery_slots' => false],
        ]);

        $scenarios = [
            Product::FULFILLMENT_DIGITAL => [Product::TYPE_VIRTUAL, 'digital'],
            Product::FULFILLMENT_SERVICE => [Product::TYPE_SERVICE, 'service'],
        ];

        foreach ($scenarios as $fulfillment => [$productType, $label]) {
            /** @var Cart $cart */
            $cart = $carts->create(['token' => 'm10-'.$label]);
            $carts->save($cart);

            [, $sku] = $this->sku(
                Product::STOCK_UNLIMITED,
                0,
                0,
                $fulfillment,
                $productType
            );

            /** @var CartItem $item */
            $item = $cartItems->create([
                'cart_id' => (int) $cart->id,
                'sku_id' => (int) $sku->id,
                'quantity' => 2,
            ]);
            $cartItems->save($item);

            $checkout = $this->checkout($cart, $config, $this->abort());
            $quote = $checkout->quote();
            self::assertFalse($quote['config']['requires_shipping']);
            self::assertFalse($quote['config']['delivery_slots']);
            self::assertFalse($quote['config']['weight_visible']);
            self::assertSame([$fulfillment], $quote['config']['delivery_methods']);

            $result = $checkout->place([
                'contact_name' => '通用性验收',
                'contact_phone' => '13800000000',
            ]);

            self::assertSame($fulfillment, $result['order']['delivery_method']);
            self::assertSame(0, $result['order']['shipping_fee']);
            self::assertFalse($result['order']['weight_visible']);
            self::assertCount(1, $result['order']['items']);
            self::assertSame(2, $result['order']['items'][0]['quantity']);
        }
    }

    public function testCheckoutCreatesInvoiceApplication(): void
    {
        $carts = new CartRepository($this->manager);
        $cartItems = new CartItemRepository($this->manager);
        $invoices = new InvoiceRepository($this->manager);

        /** @var Cart $cart */
        $cart = $carts->create(['token' => 'm11-invoice']);
        $carts->save($cart);

        [, $sku] = $this->sku(Product::STOCK_FINITE, 10);

        /** @var CartItem $item */
        $item = $cartItems->create([
            'cart_id' => (int) $cart->id,
            'sku_id' => (int) $sku->id,
            'quantity' => 1,
        ]);
        $cartItems->save($item);

        $checkout = $this->checkout($cart, $this->config(['checkout' => ['require_login' => false]]), $this->abort());
        $result = $checkout->place([
            'contact_name' => '发票测试',
            'contact_phone' => '13800000000',
            'shipping_address' => '上海市测试路 1 号',
            'invoice_type' => Invoice::TYPE_COMPANY,
            'invoice_title' => '测试公司',
            'invoice_tax_no' => 'TAX-001',
            'invoice_email' => 'billing@example.com',
        ]);

        $invoice = $invoices->findByOrder((int) $result['order']['id']);

        self::assertInstanceOf(Invoice::class, $invoice);
        self::assertSame(Invoice::TYPE_COMPANY, $invoice->type);
        self::assertSame('测试公司', $invoice->title);
        self::assertSame('TAX-001', $invoice->tax_no);
        self::assertSame(Invoice::STATUS_PENDING, $invoice->status);
        self::assertSame((int) $result['order']['total'], $invoice->amount);
    }

    public function testCheckoutRejectsGuestsWhenLoginRequired(): void
    {
        $carts = new CartRepository($this->manager);
        $cartItems = new CartItemRepository($this->manager);

        /** @var Cart $cart */
        $cart = $carts->create(['token' => 'm12-login']);
        $carts->save($cart);

        [, $sku] = $this->sku(Product::STOCK_FINITE, 5);

        /** @var CartItem $item */
        $item = $cartItems->create([
            'cart_id' => (int) $cart->id,
            'sku_id' => (int) $sku->id,
            'quantity' => 1,
        ]);
        $cartItems->save($item);

        $checkout = $this->checkout($cart, $this->config(['checkout' => ['require_login' => true]]), $this->abort());
        $quote = $checkout->quote();

        self::assertTrue($quote['config']['require_login']);
        self::assertFalse($quote['config']['is_authenticated']);

        $this->expectException(\RuntimeException::class);
        $checkout->place([
            'contact_name' => '游客',
            'contact_phone' => '13800000000',
        ]);
    }

    public function testCheckoutReturnsExistingOrderForDuplicateIdempotencyKey(): void
    {
        $orders = new OrderRepository($this->manager);

        /** @var Order $existing */
        $existing = $orders->create([
            'order_no' => 'SK-M8-IDEM',
            'query_token' => 'idem-token',
            'idempotency_key' => 'm8-idem-1',
            'contact_name' => '幂等用户',
            'contact_phone' => '13800000000',
            'total' => 1000,
        ]);
        $orders->save($existing);

        $checkout = new CheckoutService(
            new CartRepository($this->manager),
            $this->createMock(CartService::class),
            new CartItemRepository($this->manager),
            $orders,
            new OrderItemRepository($this->manager),
            new OrderEventRepository($this->manager),
            $this->stockService(),
            new PricingService($this->config([])),
            $this->user(false),
            $this->config(['checkout' => ['require_login' => false]]),
            $this->connection,
            $this->url(),
            $this->createMock(AbortContract::class),
            $this->notifier(),
            new InvoiceService(
                new InvoiceRepository($this->manager),
                new OrderRepository($this->manager),
                $this->notifier(),
                $this->createMock(AbortContract::class)
            )
        );

        $first = $checkout->place(['idempotency_key' => 'm8-idem-1']);
        $second = $checkout->place(['idempotency_key' => 'm8-idem-1']);

        self::assertSame((int) $existing->id, $first['order']['id']);
        self::assertSame((int) $existing->id, $second['order']['id']);
        self::assertSame('idem-token', $first['token']);
    }

    public function testOrderLookupRequiresFullContactProof(): void
    {
        $orders = new OrderRepository($this->manager);

        /** @var Order $order */
        $order = $orders->create([
            'order_no' => 'SK-M13-LOOKUP',
            'query_token' => 'm13-lookup',
            'contact_name' => '查询用户',
            'contact_phone' => '138 0000 0000',
            'contact_email' => 'lookup@example.com',
            'total' => 1000,
        ]);
        $orders->save($order);

        $checkout = new CheckoutService(
            new CartRepository($this->manager),
            $this->createMock(CartService::class),
            new CartItemRepository($this->manager),
            $orders,
            new OrderItemRepository($this->manager),
            new OrderEventRepository($this->manager),
            $this->stockService(),
            new PricingService($this->config([])),
            $this->user(false),
            $this->config([]),
            $this->connection,
            $this->url(),
            $this->createMock(AbortContract::class),
            $this->notifier(),
            new InvoiceService(
                new InvoiceRepository($this->manager),
                new OrderRepository($this->manager),
                $this->notifier(),
                $this->createMock(AbortContract::class)
            )
        );

        self::assertSame((int) $order->id, $checkout->findForLookup('SK-M13-LOOKUP', 'LOOKUP@example.com')?->id);
        self::assertSame((int) $order->id, $checkout->findForLookup('SK-M13-LOOKUP', '138-0000-0000')?->id);
        self::assertNull($checkout->findForLookup('SK-M13-LOOKUP', '0000'));
        self::assertNull($checkout->findForLookup('SK-M13-LOOKUP', '13900000000'));
        self::assertNull($checkout->findForLookup('SK-M13-LOOKUP', 'lookup@example.com.cn'));
    }

    public function testOrderFilteredByKeyword(): void
    {
        $orders = new OrderRepository($this->manager);

        foreach ([['SK-M8-A', '张三'], ['SK-M8-B', '李四']] as $index => [$no, $name]) {
            /** @var Order $order */
            $order = $orders->create([
                'order_no' => $no,
                'query_token' => 'm8-keyword-'.$index,
                'contact_name' => $name,
                'status' => Order::STATUS_PAID,
            ]);
            $orders->save($order);
        }

        $result = $orders->filtered(['search' => 'SK-M8-A']);
        self::assertCount(1, $result);
        self::assertSame('SK-M8-A', $result[0]->order_no);

        self::assertCount(2, $orders->filtered(['status' => Order::STATUS_PAID]));
    }

    /**
     * @return array{0: Product, 1: ProductSku}
     */
    private function sku(
        string $stockMode,
        int $stock,
        int $dailyStock = 0,
        string $fulfillment = Product::FULFILLMENT_SHIPPING,
        string $productType = Product::TYPE_PHYSICAL,
        int $dailyQuota = 0,
        string $dailyDate = ''
    ): array {
        $products = new ProductRepository($this->manager);

        /** @var Product $product */
        $product = $products->create([
            'slug' => 'm8-'.bin2hex(random_bytes(4)),
            'title' => 'M8 商品',
            'status' => Product::STATUS_PUBLISHED,
            'stock_mode' => $stockMode,
            'fulfillment_type' => $fulfillment,
            'product_type' => $productType,
        ]);
        $products->save($product);

        $skus = new SkuRepository($this->manager);

        /** @var ProductSku $sku */
        $sku = $skus->create([
            'product_id' => $product->id,
            'sku_code' => 'M8-'.bin2hex(random_bytes(3)),
            'price' => 1000,
            'stock' => $stock,
            'daily_stock' => $dailyStock,
            'daily_quota' => $dailyQuota,
            'daily_date' => $dailyDate,
        ]);
        $skus->save($sku);
        $sku->product = $product;

        return [$product, $sku];
    }

    private function stockService(): StockService
    {
        return new StockService($this->connection, new InventoryLogRepository($this->manager));
    }

    private function freshSku(ProductSku $sku): ProductSku
    {
        $fresh = (new SkuRepository($this->manager))->find((int) $sku->id);

        self::assertInstanceOf(ProductSku::class, $fresh);

        return $fresh;
    }

    private function checkout(Cart $cart, ModuleConfigContract $config, AbortContract $abort): CheckoutService
    {
        $carts = $this->createMock(CartService::class);
        $carts->method('find')->willReturn($cart);

        return new CheckoutService(
            new CartRepository($this->manager),
            $carts,
            new CartItemRepository($this->manager),
            new OrderRepository($this->manager),
            new OrderItemRepository($this->manager),
            new OrderEventRepository($this->manager),
            $this->stockService(),
            new PricingService($config),
            $this->user(false),
            $config,
            $this->connection,
            $this->url(),
            $abort,
            $this->notifier(),
            new InvoiceService(new InvoiceRepository($this->manager), new OrderRepository($this->manager), $this->notifier(), $abort)
        );
    }

    private function abort(): AbortContract
    {
        $abort = $this->createMock(AbortContract::class);
        $abort->method('abort')->willReturnCallback(
            static function (int $status, string $message = '') {
                throw new \RuntimeException($message !== '' ? $message : 'aborted');
            }
        );

        return $abort;
    }

    private function notifier(): ShopNotifier
    {
        return new ShopNotifier(
            $this->createMock(NotificationDispatcherContract::class),
            $this->createMock(MailDispatcherContract::class),
            $this->url(),
            $this->createMock(RoleRepositoryContract::class),
            $this->createMock(UserRepositoryContract::class),
            $this->config([]),
            $this->createMock(LoggerInterface::class)
        );
    }

    private function user(bool $authenticated, int $id = 0): CurrentUserContract
    {
        $user = $this->createMock(CurrentUserContract::class);
        $user->method('isAuthenticated')->willReturn($authenticated);
        $user->method('getId')->willReturn($id);

        return $user;
    }

    private function url(): UrlGeneratorContract
    {
        $url = $this->createMock(UrlGeneratorContract::class);
        $url->method('route')->willReturn('/shop/order/token');

        return $url;
    }

    /**
     * 支持点号路径的模块配置替身。
     *
     * @param array<string, mixed> $values
     */
    private function config(array $values): ModuleConfigContract
    {
        $settings = new class ($values) implements ModuleSettingsContract {
            /**
             * @param array<string, mixed> $values
             */
            public function __construct(private readonly array $values)
            {
            }

            public function path(): string
            {
                return '';
            }

            public function all(): array
            {
                return $this->values;
            }

            public function get(?string $key = null, mixed $default = null): mixed
            {
                if ($key === null) {
                    return $this->values;
                }

                $value = $this->values;

                foreach (explode('.', $key) as $segment) {
                    if (!is_array($value) || !array_key_exists($segment, $value)) {
                        return $default;
                    }

                    $value = $value[$segment];
                }

                return $value;
            }
        };

        return new class ($settings) implements ModuleConfigContract {
            public function __construct(private readonly ModuleSettingsContract $settings)
            {
            }

            public function for(string $module): ModuleSettingsContract
            {
                return $this->settings;
            }
        };
    }
}
