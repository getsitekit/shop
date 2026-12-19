<?php

declare(strict_types=1);

use Sitekit\SDK\Persistence\DatabaseConnection;

/**
 * 移除未使用的 SKU 预留库存字段。
 *
 * 库存扣减始终直接修改 stock，reserved 从未有写入路径。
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

        if ($table->hasColumn('reserved')) {
            $table->dropColumn('reserved');
            $util->migrate();
        }
    },

    'down' => function ($app): void {
        /** @var DatabaseConnection $db */
        $db = $app->get(DatabaseConnection::class);
        $util = $db->utility;

        if (!$util->tableExists('shop_product_sku')) {
            return;
        }

        $table = $util->getTable('shop_product_sku');

        if (!$table->hasColumn('reserved')) {
            $table->addColumn('reserved', 'integer', ['default' => 0]);
            $util->migrate();
        }
    },
];
