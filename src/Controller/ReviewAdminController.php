<?php

declare(strict_types=1);

namespace Sitekit\Shop\Controller;

use Sitekit\Contracts\Http\Attribute\Request;
use Sitekit\Contracts\Http\Attribute\Route;
use Sitekit\Contracts\User\AccessRule;
use Sitekit\Shop\Model\Review;

/**
 * 后台商品评价列表页（Vue 挂载）。
 */
#[Route('/shop/review', name: 'shop/review-admin')]
#[AccessRule(admin: true)]
final class ReviewAdminController
{
    /**
     * @param array<string, mixed>|null $filter
     * @param int|null $page
     * @return array<string, mixed>
     */
    #[Route('')]
    #[Route('/page/{page}', name: 'page', requirements: ['page' => '\d+'])]
    #[AccessRule('shop.reviews.manage')]
    #[Request(['filter' => 'array', 'page' => 'int'])]
    public function indexAction($filter = null, $page = null): array
    {
        return [
            '$view' => [
                'title' => __('sitekit-shop.lib.reviews'),
                'name' => 'shop/admin/review-index.php',
            ],
            '$data' => [
                'statuses' => Review::statuses(),
                'config' => [
                    'filter' => (object) (is_array($filter) ? $filter : []),
                    'page' => (int) $page,
                ],
            ],
        ];
    }
}
