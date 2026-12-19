<?php

declare(strict_types=1);

use Sitekit\SDK\Persistence\DatabaseConnection;

/**
 * 购物车与购物车项表。
 */
return [
    'up' => function ($app): void {
        /** @var DatabaseConnection $db */
        $db = $app->get(DatabaseConnection::class);
        $util = $db->utility;

        if (!$util->tableExists('shop_cart')) {
            $util->createTable('shop_cart', function ($table) {
                $table->addColumn('id', 'integer', ['unsigned' => true, 'length' => 10, 'autoincrement' => true]);
                $table->addColumn('user_id', 'integer', ['default' => 0]);
                $table->addColumn('token', 'string', ['length' => 64]);
                $table->addColumn('data', 'json_array', ['notnull' => false]);
                $table->addColumn('created', 'datetime');
                $table->addColumn('modified', 'datetime');
                $table->setPrimaryKey(['id']);
                $table->addUnique(['token'], 'SHOP_CART_TOKEN');
                $table->addIndex(['user_id'], 'SHOP_CART_USER_ID');
                $table->addIndex(['modified'], 'SHOP_CART_MODIFIED');
            });
        }

        if (!$util->tableExists('shop_cart_item')) {
            $util->createTable('shop_cart_item', function ($table) {
                $table->addColumn('id', 'integer', ['unsigned' => true, 'length' => 10, 'autoincrement' => true]);
                $table->addColumn('cart_id', 'integer', ['default' => 0]);
                $table->addColumn('sku_id', 'integer', ['default' => 0]);
                $table->addColumn('quantity', 'integer', ['default' => 0]);
                $table->addColumn('data', 'json_array', ['notnull' => false]);
                $table->addColumn('created', 'datetime');
                $table->addColumn('modified', 'datetime');
                $table->setPrimaryKey(['id']);
                $table->addUnique(['cart_id', 'sku_id'], 'SHOP_CART_ITEM_UNIQUE');
                $table->addIndex(['sku_id'], 'SHOP_CART_ITEM_SKU_ID');
            });
        }
    },

    'down' => function ($app): void {
        /** @var DatabaseConnection $db */
        $db = $app->get(DatabaseConnection::class);
        $util = $db->utility;

        if ($util->tableExists('shop_cart_item')) {
            $util->dropTable('shop_cart_item');
        }

        if ($util->tableExists('shop_cart')) {
            $util->dropTable('shop_cart');
        }
    },
];
