<?php

declare(strict_types=1);

use Sitekit\SDK\Persistence\DatabaseConnection;

/**
 * 售后工单与消息表。
 *
 * 工单可按整单或订单项发起，状态流转：待处理 / 处理中 / 已解决 / 已关闭。
 */
return [
    'up' => function ($app): void {
        /** @var DatabaseConnection $db */
        $db = $app->get(DatabaseConnection::class);
        $util = $db->utility;

        if (!$util->tableExists('shop_after_sale')) {
            $util->createTable('shop_after_sale', function ($table) {
                $table->addColumn('id', 'integer', ['unsigned' => true, 'length' => 10, 'autoincrement' => true]);
                $table->addColumn('ticket_no', 'string', ['length' => 32]);
                $table->addColumn('order_id', 'integer', ['default' => 0]);
                $table->addColumn('order_item_id', 'integer', ['default' => 0]);
                $table->addColumn('user_id', 'integer', ['default' => 0]);
                $table->addColumn('type', 'string', ['length' => 16, 'default' => 'other']);
                $table->addColumn('reason', 'string', ['length' => 255, 'default' => '']);
                $table->addColumn('description', 'text');
                $table->addColumn('status', 'string', ['length' => 16, 'default' => 'pending']);
                $table->addColumn('resolution', 'text');
                $table->addColumn('refund_id', 'integer', ['default' => 0]);
                $table->addColumn('handled_by', 'integer', ['default' => 0]);
                $table->addColumn('handled_at', 'datetime', ['notnull' => false]);
                $table->addColumn('created', 'datetime');
                $table->addColumn('modified', 'datetime');
                $table->addColumn('data', 'json_array', ['notnull' => false]);
                $table->setPrimaryKey(['id']);
                $table->addUnique(['ticket_no'], 'SHOP_AFTER_SALE_TICKET_NO');
                $table->addIndex(['order_id'], 'SHOP_AFTER_SALE_ORDER_ID');
                $table->addIndex(['user_id'], 'SHOP_AFTER_SALE_USER_ID');
                $table->addIndex(['status'], 'SHOP_AFTER_SALE_STATUS');
                $table->addIndex(['type'], 'SHOP_AFTER_SALE_TYPE');
                $table->addIndex(['created'], 'SHOP_AFTER_SALE_CREATED');
            });
        }

        if (!$util->tableExists('shop_after_sale_message')) {
            $util->createTable('shop_after_sale_message', function ($table) {
                $table->addColumn('id', 'integer', ['unsigned' => true, 'length' => 10, 'autoincrement' => true]);
                $table->addColumn('after_sale_id', 'integer', ['default' => 0]);
                $table->addColumn('author_type', 'string', ['length' => 16, 'default' => 'customer']);
                $table->addColumn('author_id', 'integer', ['default' => 0]);
                $table->addColumn('content', 'text');
                $table->addColumn('created', 'datetime');
                $table->addColumn('data', 'json_array', ['notnull' => false]);
                $table->setPrimaryKey(['id']);
                $table->addIndex(['after_sale_id'], 'SHOP_AFTER_SALE_MESSAGE_TICKET');
                $table->addIndex(['created'], 'SHOP_AFTER_SALE_MESSAGE_CREATED');
            });
        }
    },

    'down' => function ($app): void {
        /** @var DatabaseConnection $db */
        $db = $app->get(DatabaseConnection::class);
        $util = $db->utility;

        foreach (['shop_after_sale_message', 'shop_after_sale'] as $table) {
            if ($util->tableExists($table)) {
                $util->dropTable($table);
            }
        }
    },
];
