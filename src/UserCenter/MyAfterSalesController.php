<?php

declare(strict_types=1);

namespace Sitekit\Shop\UserCenter;

use Sitekit\Contracts\Http\AbortContract;
use Sitekit\Contracts\Http\Attribute\Request;
use Sitekit\Contracts\Http\Attribute\Route;
use Sitekit\Contracts\Http\RedirectorContract;
use Sitekit\Contracts\Http\UrlGeneratorContract;
use Sitekit\Contracts\Intl\DateFormatterContract;
use Sitekit\Contracts\User\CurrentUserContract;
use Sitekit\Contracts\UserCenter\UserCenterRegistryContract;
use Sitekit\Contracts\UserCenter\UserHeaderContract;
use Sitekit\Contracts\Http\CsrfTokenContract;
use Sitekit\Shop\Model\AfterSale;
use Sitekit\Shop\Model\AfterSaleMessage;
use Sitekit\Shop\Repository\AfterSaleRepository;
use Sitekit\Shop\Service\AfterSaleService;
use Symfony\Component\HttpFoundation\Request as HttpRequest;
use Symfony\Component\HttpFoundation\Response;

/**
 * 用户中心：我的售后工单列表、详情与消息回复。
 *
 * 所有查询都按当前登录用户过滤，不接受客户端传入 user_id。
 */
#[Route('/user/after-sales', name: 'shop/user/after-sales')]
final class MyAfterSalesController
{
    public function __construct(
        private readonly CurrentUserContract $currentUser,
        private readonly RedirectorContract $redirector,
        private readonly UrlGeneratorContract $url,
        private readonly AfterSaleRepository $tickets,
        private readonly AfterSaleService $afterSales,
        private readonly UserCenterRegistryContract $sections,
        private readonly UserHeaderContract $header,
        private readonly DateFormatterContract $dateFormatter,
        private readonly CsrfTokenContract $csrf,
        private readonly AbortContract $abort,
        private readonly HttpRequest $request
    ) {
    }

    /**
     * @param int $page
     * @return array<string, mixed>|Response
     */
    #[Route('', methods: 'GET')]
    #[Request(['page' => 'int'])]
    public function indexAction($page = 0)
    {
        if (!$this->currentUser->isAuthenticated()) {
            return $this->login();
        }

        $userId = (int) $this->currentUser->getId();
        $limit = 20;
        $page = max(1, (int) $page);
        $total = $this->tickets->countByUser($userId);
        $rows = $this->tickets->findByUser($userId, $limit, ($page - 1) * $limit);
        $dateFormatter = $this->dateFormatter;
        $url = $this->url;

        $tickets = array_map(static fn (AfterSale $ticket): array => [
            'id' => (int) $ticket->id,
            'ticket_no' => (string) $ticket->ticket_no,
            'order_no' => $ticket->order?->order_no ?? '',
            'type' => (string) __('sitekit-shop.lib.after_sale_type.'.$ticket->type),
            'status' => (string) __('sitekit-shop.lib.after_sale_status.'.$ticket->status),
            'date' => $ticket->created === null ? '' : $dateFormatter->formatDate($ticket->created, 'mediumDate'),
            'url' => $url->route('shop/user/after-sales/detail', ['id' => (int) $ticket->id]),
        ], $rows);

        return [
            '$view' => [
                'title' => __('sitekit-shop.user_center.after_sales'),
                'name' => 'shop/user-center/after-sales.php',
            ],
            'tickets' => $tickets,
            'total' => $total,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / $limit)),
            'created' => $this->request->query->get('created') === '1',
            'userHeader' => $this->header->for($this->currentUser),
            'sections' => $this->sections->allowed($this->currentUser),
            'currentPath' => '/user/after-sales',
        ];
    }

    /**
     * @param int $id
     * @return array<string, mixed>|Response
     */
    #[Route('/{id}', name: 'detail', requirements: ['id' => '\d+'], methods: 'GET')]
    #[Request(['id' => 'int'])]
    public function detailAction($id = 0)
    {
        if (!$this->currentUser->isAuthenticated()) {
            return $this->login();
        }

        $ticket = $this->own((int) $id);

        return [
            '$view' => [
                'title' => __('sitekit-shop.user_center.after_sale').' '.$ticket->ticket_no,
                'name' => 'shop/user-center/after-sale.php',
            ],
            'ticket' => $this->afterSales->present($ticket),
            'messages' => $this->afterSales->messages($ticket),
            'canReply' => $ticket->status !== AfterSale::STATUS_CLOSED,
            'csrf' => $this->csrf->generate(),
            'messageSent' => $this->request->query->get('message') === '1',
            'userHeader' => $this->header->for($this->currentUser),
            'sections' => $this->sections->allowed($this->currentUser),
            'currentPath' => '/user/after-sales',
        ];
    }

    /**
     * 客户在工单中追加消息。
     *
     * @param int $id
     * @param string $content
     * @return Response
     */
    #[Route('/{id}/message', name: 'message', requirements: ['id' => '\d+'], methods: 'POST')]
    #[Request(['id' => 'int', 'content' => 'string'])]
    public function messageAction($id = 0, $content = '')
    {
        if (!$this->currentUser->isAuthenticated()) {
            return $this->login();
        }

        $ticket = $this->own((int) $id);
        $detailUrl = $this->url->route('shop/user/after-sales/detail', ['id' => (int) $ticket->id]);

        try {
            $this->afterSales->addMessage(
                $ticket,
                AfterSaleMessage::AUTHOR_CUSTOMER,
                (int) $this->currentUser->getId(),
                (string) $content
            );
        } catch (\Throwable $error) {
            return $this->redirector->redirect($detailUrl);
        }

        return $this->redirector->redirect($detailUrl, ['message' => '1']);
    }

    private function own(int $id): AfterSale
    {
        $ticket = $this->tickets->findDetailed($id);

        if (!$ticket instanceof AfterSale || (int) $ticket->user_id !== (int) $this->currentUser->getId()) {
            $this->abort->abort(404, __('sitekit-shop.lib.after_sale_not_found'));
        }

        return $ticket;
    }

    private function login(): Response
    {
        return $this->redirector->redirect($this->url->route('user/login'), ['redirect' => $this->url->current()]);
    }
}
