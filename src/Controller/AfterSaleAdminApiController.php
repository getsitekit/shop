<?php

declare(strict_types=1);

namespace Sitekit\Shop\Controller;

use Sitekit\Contracts\Http\AbortContract;
use Sitekit\Contracts\Http\Attribute\Request;
use Sitekit\Contracts\Http\Attribute\Route;
use Sitekit\Contracts\User\AccessRule;
use Sitekit\Contracts\User\CurrentUserContract;
use Sitekit\Shop\Model\AfterSale;
use Sitekit\Shop\Model\AfterSaleMessage;
use Sitekit\Shop\Model\Order;
use Sitekit\Shop\Repository\AfterSaleRepository;
use Sitekit\Shop\Repository\OrderRepository;
use Sitekit\Shop\Service\AfterSaleService;

/**
 * 后台售后接口：列表、回复、状态流转与直接退款。
 */
#[Route('/api/shop/admin/after-sale', name: 'shop/api/admin/after-sale')]
#[AccessRule('shop.after-sales.manage')]
final class AfterSaleAdminApiController
{
    public function __construct(
        private readonly AfterSaleRepository $tickets,
        private readonly OrderRepository $orders,
        private readonly AfterSaleService $service,
        private readonly CurrentUserContract $currentUser,
        private readonly AbortContract $abort
    ) {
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
        $filter = array_merge(['search' => '', 'status' => '', 'type' => ''], $filter);
        $limit = 20;
        $count = $this->tickets->countFiltered($filter);
        $pages = (int) ceil($count / $limit);
        $page = max(0, min(max(0, $pages - 1), (int) $page));

        return [
            'tickets' => array_map(
                fn (AfterSale $ticket): array => $this->service->present($ticket),
                $this->tickets->filtered($filter, $limit, $page * $limit)
            ),
            'pages' => $pages,
            'count' => $count,
        ];
    }

    /**
     * @param int $id
     * @param string $content
     * @return array<string, mixed>
     */
    #[Route('/{id}/reply', methods: 'POST', requirements: ['id' => '\d+'])]
    #[Request(['id' => 'int', 'content' => 'string'])]
    public function replyAction($id, $content = '')
    {
        $this->service->addMessage(
            $this->ticket((int) $id),
            AfterSaleMessage::AUTHOR_ADMIN,
            (int) $this->currentUser->getId(),
            (string) $content
        );

        return ['message' => __('sitekit-shop.lib.after_sale_message_sent')];
    }

    /**
     * @param int $id
     * @param string $status
     * @param string $resolution
     * @return array<string, mixed>
     */
    #[Route('/{id}/status', methods: 'POST', requirements: ['id' => '\d+'])]
    #[Request(['id' => 'int', 'status' => 'string', 'resolution' => 'string'])]
    public function statusAction($id, $status = '', $resolution = '')
    {
        $this->service->updateStatus(
            $this->ticket((int) $id),
            (string) $status,
            (string) $resolution,
            (int) $this->currentUser->getId()
        );

        return ['message' => __('sitekit-shop.lib.after_sale_updated')];
    }

    /**
     * @param int $id
     * @param string $amount
     * @param string $reason
     * @param string $note
     * @return array<string, mixed>
     */
    #[Route('/{id}/refund', methods: 'POST', requirements: ['id' => '\d+'])]
    #[Request(['id' => 'int', 'amount' => 'string', 'reason' => 'string', 'note' => 'string'])]
    public function refundAction($id, $amount = '', $reason = '', $note = '')
    {
        $ticket = $this->ticket((int) $id);
        $order = $this->orders->find((int) $ticket->order_id);

        if (!$order instanceof Order) {
            $this->abort->abort(404, __('sitekit-shop.lib.order_not_found'));
        }

        $data = ['reason' => (string) $reason, 'note' => (string) $note];
        $amount = trim((string) $amount);

        if ($amount !== '') {
            $data['amount'] = (int) round((float) $amount * 100);
        }

        $this->service->refund($ticket, $order, (int) $this->currentUser->getId(), $data);

        return ['message' => __('sitekit-shop.lib.after_sale_refunded')];
    }

    private function ticket(int $id): AfterSale
    {
        $ticket = $this->tickets->find($id);

        if (!$ticket instanceof AfterSale) {
            $this->abort->abort(404, __('sitekit-shop.lib.after_sale_not_found'));
        }

        return $ticket;
    }
}
