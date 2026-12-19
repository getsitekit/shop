<?php

declare(strict_types=1);

namespace Sitekit\Shop\Controller;

use Sitekit\Contracts\Http\Attribute\Request;
use Sitekit\Contracts\Http\Attribute\Route;
use Sitekit\Contracts\User\AccessRule;
use Sitekit\Shop\Model\InventoryLog;

/**
 * 后台库存流水列表页（Vue 挂载）。
 */
#[Route('/shop/inventory', name: 'shop/inventory-admin')]
#[AccessRule(admin: true)]
final class InventoryAdminController
{
    /**
     * @param array<string, mixed>|null $filter
     * @param int|null $page
     * @return array<string, mixed>
     */
    #[AccessRule('shop.products.manage')]
    #[Request(['filter' => 'array', 'page' => 'int'])]
    public function indexAction($filter = null, $page = null): array
    {
        return [
            '$view' => [
                'title' => __('sitekit-shop.lib.inventory'),
                'name' => 'shop/admin/inventory-index.php',
            ],
            '$data' => [
                'types' => InventoryLog::types(),
                'config' => [
                    'filter' => (object) (is_array($filter) ? $filter : []),
                    'page' => (int) $page,
                ],
            ],
        ];
    }
}
