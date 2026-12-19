<?php

declare(strict_types=1);

use Sitekit\SDK\Persistence\DatabaseConnection;

/**
 * SKU 每日库存额度：跨日重置的基准值。
 */
return [
    'up' => function ($app): void {
        /** @var DatabaseConnection $db */
        $db = $app->get(DatabaseConnection::class);
        $util = $db->utility;

        if (!$util->tableExists('shop_product_sku')) {
            return;
        }

        $table = $util->getTable('shop_product_sku');

        if (!$table->hasColumn('daily_quota')) {
            $table->addColumn('daily_quota', 'integer', ['default' => 0]);
            $util->migrate();
        }

        // 存量数据以当前剩余每日库存作为额度基准。
        $db->executeStatement(
            'UPDATE '.$db->table('shop_product_sku').' SET daily_quota = daily_stock WHERE daily_quota = 0 AND daily_stock > 0'
        );
    },

    'down' => function ($app): void {
        /** @var DatabaseConnection $db */
        $db = $app->get(DatabaseConnection::class);
        $util = $db->utility;

        if (!$util->tableExists('shop_product_sku')) {
            return;
        }

        $table = $util->getTable('shop_product_sku');

        if ($table->hasColumn('daily_quota')) {
            $table->dropColumn('daily_quota');
            $util->migrate();
        }
    },
];
