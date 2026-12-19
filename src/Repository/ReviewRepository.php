<?php

declare(strict_types=1);

namespace Sitekit\Shop\Repository;

use Sitekit\SDK\Persistence\EntityQuery;
use Sitekit\Shop\Model\Review;

/**
 * 商品评价仓储。
 *
 * @extends ShopRepository<Review>
 */
final class ReviewRepository extends ShopRepository
{
    #[\Override]
    protected function entityClass(): string
    {
        return Review::class;
    }

    public function findByOrderItem(int $orderItemId): ?Review
    {
        /** @var Review|null $review */
        $review = $this->query()->where(['order_item_id' => $orderItemId])->first();

        return $review;
    }

    /**
     * @return array<int, Review>
     */
    public function findByOrder(int $orderId): array
    {
        /** @var array<int, Review> $reviews */
        $reviews = array_values($this->query()
            ->where(['order_id' => $orderId])
            ->orderBy('id', 'ASC')
            ->get());

        return $reviews;
    }

    /**
     * @return array<int, Review>
     */
    public function findByUser(int $userId, int $limit = 20, int $offset = 0): array
    {
        /** @var array<int, Review> $reviews */
        $reviews = array_values($this->query()
            ->where(['user_id' => $userId])
            ->orderBy('id', 'DESC')
            ->limit($limit)
            ->offset($offset)
            ->get());

        return $reviews;
    }

    /**
     * 商品页公开评价：仅已通过，附带用户昵称。
     *
     * @return array<int, Review>
     */
    public function approvedByProduct(int $productId, int $limit = 20, int $offset = 0): array
    {
        /** @var array<int, Review> $reviews */
        $reviews = array_values($this->query()
            ->where(['product_id' => $productId, 'status' => Review::STATUS_APPROVED])
            ->related('user')
            ->orderBy('id', 'DESC')
            ->limit($limit)
            ->offset($offset)
            ->get());

        return $reviews;
    }

    public function countApprovedByProduct(int $productId): int
    {
        return $this->query()
            ->where(['product_id' => $productId, 'status' => Review::STATUS_APPROVED])
            ->count();
    }

    /**
     * 商品平均分（仅已通过评价）。
     */
    public function averageRating(int $productId): float
    {
        $sql = 'SELECT AVG(rating) FROM '.$this->connection()->table('shop_review')
            .' WHERE product_id = ? AND status = ?';
        $average = $this->connection()->fetchOne($sql, [$productId, Review::STATUS_APPROVED]);

        return $average === null || $average === false ? 0.0 : round((float) $average, 1);
    }

    /**
     * 后台筛选：状态、评分、商品、订单与关键词。
     *
     * @param array<string, mixed> $filter
     */
    public function filteredQuery(array $filter): EntityQuery
    {
        $query = $this->query();

        $status = trim((string) ($filter['status'] ?? ''));

        if ($status !== '') {
            $query->where(['status = ?'], [(int) $status]);
        }

        $rating = (int) ($filter['rating'] ?? 0);

        if ($rating > 0) {
            $query->where(['rating = ?'], [$rating]);
        }

        $productId = (int) ($filter['product_id'] ?? 0);

        if ($productId > 0) {
            $query->where(['product_id = ?'], [$productId]);
        }

        $orderId = (int) ($filter['order_id'] ?? 0);

        if ($orderId > 0) {
            $query->where(['order_id = ?'], [$orderId]);
        }

        $search = trim((string) ($filter['search'] ?? ''));

        if ($search !== '') {
            $query->where(['content LIKE ?'], ['%'.$search.'%']);
        }

        return $query;
    }

    /**
     * @param array<string, mixed> $filter
     * @return array<int, Review>
     */
    public function filtered(array $filter, int $limit = 20, int $offset = 0): array
    {
        /** @var array<int, Review> $reviews */
        $reviews = array_values($this->filteredQuery($filter)
            ->related('product', 'order', 'user')
            ->orderBy('id', 'DESC')
            ->limit($limit)
            ->offset($offset)
            ->get());

        return $reviews;
    }

    /**
     * @param array<string, mixed> $filter
     */
    public function countFiltered(array $filter): int
    {
        return $this->filteredQuery($filter)->count();
    }
}
