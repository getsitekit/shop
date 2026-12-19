<?php

declare(strict_types=1);

use Sitekit\SDK\Persistence\DatabaseConnection;

/**
 * 商品与 SKU 表。
 */
return [
    'up' => function ($app): void {
        /** @var DatabaseConnection $db */
        $db = $app->get(DatabaseConnection::class);
        $util = $db->utility;

        if (!$util->tableExists('shop_product')) {
            $util->createTable('shop_product', function ($table) {
                $table->addColumn('id', 'integer', ['unsigned' => true, 'length' => 10, 'autoincrement' => true]);
                $table->addColumn('slug', 'string', ['length' => 255]);
                $table->addColumn('title', 'string', ['length' => 255]);
                $table->addColumn('subtitle', 'string', ['length' => 255, 'default' => '']);
                $table->addColumn('summary', 'text');
                $table->addColumn('content', 'text');
                $table->addColumn('status', 'smallint', ['default' => 0]);
                $table->addColumn('product_type', 'string', ['length' => 32, 'default' => 'physical']);
                $table->addColumn('pricing_mode', 'string', ['length' => 32, 'default' => 'fixed']);
                $table->addColumn('stock_mode', 'string', ['length' => 32, 'default' => 'finite']);
                $table->addColumn('fulfillment_type', 'string', ['length' => 32, 'default' => 'shipping']);
                $table->addColumn('cover_id', 'integer', ['default' => 0]);
                $table->addColumn('seo_title', 'string', ['length' => 255, 'default' => '']);
                $table->addColumn('seo_description', 'string', ['length' => 512, 'default' => '']);
                $table->addColumn('og_image_id', 'integer', ['default' => 0]);
                $table->addColumn('priority', 'integer', ['default' => 0]);
                $table->addColumn('data', 'json_array', ['notnull' => false]);
                $table->addColumn('created', 'datetime');
                $table->addColumn('modified', 'datetime');
                $table->setPrimaryKey(['id']);
                $table->addUnique(['slug'], 'SHOP_PRODUCT_SLUG');
                $table->addIndex(['status'], 'SHOP_PRODUCT_STATUS');
                $table->addIndex(['status', 'priority'], 'SHOP_PRODUCT_LIST');
                $table->addIndex(['product_type'], 'SHOP_PRODUCT_TYPE');
                $table->addIndex(['created'], 'SHOP_PRODUCT_CREATED');
            });
        }

        if (!$util->tableExists('shop_product_sku')) {
            $util->createTable('shop_product_sku', function ($table) {
                $table->addColumn('id', 'integer', ['unsigned' => true, 'length' => 10, 'autoincrement' => true]);
                $table->addColumn('product_id', 'integer', ['default' => 0]);
                $table->addColumn('sku_code', 'string', ['length' => 64]);
                $table->addColumn('title', 'string', ['length' => 255, 'default' => '']);
                $table->addColumn('price', 'integer', ['default' => 0]);
                $table->addColumn('compare_price', 'integer', ['default' => 0]);
                $table->addColumn('cost_price', 'integer', ['default' => 0]);
                $table->addColumn('unit', 'string', ['length' => 16, 'default' => 'piece']);
                $table->addColumn('weight', 'integer', ['default' => 0]);
                $table->addColumn('stock', 'integer', ['default' => 0]);
                $table->addColumn('reserved', 'integer', ['default' => 0]);
                $table->addColumn('daily_stock', 'integer', ['default' => 0]);
                $table->addColumn('daily_date', 'string', ['length' => 10, 'default' => '']);
                $table->addColumn('status', 'smallint', ['default' => 1]);
                $table->addColumn('priority', 'integer', ['default' => 0]);
                $table->addColumn('data', 'json_array', ['notnull' => false]);
                $table->addColumn('created', 'datetime');
                $table->addColumn('modified', 'datetime');
                $table->setPrimaryKey(['id']);
                $table->addUnique(['sku_code'], 'SHOP_SKU_CODE');
                $table->addIndex(['product_id'], 'SHOP_SKU_PRODUCT_ID');
                $table->addIndex(['product_id', 'status'], 'SHOP_SKU_PRODUCT_STATUS');
                $table->addIndex(['status'], 'SHOP_SKU_STATUS');
            });
        }
    },

    'down' => function ($app): void {
        /** @var DatabaseConnection $db */
        $db = $app->get(DatabaseConnection::class);
        $util = $db->utility;

        if ($util->tableExists('shop_product_sku')) {
            $util->dropTable('shop_product_sku');
        }

        if ($util->tableExists('shop_product')) {
            $util->dropTable('shop_product');
        }
    },
];
