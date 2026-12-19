<?php

declare(strict_types=1);

use Sitekit\SDK\Persistence\DatabaseConnection;

/**
 * 发票申请表。
 *
 * 下单时填写抬头信息，付款后由后台人工登记开票或驳回；不做税控对接。
 */
return [
    'up' => function ($app): void {
        /** @var DatabaseConnection $db */
        $db = $app->get(DatabaseConnection::class);
        $util = $db->utility;

        if (!$util->tableExists('shop_invoice')) {
            $util->createTable('shop_invoice', function ($table) {
                $table->addColumn('id', 'integer', ['unsigned' => true, 'length' => 10, 'autoincrement' => true]);
                $table->addColumn('order_id', 'integer', ['default' => 0]);
                $table->addColumn('user_id', 'integer', ['default' => 0]);
                $table->addColumn('type', 'string', ['length' => 16, 'default' => 'personal']);
                $table->addColumn('title', 'string', ['length' => 255, 'default' => '']);
                $table->addColumn('tax_no', 'string', ['length' => 64, 'default' => '']);
                $table->addColumn('email', 'string', ['length' => 255, 'default' => '']);
                $table->addColumn('amount', 'integer', ['default' => 0]);
                $table->addColumn('status', 'string', ['length' => 16, 'default' => 'pending']);
                $table->addColumn('invoice_no', 'string', ['length' => 64, 'default' => '']);
                $table->addColumn('note', 'text');
                $table->addColumn('issued_at', 'datetime', ['notnull' => false]);
                $table->addColumn('created', 'datetime');
                $table->addColumn('modified', 'datetime');
                $table->addColumn('data', 'json_array', ['notnull' => false]);
                $table->setPrimaryKey(['id']);
                $table->addUnique(['order_id'], 'SHOP_INVOICE_ORDER_ID');
                $table->addIndex(['user_id'], 'SHOP_INVOICE_USER_ID');
                $table->addIndex(['status'], 'SHOP_INVOICE_STATUS');
                $table->addIndex(['created'], 'SHOP_INVOICE_CREATED');
            });
        }
    },

    'down' => function ($app): void {
        /** @var DatabaseConnection $db */
        $db = $app->get(DatabaseConnection::class);
        $util = $db->utility;

        if ($util->tableExists('shop_invoice')) {
            $util->dropTable('shop_invoice');
        }
    },
];
