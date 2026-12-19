<?php

declare(strict_types=1);

namespace Sitekit\Shop\Controller;

use Sitekit\Contracts\Http\AbortContract;
use Sitekit\Contracts\Http\Attribute\Request;
use Sitekit\Contracts\Http\Attribute\Route;
use Sitekit\Contracts\User\AccessRule;
use Sitekit\Shop\Model\AfterSale;
use Sitekit\Shop\Model\Order;
use Sitekit\Shop\Repository\AfterSaleRepository;
use Sitekit\Shop\Repository\OrderRepository;
use Sitekit\Shop\Service\AfterSaleService;

/**
 * 后台售后工单列表与详情页（Vue 挂载）。
 */
#[Route('/shop/after-sale', name: 'shop/after-sale-admin')]
#[AccessRule(admin: true)]
final class AfterSaleAdminController
{
    public function __construct(
        private readonly AfterSaleRepository $tickets,
        private readonly OrderRepository $orders,
        private readonly AfterSaleService $service,
        private readonly AbortContract $abort
    ) {
    }

    /**
     * @param array<string, mixed>|null $filter
     * @param int|null $page
     * @return array<string, mixed>
     */
    #[Route('')]
    #[Route('/page/{page}', name: 'page', requirements: ['page' => '\d+'])]
    #[AccessRule('shop.after-sales.manage')]
    #[Request(['filter' => 'array', 'page' => 'int'])]
    public function indexAction($filter = null, $page = null): array
    {
        return [
            '$view' => [
                'title' => __('sitekit-shop.lib.after_sales'),
                'name' => 'shop/admin/after-sale-index.php',
            ],
            '$data' => [
                'statuses' => AfterSale::statuses(),
                'types' => AfterSale::types(),
                'config' => [
                    'filter' => (object) (is_array($filter) ? $filter : []),
                    'page' => (int) $page,
                ],
            ],
        ];
    }

    /**
     * @param int $id
     * @return array<string, mixed>
     */
    #[Route('/detail', name: 'detail')]
    #[AccessRule('shop.after-sales.manage')]
    #[Request(['id' => 'int'])]
    public function detailAction($id = 0): array
    {
        $ticket = $this->ticket((int) $id);
        $order = $ticket->order instanceof Order ? $ticket->order : $this->orders->find((int) $ticket->order_id);
        $refundable = $order instanceof Order ? $order->refundableAmount() : 0;

        return [
            '$view' => [
                'title' => __('sitekit-shop.lib.after_sale').' '.$ticket->ticket_no,
                'name' => 'shop/admin/after-sale-detail.php',
            ],
            '$data' => [
                'ticket' => $this->service->present($ticket),
                'messages' => $this->service->messages($ticket),
                'statuses' => AfterSale::statuses(),
                'types' => AfterSale::types(),
                'refundable' => $refundable,
                'can' => [
                    'reply' => $ticket->status !== AfterSale::STATUS_CLOSED,
                    'refund' => $refundable > 0 && $ticket->isOpen(),
                ],
            ],
        ];
    }

    private function ticket(int $id): AfterSale
    {
        $ticket = $this->tickets->findDetailed($id);

        if (!$ticket instanceof AfterSale) {
            $this->abort->abort(404, __('sitekit-shop.lib.after_sale_not_found'));
        }

        return $ticket;
    }
}
