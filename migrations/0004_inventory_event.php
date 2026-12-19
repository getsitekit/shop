<?php

declare(strict_types=1);

use Sitekit\SDK\Persistence\DatabaseConnection;

/**
 * 库存流水与订单事件表。
 */
return [
    'up' => function ($app): void {
        /** @var DatabaseConnection $db */
        $db = $app->get(DatabaseConnection::class);
        $util = $db->utility;

        if (!$util->tableExists('shop_inventory_log')) {
            $util->createTable('shop_inventory_log', function ($table) {
                $table->addColumn('id', 'integer', ['unsigned' => true, 'length' => 10, 'autoincrement' => true]);
                $table->addColumn('sku_id', 'integer', ['default' => 0]);
                $table->addColumn('order_id', 'integer', ['default' => 0]);
                $table->addColumn('type', 'string', ['length' => 32, 'default' => 'adjust']);
                $table->addColumn('quantity', 'integer', ['default' => 0]);
                $table->addColumn('stock_before', 'integer', ['default' => 0]);
                $table->addColumn('stock_after', 'integer', ['default' => 0]);
                $table->addColumn('note', 'string', ['length' => 255, 'default' => '']);
                $table->addColumn('data', 'json_array', ['notnull' => false]);
                $table->addColumn('created', 'datetime');
                $table->setPrimaryKey(['id']);
                $table->addIndex(['sku_id'], 'SHOP_INVENTORY_LOG_SKU_ID');
                $table->addIndex(['order_id'], 'SHOP_INVENTORY_LOG_ORDER_ID');
                $table->addIndex(['type'], 'SHOP_INVENTORY_LOG_TYPE');
                $table->addIndex(['created'], 'SHOP_INVENTORY_LOG_CREATED');
            });
        }

        if (!$util->tableExists('shop_order_event')) {
            $util->createTable('shop_order_event', function ($table) {
                $table->addColumn('id', 'integer', ['unsigned' => true, 'length' => 10, 'autoincrement' => true]);
                $table->addColumn('order_id', 'integer', ['default' => 0]);
                $table->addColumn('type', 'string', ['length' => 64, 'default' => '']);
                $table->addColumn('from_status', 'string', ['length' => 32, 'default' => '']);
                $table->addColumn('to_status', 'string', ['length' => 32, 'default' => '']);
                $table->addColumn('actor_id', 'integer', ['default' => 0]);
                $table->addColumn('message', 'text');
                $table->addColumn('data', 'json_array', ['notnull' => false]);
                $table->addColumn('created', 'datetime');
                $table->setPrimaryKey(['id']);
                $table->addIndex(['order_id'], 'SHOP_ORDER_EVENT_ORDER_ID');
                $table->addIndex(['type'], 'SHOP_ORDER_EVENT_TYPE');
                $table->addIndex(['created'], 'SHOP_ORDER_EVENT_CREATED');
            });
        }
    },

    'down' => function ($app): void {
        /** @var DatabaseConnection $db */
        $db = $app->get(DatabaseConnection::class);
        $util = $db->utility;

        foreach (['shop_order_event', 'shop_inventory_log'] as $table) {
            if ($util->tableExists($table)) {
                $util->dropTable($table);
            }
        }
    },
];
