<?php

declare(strict_types=1);

namespace Sitekit\Shop\Controller;

use Sitekit\Contracts\Http\Attribute\Route;
use Sitekit\Contracts\User\AccessRule;
use Sitekit\Shop\Service\ShopStatsService;

/**
 * 后台首页商店概览小部件数据。
 */
#[Route('/api/shop/admin/dashboard', name: 'shop/api/admin/dashboard')]
#[AccessRule('shop.orders.manage')]
final class DashboardApiController
{
    public function __construct(private readonly ShopStatsService $stats)
    {
    }

    /**
     * @return array<string, mixed>
     */
    #[Route('/', methods: 'GET')]
    public function indexAction()
    {
        return ['stats' => $this->stats->stats()];
    }
}
