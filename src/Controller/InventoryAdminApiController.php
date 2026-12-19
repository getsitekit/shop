<?php

declare(strict_types=1);

namespace Sitekit\Shop\Controller;

use Sitekit\Contracts\Http\Attribute\Request;
use Sitekit\Contracts\Http\Attribute\Route;
use Sitekit\Contracts\User\AccessRule;
use Sitekit\Shop\Model\InventoryLog;
use Sitekit\Shop\Model\ProductSku;
use Sitekit\Shop\Repository\InventoryLogRepository;

/**
 * 后台库存流水接口：按类型、时间与 SKU 筛选分页。
 */
#[Route('/api/shop/admin/inventory', name: 'shop/api/admin/inventory')]
#[AccessRule('shop.products.manage')]
final class InventoryAdminApiController
{
    public function __construct(private readonly InventoryLogRepository $logs)
    {
    }

    /**
     * @param array<string, mixed> $filter
     * @param int $page
     * @return array<string, mixed>
     */
    #[Route('/', methods: 'GET')]
    #[Request(['filter' => 'array', 'page' => 'int'])]
    public function indexAction($filter = [], $page = 0)
    {
        $filter = array_merge(['search' => '', 'type' => '', 'date_from' => '', 'date_to' => ''], $filter);
        $limit = 20;
        $count = $this->logs->countFiltered($filter);
        $pages = (int) ceil($count / $limit);
        $page = max(0, min(max(0, $pages - 1), (int) $page));

        return [
            'logs' => array_map(
                fn (InventoryLog $log): array => $this->present($log),
                $this->logs->filtered($filter, $limit, $page * $limit)
            ),
            'pages' => $pages,
            'count' => $count,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function present(InventoryLog $log): array
    {
        $sku = $log->sku;
        $type = (string) $log->type;

        return [
            'id' => (int) $log->id,
            'sku_id' => (int) $log->sku_id,
            'sku_code' => $sku instanceof ProductSku ? (string) $sku->sku_code : '',
            'sku_title' => $sku instanceof ProductSku ? (string) $sku->title : '',
            'order_id' => (int) $log->order_id,
            'type' => $type,
            'type_label' => __('sitekit-shop.lib.inventory_type.'.$type),
            'quantity' => (int) $log->quantity,
            'stock_before' => (int) $log->stock_before,
            'stock_after' => (int) $log->stock_after,
            'note' => (string) $log->note,
            'created' => $log->created?->format('c'),
        ];
    }
}
