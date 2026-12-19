<?php

declare(strict_types=1);

namespace Sitekit\Shop\Controller;

use Sitekit\Contracts\Http\AbortContract;
use Sitekit\Contracts\Http\Attribute\Request;
use Sitekit\Contracts\Http\Attribute\Route;
use Sitekit\Contracts\User\AccessRule;
use Sitekit\Shop\Model\Review;
use Sitekit\Shop\Repository\ReviewRepository;
use Sitekit\Shop\Service\ReviewService;

/**
 * 后台评价接口：列表、审核与回复。
 */
#[Route('/api/shop/admin/review', name: 'shop/api/admin/review')]
#[AccessRule('shop.reviews.manage')]
final class ReviewAdminApiController
{
    public function __construct(
        private readonly ReviewRepository $reviews,
        private readonly ReviewService $service,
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
        $filter = array_merge(['search' => '', 'status' => '', 'rating' => 0], $filter);
        $limit = 20;
        $count = $this->reviews->countFiltered($filter);
        $pages = (int) ceil($count / $limit);
        $page = max(0, min(max(0, $pages - 1), (int) $page));

        return [
            'reviews' => array_map(
                fn (Review $review): array => $this->service->present($review),
                $this->reviews->filtered($filter, $limit, $page * $limit)
            ),
            'pages' => $pages,
            'count' => $count,
        ];
    }

    /**
     * @param int $id
     * @param string $action
     * @return array<string, mixed>
     */
    #[Route('/{id}/moderate', methods: 'POST', requirements: ['id' => '\d+'])]
    #[Request(['id' => 'int', 'action' => 'string'])]
    public function moderateAction($id, $action = '')
    {
        $this->service->moderate($this->review((int) $id), (string) $action);

        return ['message' => __('sitekit-shop.lib.review_updated')];
    }

    /**
     * @param int $id
     * @param string $reply
     * @return array<string, mixed>
     */
    #[Route('/{id}/reply', methods: 'POST', requirements: ['id' => '\d+'])]
    #[Request(['id' => 'int', 'reply' => 'string'])]
    public function replyAction($id, $reply = '')
    {
        $this->service->reply($this->review((int) $id), (string) $reply);

        return ['message' => __('sitekit-shop.lib.review_updated')];
    }

    private function review(int $id): Review
    {
        $review = $this->reviews->find($id);

        if (!$review instanceof Review) {
            $this->abort->abort(404, __('sitekit-shop.lib.review_item_not_found'));
        }

        return $review;
    }
}
