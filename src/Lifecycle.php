<?php

declare(strict_types=1);

namespace Sitekit\Shop;

use Sitekit\Admin\Dashboard\DashboardService;
use Sitekit\Contracts\Extension\LifecycleContract;
use Sitekit\Contracts\Extension\UpgradeContract;
use Sitekit\Contracts\Foundation\ServiceContainerContract;
use Sitekit\Contracts\Taxonomy\TermRepositoryContract;
use Sitekit\Contracts\User\RoleRepositoryContract;
use Sitekit\SDK\Persistence\DatabaseConnection;

/**
 * Shop 安装 / 卸载 / 升级。
 *
 * 表结构由 `migrations/` 负责；卸载时移除非结构化数据并删除数据表。
 */
final class Lifecycle implements LifecycleContract, UpgradeContract
{
    /**
     * 后台首页默认小部件（安装与升级时写入仪表盘设置）。
     */
    private const array DASHBOARD_WIDGET = [
        'id' => 'shopoverview',
        'type' => 'shop-overview',
        'column' => 0,
        'idx' => 0,
    ];

    public function install(ServiceContainerContract $services, array $config): void
    {
        // 表结构与默认配置由 migrations 与 `settings/1` 能力负责。
        // 后台首页追加商店概览小部件，让安装后即可看到经营数据。
        $dashboard = $services->get(DashboardService::class);
        $widgets = $dashboard->getWidgets();

        if (!isset($widgets['shopoverview'])) {
            $widgets['shopoverview'] = self::DASHBOARD_WIDGET;
            $dashboard->saveWidgets($widgets);
        }
    }

    public function uninstall(ServiceContainerContract $services, array $config): void
    {
        $dashboard = $services->get(DashboardService::class);
        $widgets = $dashboard->getWidgets();

        if (isset($widgets['shopoverview'])) {
            unset($widgets['shopoverview']);
            $dashboard->saveWidgets($widgets);
        }

        /** @var DatabaseConnection $db */
        $db = $services->get(DatabaseConnection::class);
        $util = $db->utility;

        // 分类关联与术语由扩展创建，卸载时一并清理。
        $terms = $services->get(TermRepositoryContract::class);
        $terms->deleteRelationsByModel('shop_product');
        $terms->deleteByTaxonomy('product_category');

        foreach ([
            'shop_after_sale_message',
            'shop_after_sale',
            'shop_invoice',
            'shop_review',
            'shop_order_item',
            'shop_order',
            'shop_payment',
            'shop_refund',
            'shop_inventory_log',
            'shop_order_event',
            'shop_cart_item',
            'shop_cart',
            'shop_product_sku',
            'shop_product',
        ] as $table) {
            if ($util->tableExists($table)) {
                $util->dropTable($table);
            }
        }

        $services->get(RoleRepositoryContract::class)->removePermissionsByPrefix('shop.');
    }

    public function enable(ServiceContainerContract $services, array $config): void
    {
    }

    public function disable(ServiceContainerContract $services, array $config): void
    {
    }

    /**
     * 版本升级：清单在 `lifecycle/1` 的 `upgrades` 里列出待回放版本。
     */
    public function upgrade(string $version, ServiceContainerContract $services, array $config): void
    {
        if ($version !== '0.1.2') {
            return;
        }

        $dashboard = $services->get(DashboardService::class);
        $widgets = $dashboard->getWidgets();

        if (!isset($widgets['shopoverview'])) {
            $widgets['shopoverview'] = self::DASHBOARD_WIDGET;
            $dashboard->saveWidgets($widgets);
        }
    }
}
