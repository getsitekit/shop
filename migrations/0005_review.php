<?php

declare(strict_types=1);

use Sitekit\SDK\Persistence\DatabaseConnection;

/**
 * 商品评价表。
 *
 * 每个订单项只允许评价一次；评价需后台审核后才在商品页公开展示。
 */
return [
    'up' => function ($app): void {
        /** @var DatabaseConnection $db */
        $db = $app->get(DatabaseConnection::class);
        $util = $db->utility;

        if (!$util->tableExists('shop_review')) {
            $util->createTable('shop_review', function ($table) {
                $table->addColumn('id', 'integer', ['unsigned' => true, 'length' => 10, 'autoincrement' => true]);
                $table->addColumn('product_id', 'integer', ['default' => 0]);
                $table->addColumn('sku_id', 'integer', ['default' => 0]);
                $table->addColumn('order_id', 'integer', ['default' => 0]);
                $table->addColumn('order_item_id', 'integer', ['default' => 0]);
                $table->addColumn('user_id', 'integer', ['default' => 0]);
                $table->addColumn('rating', 'smallint', ['default' => 5]);
                $table->addColumn('content', 'text');
                $table->addColumn('status', 'smallint', ['default' => 0]);
                $table->addColumn('reply', 'text');
                $table->addColumn('replied_at', 'datetime', ['notnull' => false]);
                $table->addColumn('created', 'datetime');
                $table->addColumn('modified', 'datetime');
                $table->addColumn('data', 'json_array', ['notnull' => false]);
                $table->setPrimaryKey(['id']);
                $table->addUnique(['order_item_id'], 'SHOP_REVIEW_ORDER_ITEM');
                $table->addIndex(['product_id'], 'SHOP_REVIEW_PRODUCT_ID');
                $table->addIndex(['order_id'], 'SHOP_REVIEW_ORDER_ID');
                $table->addIndex(['user_id'], 'SHOP_REVIEW_USER_ID');
                $table->addIndex(['status'], 'SHOP_REVIEW_STATUS');
                $table->addIndex(['created'], 'SHOP_REVIEW_CREATED');
            });
        }
    },

    'down' => function ($app): void {
        /** @var DatabaseConnection $db */
        $db = $app->get(DatabaseConnection::class);
        $util = $db->utility;

        if ($util->tableExists('shop_review')) {
            $util->dropTable('shop_review');
        }
    },
];
