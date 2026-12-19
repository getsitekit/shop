<?php

declare(strict_types=1);

namespace Sitekit\Shop\Tests;

use Sitekit\Contracts\Http\Attribute\Route;
use Sitekit\Shop\Controller\CartApiController;
use Sitekit\Shop\Controller\CategoryApiController;
use Sitekit\Shop\Controller\CheckoutController;
use Sitekit\Shop\Controller\AfterSaleAdminController;
use Sitekit\Shop\Controller\AfterSaleAdminApiController;
use Sitekit\Shop\Controller\InvoiceAdminController;
use Sitekit\Shop\Controller\InvoiceAdminApiController;
use Sitekit\Shop\Controller\OrderAdminApiController;
use Sitekit\Shop\Controller\OrderAdminController;
use Sitekit\Shop\Controller\OrderApiController;
use Sitekit\Shop\Controller\PaymentAdminController;
use Sitekit\Shop\Controller\PaymentSiteController;
use Sitekit\Shop\Controller\ProductApiController;
use Sitekit\Shop\Controller\ReportController;
use Sitekit\Shop\Controller\ReviewAdminController;
use Sitekit\Shop\Controller\ReviewAdminApiController;
use Sitekit\Shop\Controller\ShopAdminController;
use Sitekit\Shop\Controller\ShopSiteController;
use Sitekit\Shop\Notification\NewOrderType;
use Sitekit\Shop\Notification\OrderPaidType;
use Sitekit\Shop\Notification\OrderRefundedType;
use Sitekit\Shop\Notification\OrderShippedType;
use Sitekit\Shop\Search\AvailableFilter;
use Sitekit\Shop\Search\CategoryFilter;
use Sitekit\Shop\Search\PriceFilter;
use Sitekit\Shop\Search\ProductFulltextFilter;
use Sitekit\Shop\Search\ProductSearcher;
use Sitekit\Shop\UserCenter\MyAfterSalesController;
use Sitekit\Shop\UserCenter\MyAfterSalesSection;
use Sitekit\Shop\UserCenter\MyOrdersController;
use Sitekit\Shop\UserCenter\MyOrdersSection;
use Sitekit\Testing\ExtensionTestCase;

/**
 * 扩展契约测试：验证 extend.php 能被内核编译成模块定义。
 */
final class ExtensionTest extends ExtensionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->useRepository();
    }

    public function testManifestDeclaresLocaleAndAbilities(): void
    {
        $definition = $this->load('shop');

        $this->assertExtensionType($definition);
        $this->assertDeclaresLocale($definition, 'sitekit-shop');

        foreach ([
            'shop.products.manage',
            'shop.categories.manage',
            'shop.orders.manage',
            'shop.reports.export',
        ] as $ability) {
            $this->assertDeclaresAbility($definition, $ability);
        }
    }

    public function testManifestDeclaresControllersAndNode(): void
    {
        $definition = $this->load('shop');

        $nodes = (array) ($definition['nodes'] ?? []);
        self::assertSame(ShopSiteController::class, $nodes['shop']['controller'] ?? null);

        foreach ([
            ShopAdminController::class,
            ProductApiController::class,
            CategoryApiController::class,
            CartApiController::class,
            CheckoutController::class,
            OrderApiController::class,
            PaymentAdminController::class,
            PaymentSiteController::class,
            OrderAdminController::class,
            OrderAdminApiController::class,
            ReportController::class,
            MyOrdersController::class,
        ] as $controller) {
            $this->assertDeclaresController($definition, $controller);
        }
    }

    public function testManifestDeclaresMenus(): void
    {
        $definition = $this->load('shop');

        $this->assertDeclaresMenu($definition, 'shop', ['url' => 'admin/shop/product', 'active' => 'shop/admin*']);
        $this->assertDeclaresMenu($definition, 'shop: products');
        $this->assertDeclaresMenu($definition, 'shop: categories');
        $this->assertDeclaresMenu($definition, 'shop: orders', ['url' => 'admin/shop/order']);
        $this->assertDeclaresMenu($definition, 'shop: reports', ['url' => 'admin/shop/report']);
    }

    public function testManifestDeclaresSearchNotificationsAndUserCenter(): void
    {
        $definition = $this->load('shop');

        $search = (array) ($definition['search'] ?? []);
        self::assertSame(ProductSearcher::class, $search['searchers']['shop_product'] ?? null);
        self::assertSame(ProductFulltextFilter::class, $search['fulltext']['shop_product'] ?? null);
        self::assertSame(CategoryFilter::class, $search['filters']['shop_product']['category'] ?? null);
        self::assertSame(PriceFilter::class, $search['filters']['shop_product']['price'] ?? null);
        self::assertSame(AvailableFilter::class, $search['filters']['shop_product']['available'] ?? null);

        $notifications = (array) ($definition['notifications'] ?? []);
        self::assertContains(NewOrderType::class, $notifications);
        self::assertContains(OrderPaidType::class, $notifications);
        self::assertContains(OrderShippedType::class, $notifications);
        self::assertContains(OrderRefundedType::class, $notifications);

        $userCenter = (array) ($definition['userCenter'] ?? []);
        self::assertContains(MyOrdersSection::class, $userCenter);
        self::assertContains(MyAfterSalesSection::class, $userCenter);
    }

    public function testManifestDeclaresMigrations(): void
    {
        $definition = $this->load('shop');

        self::assertContains('migrations', (array) ($definition['migrations'] ?? []));

        $files = glob(dirname(__DIR__).'/migrations/*.php');
        self::assertIsArray($files);
        self::assertCount(9, $files);

        foreach ($files as $file) {
            $migration = require $file;

            self::assertIsArray($migration, basename($file).' 应返回迁移定义。');
            self::assertArrayHasKey('up', $migration);
            self::assertIsCallable($migration['up']);
        }
    }

    public function testDeclaredControllersExposeRoutes(): void
    {
        $expected = [
            ShopSiteController::class => ['page', 'category', 'search', 'cart', 'checkout', 'order', 'payment', 'product'],
            ProductApiController::class => ['shop/api/product'],
            OrderAdminController::class => ['shop/order-admin'],
            OrderAdminApiController::class => ['shop/api/admin/order'],
            MyOrdersController::class => ['shop/user/orders', 'detail', 'refund', 'review', 'after-sale'],
            ReviewAdminApiController::class => ['shop/api/admin/review'],
            InvoiceAdminApiController::class => ['shop/api/admin/invoice'],
            AfterSaleAdminApiController::class => ['shop/api/admin/after-sale'],
        ];

        foreach ($expected as $class => $names) {
            $routes = $this->routeNames($class);

            foreach ($names as $name) {
                self::assertContains($name, $routes, $class.' 缺少路由名 '.$name);
            }
        }

        foreach ([
            ShopAdminController::class,
            CategoryApiController::class,
            CartApiController::class,
            CheckoutController::class,
            OrderApiController::class,
            PaymentAdminController::class,
            PaymentSiteController::class,
            ReportController::class,
            ReviewAdminController::class,
            ReviewAdminApiController::class,
            InvoiceAdminController::class,
            InvoiceAdminApiController::class,
            AfterSaleAdminController::class,
            AfterSaleAdminApiController::class,
            MyAfterSalesController::class,
        ] as $class) {
            self::assertNotSame([], $this->routeNames($class), $class.' 应声明至少一个路由。');
        }
    }

    /**
     * 收集类与方法上的 Route 属性名。
     *
     * @return array<int, string>
     */
    private function routeNames(string $class): array
    {
        $reflection = new \ReflectionClass($class);
        $names = [];

        foreach ($reflection->getAttributes(Route::class) as $attribute) {
            $name = $attribute->newInstance()->name;
            $name !== null && $names[] = $name;
        }

        foreach ($reflection->getMethods() as $method) {
            foreach ($method->getAttributes(Route::class) as $attribute) {
                $name = $attribute->newInstance()->name;
                $name !== null && $names[] = $name;
            }
        }

        return array_values(array_unique($names));
    }
}
