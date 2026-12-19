<?php

declare(strict_types=1);

namespace Sitekit\Shop\Service;

use Sitekit\SDK\Persistence\DatabaseConnection;
use Sitekit\Shop\Model\InventoryLog;
use Sitekit\Shop\Model\Product;
use Sitekit\Shop\Model\ProductSku;
use Sitekit\Shop\Repository\InventoryLogRepository;

/**
 * 库存服务：下单时以条件更新原子扣减，避免并发超卖，并记录库存流水。
 */
class StockService
{
    public function __construct(
        private readonly DatabaseConnection $db,
        private readonly InventoryLogRepository $logs
    ) {
    }

    /**
     * 扣减库存；不限库存 / 预售商品直接通过。
     */
    public function reserve(ProductSku $sku, int $quantity): bool
    {
        $mode = $sku->product instanceof Product ? $sku->product->stock_mode : Product::STOCK_FINITE;

        if (in_array($mode, [Product::STOCK_UNLIMITED, Product::STOCK_PREORDER], true)) {
            return true;
        }

        if ($quantity <= 0) {
            return false;
        }

        $table = $this->db->table('shop_product_sku');

        if ($mode === Product::STOCK_DAILY) {
            $today = date('Y-m-d');
            $this->resetStaleDaily($sku, $today);

            $affected = $this->db->executeStatement(
                "UPDATE {$table} SET daily_stock = daily_stock - ?, stock = stock - ?, daily_date = ? WHERE id = ? AND daily_stock >= ? AND stock >= ?",
                [$quantity, $quantity, $today, (int) $sku->id, $quantity, $quantity]
            );

            if ($affected === 1) {
                $this->logChange(InventoryLog::TYPE_RESERVE, (int) $sku->id, 0, -$quantity, $table);
            }

            return $affected === 1;
        }

        $affected = $this->db->executeStatement(
            "UPDATE {$table} SET stock = stock - ? WHERE id = ? AND stock >= ?",
            [$quantity, (int) $sku->id, $quantity]
        );

        if ($affected === 1) {
            $this->logChange(InventoryLog::TYPE_RESERVE, (int) $sku->id, 0, -$quantity, $table);
        }

        return $affected === 1;
    }

    /**
     * 归还库存（取消订单、退款等场景）。
     */
    public function restore(ProductSku $sku, int $quantity, int $orderId = 0, string $note = ''): void
    {
        $mode = $sku->product instanceof Product ? $sku->product->stock_mode : Product::STOCK_FINITE;

        if ($quantity <= 0 || in_array($mode, [Product::STOCK_UNLIMITED, Product::STOCK_PREORDER], true)) {
            return;
        }

        $table = $this->db->table('shop_product_sku');

        if ($mode === Product::STOCK_DAILY) {
            $this->db->executeStatement(
                "UPDATE {$table} SET daily_stock = daily_stock + ?, stock = stock + ? WHERE id = ?",
                [$quantity, $quantity, (int) $sku->id]
            );
        } else {
            $this->db->executeStatement(
                "UPDATE {$table} SET stock = stock + ? WHERE id = ?",
                [$quantity, (int) $sku->id]
            );
        }

        $this->logChange(InventoryLog::TYPE_RESTORE, (int) $sku->id, $orderId, $quantity, $table, $note);
    }

    /**
     * 跨日重置每日库存：把昨日额度恢复为 daily_quota 并更新日期。
     *
     * @return int 重置的 SKU 数量
     */
    public function resetDaily(string $date = ''): int
    {
        $date = $date !== '' ? $date : date('Y-m-d');
        $table = $this->db->table('shop_product_sku');
        $productTable = $this->db->table('shop_product');

        $rows = $this->db->executeQuery(
            "SELECT s.id, s.daily_stock, s.daily_quota, s.stock FROM {$table} s"
            ." INNER JOIN {$productTable} p ON p.id = s.product_id"
            ." WHERE p.stock_mode = ? AND (s.daily_date <> ? OR s.daily_date = '')",
            [Product::STOCK_DAILY, $date]
        )->fetchAllAssociative();

        $reset = 0;

        foreach ($rows as $row) {
            $skuId = (int) $row['id'];
            $before = (int) $row['daily_stock'];
            $quota = (int) $row['daily_quota'];
            $stock = (int) $row['stock'];

            $this->db->executeStatement(
                "UPDATE {$table} SET daily_stock = ?, daily_date = ? WHERE id = ?",
                [$quota, $date, $skuId]
            );

            if ($before !== $quota) {
                $this->logs->record(
                    $skuId,
                    InventoryLog::TYPE_DAILY_RESET,
                    $quota - $before,
                    $stock,
                    $stock,
                    0,
                    __('sitekit-shop.lib.inventory_note_daily_reset')
                );
            }

            ++$reset;
        }

        return $reset;
    }

    /**
     * 下单兜底：跨日且未执行定时重置时，先恢复每日额度。
     */
    private function resetStaleDaily(ProductSku $sku, string $today): void
    {
        $table = $this->db->table('shop_product_sku');
        $affected = $this->db->executeStatement(
            "UPDATE {$table} SET daily_stock = daily_quota, daily_date = ? WHERE id = ? AND (daily_date IS NULL OR daily_date = '' OR daily_date <> ?)",
            [$today, (int) $sku->id, $today]
        );

        if ($affected !== 1) {
            return;
        }

        $before = (int) $sku->daily_stock;
        $quota = (int) $sku->daily_quota;
        $stock = (int) $sku->stock;

        if ($before !== $quota) {
            $this->logs->record(
                (int) $sku->id,
                InventoryLog::TYPE_DAILY_RESET,
                $quota - $before,
                $stock,
                $stock,
                0,
                __('sitekit-shop.lib.inventory_note_daily_reset')
            );
        }
    }

    /**
     * 写入一条库存流水，库存前后值取自条件更新后的实际库存。
     */
    private function logChange(string $type, int $skuId, int $orderId, int $quantity, string $table, string $note = ''): void
    {
        $after = (int) $this->db->fetchOne("SELECT stock FROM {$table} WHERE id = ?", [$skuId]);

        $this->logs->record(
            $skuId,
            $type,
            $quantity,
            $after - $quantity,
            $after,
            $orderId,
            $note
        );
    }
}
