<?php

declare(strict_types=1);

namespace Sitekit\Shop\Controller;

use Sitekit\Contracts\Http\Attribute\Request;
use Sitekit\Contracts\Http\Attribute\Route;
use Sitekit\Contracts\Http\ResponseFactoryContract;
use Sitekit\Contracts\User\AccessRule;
use Sitekit\Shop\Service\ExportService;
use Sitekit\Shop\Service\ShopStatsService;

/**
 * 后台报表：经营概览与订单 CSV 导出。
 */
#[Route('/shop/report', name: 'shop/report')]
#[AccessRule(admin: true)]
class ReportController
{
    public function __construct(
        private readonly ShopStatsService $stats,
        private readonly ExportService $export,
        private readonly ResponseFactoryContract $response
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    #[AccessRule('shop.reports.export')]
    public function indexAction()
    {
        return [
            '$view' => [
                'title' => __('sitekit-shop.lib.reports'),
                'name' => 'shop/admin/dashboard.php',
            ],
            'stats' => $this->stats->stats(),
        ];
    }

    /**
     * 按筛选条件导出订单 CSV。
     *
     * @return \Symfony\Component\HttpFoundation\Response
     */
    #[Route('/export', name: 'export')]
    #[AccessRule('shop.reports.export')]
    #[Request([
        'status' => 'string',
        'payment_method' => 'string',
        'date_from' => 'string',
        'date_to' => 'string',
        'delivery_date' => 'string',
        'search' => 'string',
    ])]
    public function exportAction(
        $status = '',
        $payment_method = '',
        $date_from = '',
        $date_to = '',
        $delivery_date = '',
        $search = ''
    ) {
        $csv = $this->export->csv([
            'status' => (string) $status,
            'payment_method' => (string) $payment_method,
            'date_from' => (string) $date_from,
            'date_to' => (string) $date_to,
            'delivery_date' => (string) $delivery_date,
            'search' => (string) $search,
        ]);

        return $this->response->make($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="shop-orders-'.date('Ymd-His').'.csv"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
