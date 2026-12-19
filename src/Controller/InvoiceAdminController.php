<?php

declare(strict_types=1);

namespace Sitekit\Shop\Controller;

use Sitekit\Contracts\Http\Attribute\Request;
use Sitekit\Contracts\Http\Attribute\Route;
use Sitekit\Contracts\User\AccessRule;
use Sitekit\Shop\Model\Invoice;

/**
 * 后台发票列表页（Vue 挂载）。
 */
#[Route('/shop/invoice', name: 'shop/invoice-admin')]
#[AccessRule(admin: true)]
final class InvoiceAdminController
{
    /**
     * @param array<string, mixed>|null $filter
     * @param int|null $page
     * @return array<string, mixed>
     */
    #[Route('')]
    #[Route('/page/{page}', name: 'page', requirements: ['page' => '\d+'])]
    #[AccessRule('shop.invoices.manage')]
    #[Request(['filter' => 'array', 'page' => 'int'])]
    public function indexAction($filter = null, $page = null): array
    {
        return [
            '$view' => [
                'title' => __('sitekit-shop.lib.invoices'),
                'name' => 'shop/admin/invoice-index.php',
            ],
            '$data' => [
                'statuses' => Invoice::statuses(),
                'types' => Invoice::types(),
                'config' => [
                    'filter' => (object) (is_array($filter) ? $filter : []),
                    'page' => (int) $page,
                ],
            ],
        ];
    }
}
