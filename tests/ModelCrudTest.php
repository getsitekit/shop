<?php

declare(strict_types=1);

namespace Sitekit\Shop\Tests;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Types\Type;
use PHPUnit\Framework\TestCase;
use Sitekit\SDK\Persistence\Types\JsonArrayFieldType;
use Sitekit\SDK\Event\PrefixedEventBus;
use Sitekit\SDK\Persistence\DatabaseConnection;
use Sitekit\SDK\Persistence\Loader\MappingAnnotationLoader;
use Sitekit\SDK\Persistence\MetadataRegistry;
use Sitekit\SDK\Persistence\UnitOfWork;
use Sitekit\Shop\Model\AfterSale;
use Sitekit\Shop\Model\AfterSaleMessage;
use Sitekit\Shop\Model\Invoice;
use Sitekit\Shop\Model\Order;
use Sitekit\Shop\Model\OrderEvent;
use Sitekit\Shop\Model\OrderItem;
use Sitekit\Shop\Model\Payment;
use Sitekit\Shop\Model\Product;
use Sitekit\Shop\Model\ProductSku;
use Sitekit\Shop\Model\Refund;
use Sitekit\Shop\Model\Review;
use Sitekit\Shop\Repository\AfterSaleMessageRepository;
use Sitekit\Shop\Repository\AfterSaleRepository;
use Sitekit\Shop\Repository\InvoiceRepository;
use Sitekit\Shop\Repository\OrderEventRepository;
use Sitekit\Shop\Repository\OrderRepository;
use Sitekit\Shop\Repository\PaymentRepository;
use Sitekit\Shop\Repository\ProductRepository;
use Sitekit\Shop\Repository\RefundRepository;
use Sitekit\Shop\Repository\ReviewRepository;
use Sitekit\Shop\Repository\SkuRepository;

/**
 * 数据模型与仓储 CRUD：在内存 SQLite 中执行全部迁移后验证读写。
 */
final class ModelCrudTest extends TestCase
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

    public function testProductAndSkuCrud(): void
    {
        $products = new ProductRepository($this->manager);

        /** @var Product $product */
        $product = $products->create([
            'slug' => 'tomato',
            'title' => '番茄',
            'status' => Product::STATUS_PUBLISHED,
            'pricing_mode' => Product::PRICING_WEIGHT,
        ]);
        $products->save($product);

        self::assertNotNull($product->id);
        self::assertNotNull($product->created);

        $found = $products->findBySlug('tomato');
        self::assertInstanceOf(Product::class, $found);
        self::assertSame('番茄', $found->title);
        self::assertCount(1, $products->findPublished());

        $skus = new SkuRepository($this->manager);

        /** @var ProductSku $sku */
        $sku = $skus->create([
            'product_id' => $product->id,
            'sku_code' => 'TOM-500',
            'title' => '500g/份',
            'price' => 1200,
            'weight' => 500,
            'stock' => 10,
        ]);
        $skus->save($sku);

        $foundSku = $skus->findByCode('TOM-500');
        self::assertInstanceOf(ProductSku::class, $foundSku);
        self::assertSame(1200, $foundSku->price);
        self::assertSame(10, $foundSku->availableStock());

        $foundSku->stock = 8;
        $skus->save($foundSku);
        self::assertSame(8, $skus->findByCode('TOM-500')->stock);

        $skus->remove($foundSku);
        self::assertNull($skus->findByCode('TOM-500'));

        $products->remove($found);
        self::assertNull($products->findBySlug('tomato'));
    }

    public function testOrderItemsAndRelations(): void
    {
        $orders = new OrderRepository($this->manager);

        /** @var Order $order */
        $order = $orders->create([
            'order_no' => 'SK202612070001',
            'query_token' => 'token-0001',
            'contact_name' => '张三',
            'contact_phone' => '13800000000',
            'subtotal' => 2400,
            'shipping_fee' => 500,
            'total' => 2900,
        ]);
        $orders->save($order);

        self::assertNotNull($order->id);
        self::assertSame(2900, $order->outstandingAmount());

        /** @var OrderItem $item */
        $item = $this->manager->load(
            $this->manager->getMetadata(OrderItem::class),
            [
                'order_id' => $order->id,
                'product_title' => '番茄',
                'sku_code' => 'TOM-500',
                'price' => 1200,
                'quantity' => 2,
                'amount' => 2400,
                'created' => new \DateTime(),
            ]
        );
        $this->manager->save($item);

        $loaded = $orders->query()->related('items')->where(['id' => $order->id])->first();
        self::assertInstanceOf(Order::class, $loaded);
        self::assertCount(1, $loaded->allItems());
        self::assertSame(2400, $loaded->allItems()[0]->amount);

        $order->paid_amount = 2900;
        $orders->save($order);
        self::assertSame(2900, $orders->findByOrderNo('SK202612070001')->paid_amount);
        self::assertTrue($orders->findByOrderNo('SK202612070001')->isPaid());
    }

    public function testPaymentRefundAndOrderEvent(): void
    {
        $orders = new OrderRepository($this->manager);
        $payments = new PaymentRepository($this->manager);
        $refunds = new RefundRepository($this->manager);
        $events = new OrderEventRepository($this->manager);

        /** @var Order $order */
        $order = $orders->create([
            'order_no' => 'SK202612070002',
            'query_token' => 'token-0002',
            'total' => 1000,
        ]);
        $orders->save($order);

        /** @var Payment $payment */
        $payment = $payments->create([
            'order_id' => $order->id,
            'status' => Payment::STATUS_CONFIRMED,
            'amount' => 1000,
            'method' => Payment::METHOD_BANK_TRANSFER,
        ]);
        $payments->save($payment);

        self::assertCount(1, $payments->findByOrder($order->id));
        self::assertNotNull($payments->findConfirmedByOrder($order->id));

        /** @var Refund $refund */
        $refund = $refunds->create([
            'order_id' => $order->id,
            'payment_id' => $payment->id,
            'refund_no' => 'RF202612070001',
            'amount' => 300,
        ]);
        $refunds->save($refund);

        self::assertSame(300, $refunds->findByRefundNo('RF202612070001')->amount);

        $events->record($order->id, OrderEvent::TYPE_PAID, Order::STATUS_PENDING_PAYMENT, Order::STATUS_PAID, '确认收款');

        $timeline = $events->findByOrder($order->id);
        self::assertCount(1, $timeline);
        self::assertSame(OrderEvent::TYPE_PAID, $timeline[0]->type);
    }

    public function testReviewInvoiceAndAfterSaleCrud(): void
    {
        $reviews = new ReviewRepository($this->manager);
        $invoices = new InvoiceRepository($this->manager);
        $tickets = new AfterSaleRepository($this->manager);
        $messages = new AfterSaleMessageRepository($this->manager);

        /** @var Review $review */
        $review = $reviews->create([
            'product_id' => 1,
            'order_id' => 2,
            'order_item_id' => 3,
            'user_id' => 1,
            'rating' => 5,
            'content' => '很好',
            'status' => Review::STATUS_APPROVED,
        ]);
        $reviews->save($review);

        self::assertNotNull($review->id);
        self::assertInstanceOf(Review::class, $reviews->findByOrderItem(3));
        self::assertSame(5, $reviews->findByOrderItem(3)->rating);

        /** @var Invoice $invoice */
        $invoice = $invoices->create([
            'order_id' => 2,
            'user_id' => 1,
            'type' => Invoice::TYPE_COMPANY,
            'title' => '测试公司',
            'tax_no' => 'TAX-001',
            'email' => 'billing@example.com',
            'amount' => 1000,
            'status' => Invoice::STATUS_PENDING,
        ]);
        $invoices->save($invoice);

        self::assertNotNull($invoice->id);
        self::assertInstanceOf(Invoice::class, $invoices->findByOrder(2));
        self::assertSame('测试公司', $invoices->findByOrder(2)->title);

        /** @var AfterSale $ticket */
        $ticket = $tickets->create([
            'ticket_no' => 'AS-TEST-0001',
            'order_id' => 2,
            'user_id' => 1,
            'type' => AfterSale::TYPE_REFUND,
            'reason' => '不想要了',
            'status' => AfterSale::STATUS_PENDING,
        ]);
        $tickets->save($ticket);

        self::assertNotNull($ticket->id);
        self::assertInstanceOf(AfterSale::class, $tickets->findByTicketNo('AS-TEST-0001'));

        /** @var AfterSaleMessage $message */
        $message = $messages->create([
            'after_sale_id' => $ticket->id,
            'author_type' => AfterSaleMessage::AUTHOR_ADMIN,
            'author_id' => 1,
            'content' => '已收到',
        ]);
        $messages->save($message);

        self::assertNotNull($message->id);
        self::assertNotNull($message->created);
        self::assertCount(1, $messages->findByTicket($ticket->id));
    }
}
