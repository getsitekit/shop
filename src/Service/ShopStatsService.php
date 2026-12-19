<?php

declare(strict_types=1);

namespace Sitekit\Shop\Service;

use Sitekit\SDK\Persistence\DatabaseConnection;
use Sitekit\Shop\Model\Order;

/**
 * 商店经营统计：报表页与后台首页小部件共用。
 */
final class ShopStatsService
{
    public function __construct(private readonly DatabaseConnection $db)
    {
    }

    /**
     * @return array<string, int>
     */
    public function stats(): array
    {
        $orders = $this->db->table('shop_order');
        $today = date('Y-m-d').' 00:00:00';
        $tomorrow = date('Y-m-d', strtotime('+1 day')).' 00:00:00';

        $count = fn (string $sql, array $params = []): int => (int) $this->db->fetchOne($sql, $params);
        $sum = fn (string $sql, array $params = []): int => (int) $this->db->fetchOne($sql, $params);

        return [
            'today_orders' => $count("SELECT COUNT(*) FROM {$orders} WHERE created >= ? AND created < ? AND status <> ?", [$today, $tomorrow, Order::STATUS_CANCELLED]),
            'today_sales' => $sum("SELECT COALESCE(SUM(paid_amount), 0) FROM {$orders} WHERE paid_at >= ? AND paid_at < ?", [$today, $tomorrow]),
            'pending_payment' => $count("SELECT COUNT(*) FROM {$orders} WHERE status = ?", [Order::STATUS_PENDING_PAYMENT]),
            'outstanding' => $sum("SELECT COALESCE(SUM(total - paid_amount), 0) FROM {$orders} WHERE status NOT IN (?, ?)", [Order::STATUS_CANCELLED, Order::STATUS_REFUNDED]),
            'pending_shipment' => $count("SELECT COUNT(*) FROM {$orders} WHERE status IN (?, ?)", [Order::STATUS_PAID, Order::STATUS_PROCESSING]),
            'refund_pending' => $count("SELECT COUNT(*) FROM {$orders} WHERE status = ?", [Order::STATUS_REFUND_PENDING]),
            'refunded_total' => $sum("SELECT COALESCE(SUM(refunded_amount), 0) FROM {$orders}"),
            'total_orders' => $count("SELECT COUNT(*) FROM {$orders} WHERE status <> ?", [Order::STATUS_CANCELLED]),
            'total_sales' => $sum("SELECT COALESCE(SUM(paid_amount), 0) FROM {$orders} WHERE status <> ?", [Order::STATUS_CANCELLED]),
        ];
    }
}
