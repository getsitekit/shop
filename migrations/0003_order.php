<?php

declare(strict_types=1);

use Sitekit\SDK\Persistence\DatabaseConnection;

/**
 * 订单、订单项、支付与退款表。
 */
return [
    'up' => function ($app): void {
        /** @var DatabaseConnection $db */
        $db = $app->get(DatabaseConnection::class);
        $util = $db->utility;

        if (!$util->tableExists('shop_order')) {
            $util->createTable('shop_order', function ($table) {
                $table->addColumn('id', 'integer', ['unsigned' => true, 'length' => 10, 'autoincrement' => true]);
                $table->addColumn('order_no', 'string', ['length' => 32]);
                $table->addColumn('user_id', 'integer', ['default' => 0]);
                $table->addColumn('status', 'string', ['length' => 32, 'default' => 'pending_payment']);
                $table->addColumn('payment_method', 'string', ['length' => 32, 'default' => 'bank_transfer']);
                $table->addColumn('payment_provider', 'string', ['length' => 32, 'default' => 'manual']);
                $table->addColumn('currency', 'string', ['length' => 3, 'default' => 'CNY']);
                $table->addColumn('subtotal', 'integer', ['default' => 0]);
                $table->addColumn('shipping_fee', 'integer', ['default' => 0]);
                $table->addColumn('discount', 'integer', ['default' => 0]);
                $table->addColumn('adjustment', 'integer', ['default' => 0]);
                $table->addColumn('total', 'integer', ['default' => 0]);
                $table->addColumn('paid_amount', 'integer', ['default' => 0]);
                $table->addColumn('refunded_amount', 'integer', ['default' => 0]);
                $table->addColumn('contact_name', 'string', ['length' => 100, 'default' => '']);
                $table->addColumn('contact_phone', 'string', ['length' => 32, 'default' => '']);
                $table->addColumn('contact_email', 'string', ['length' => 255, 'default' => '']);
                $table->addColumn('shipping_address', 'text');
                $table->addColumn('delivery_method', 'string', ['length' => 32, 'default' => 'shipping']);
                $table->addColumn('delivery_date', 'string', ['length' => 10, 'default' => '']);
                $table->addColumn('delivery_slot', 'string', ['length' => 32, 'default' => '']);
                $table->addColumn('customer_note', 'text');
                $table->addColumn('admin_note', 'text');
                $table->addColumn('idempotency_key', 'string', ['length' => 64, 'notnull' => false]);
                $table->addColumn('query_token', 'string', ['length' => 64]);
                $table->addColumn('tracking_company', 'string', ['length' => 64, 'default' => '']);
                $table->addColumn('tracking_no', 'string', ['length' => 64, 'default' => '']);
                $table->addColumn('paid_at', 'datetime', ['notnull' => false]);
                $table->addColumn('shipped_at', 'datetime', ['notnull' => false]);
                $table->addColumn('completed_at', 'datetime', ['notnull' => false]);
                $table->addColumn('cancelled_at', 'datetime', ['notnull' => false]);
                $table->addColumn('data', 'json_array', ['notnull' => false]);
                $table->addColumn('created', 'datetime');
                $table->addColumn('modified', 'datetime');
                $table->setPrimaryKey(['id']);
                $table->addUnique(['order_no'], 'SHOP_ORDER_NO');
                $table->addUnique(['query_token'], 'SHOP_ORDER_QUERY_TOKEN');
                $table->addUnique(['idempotency_key'], 'SHOP_ORDER_IDEMPOTENCY_KEY');
                $table->addIndex(['user_id'], 'SHOP_ORDER_USER_ID');
                $table->addIndex(['status'], 'SHOP_ORDER_STATUS');
                $table->addIndex(['status', 'created'], 'SHOP_ORDER_LIST');
                $table->addIndex(['payment_method'], 'SHOP_ORDER_PAYMENT_METHOD');
                $table->addIndex(['delivery_date'], 'SHOP_ORDER_DELIVERY_DATE');
                $table->addIndex(['created'], 'SHOP_ORDER_CREATED');
            });
        }

        if (!$util->tableExists('shop_order_item')) {
            $util->createTable('shop_order_item', function ($table) {
                $table->addColumn('id', 'integer', ['unsigned' => true, 'length' => 10, 'autoincrement' => true]);
                $table->addColumn('order_id', 'integer', ['default' => 0]);
                $table->addColumn('product_id', 'integer', ['default' => 0]);
                $table->addColumn('sku_id', 'integer', ['default' => 0]);
                $table->addColumn('product_title', 'string', ['length' => 255, 'default' => '']);
                $table->addColumn('sku_title', 'string', ['length' => 255, 'default' => '']);
                $table->addColumn('sku_code', 'string', ['length' => 64, 'default' => '']);
                $table->addColumn('unit', 'string', ['length' => 16, 'default' => 'piece']);
                $table->addColumn('price', 'integer', ['default' => 0]);
                $table->addColumn('quantity', 'integer', ['default' => 0]);
                $table->addColumn('weight', 'integer', ['default' => 0]);
                $table->addColumn('actual_weight', 'integer', ['default' => 0]);
                $table->addColumn('amount', 'integer', ['default' => 0]);
                $table->addColumn('adjustment', 'integer', ['default' => 0]);
                $table->addColumn('data', 'json_array', ['notnull' => false]);
                $table->addColumn('created', 'datetime');
                $table->setPrimaryKey(['id']);
                $table->addIndex(['order_id'], 'SHOP_ORDER_ITEM_ORDER_ID');
                $table->addIndex(['product_id'], 'SHOP_ORDER_ITEM_PRODUCT_ID');
                $table->addIndex(['sku_id'], 'SHOP_ORDER_ITEM_SKU_ID');
            });
        }

        if (!$util->tableExists('shop_payment')) {
            $util->createTable('shop_payment', function ($table) {
                $table->addColumn('id', 'integer', ['unsigned' => true, 'length' => 10, 'autoincrement' => true]);
                $table->addColumn('order_id', 'integer', ['default' => 0]);
                $table->addColumn('provider', 'string', ['length' => 32, 'default' => 'manual']);
                $table->addColumn('method', 'string', ['length' => 32, 'default' => 'bank_transfer']);
                $table->addColumn('status', 'string', ['length' => 32, 'default' => 'pending']);
                $table->addColumn('amount', 'integer', ['default' => 0]);
                $table->addColumn('transaction_no', 'string', ['length' => 128, 'default' => '']);
                $table->addColumn('voucher_id', 'integer', ['default' => 0]);
                $table->addColumn('paid_at', 'datetime', ['notnull' => false]);
                $table->addColumn('confirmed_by', 'integer', ['default' => 0]);
                $table->addColumn('confirmed_at', 'datetime', ['notnull' => false]);
                $table->addColumn('note', 'text');
                $table->addColumn('data', 'json_array', ['notnull' => false]);
                $table->addColumn('created', 'datetime');
                $table->addColumn('modified', 'datetime');
                $table->setPrimaryKey(['id']);
                $table->addIndex(['order_id'], 'SHOP_PAYMENT_ORDER_ID');
                $table->addIndex(['status'], 'SHOP_PAYMENT_STATUS');
                $table->addIndex(['provider'], 'SHOP_PAYMENT_PROVIDER');
                $table->addIndex(['transaction_no'], 'SHOP_PAYMENT_TRANSACTION_NO');
                $table->addIndex(['created'], 'SHOP_PAYMENT_CREATED');
            });
        }

        if (!$util->tableExists('shop_refund')) {
            $util->createTable('shop_refund', function ($table) {
                $table->addColumn('id', 'integer', ['unsigned' => true, 'length' => 10, 'autoincrement' => true]);
                $table->addColumn('order_id', 'integer', ['default' => 0]);
                $table->addColumn('payment_id', 'integer', ['default' => 0]);
                $table->addColumn('refund_no', 'string', ['length' => 32]);
                $table->addColumn('amount', 'integer', ['default' => 0]);
                $table->addColumn('reason', 'text');
                $table->addColumn('status', 'string', ['length' => 32, 'default' => 'pending']);
                $table->addColumn('voucher_id', 'integer', ['default' => 0]);
                $table->addColumn('operator_id', 'integer', ['default' => 0]);
                $table->addColumn('completed_at', 'datetime', ['notnull' => false]);
                $table->addColumn('note', 'text');
                $table->addColumn('data', 'json_array', ['notnull' => false]);
                $table->addColumn('created', 'datetime');
                $table->addColumn('modified', 'datetime');
                $table->setPrimaryKey(['id']);
                $table->addUnique(['refund_no'], 'SHOP_REFUND_NO');
                $table->addIndex(['order_id'], 'SHOP_REFUND_ORDER_ID');
                $table->addIndex(['status'], 'SHOP_REFUND_STATUS');
                $table->addIndex(['created'], 'SHOP_REFUND_CREATED');
            });
        }
    },

    'down' => function ($app): void {
        /** @var DatabaseConnection $db */
        $db = $app->get(DatabaseConnection::class);
        $util = $db->utility;

        foreach (['shop_refund', 'shop_payment', 'shop_order_item', 'shop_order'] as $table) {
            if ($util->tableExists($table)) {
                $util->dropTable($table);
            }
        }
    },
];
