<?php

declare(strict_types=1);

namespace Sitekit\Shop\Service;

use Sitekit\Contracts\Extension\ModuleConfigContract;
use Sitekit\Contracts\Http\AbortContract;
use Sitekit\Shop\Model\Order;
use Sitekit\Shop\Model\OrderItem;
use Sitekit\Shop\Model\Product;
use Sitekit\Shop\Model\Review;
use Sitekit\Shop\Notification\ShopNotifier;
use Sitekit\Shop\Repository\OrderItemRepository;
use Sitekit\Shop\Repository\OrderRepository;
use Sitekit\Shop\Repository\ReviewRepository;

/**
 * 商品评价：提交、审核、回复与公开展示。
 */
class ReviewService
{
    public function __construct(
        private readonly ReviewRepository $reviews,
        private readonly OrderItemRepository $orderItems,
        private readonly ModuleConfigContract $config,
        private readonly AbortContract $abort,
        private readonly OrderRepository $orders,
        private readonly ShopNotifier $notifier
    ) {
    }

    /**
     * 提交评价：仅已完成订单的订单项可评价，且每项只能评价一次。
     */
    public function submit(Order $order, int $orderItemId, int $userId, int $rating, string $content): Review
    {
        if ((string) $order->status !== Order::STATUS_COMPLETED) {
            $this->abort->abort(400, __('sitekit-shop.lib.review_order_not_completed'));
        }

        /** @var OrderItem|null $item */
        $item = $this->orderItems->find($orderItemId);

        if (!$item instanceof OrderItem || (int) $item->order_id !== (int) $order->id) {
            $this->abort->abort(404, __('sitekit-shop.lib.review_item_not_found'));
        }

        if ($this->reviews->findByOrderItem($orderItemId) !== null) {
            $this->abort->abort(400, __('sitekit-shop.lib.review_already_submitted'));
        }

        $rating = max(1, min(5, $rating));

        /** @var Review $review */
        $review = $this->reviews->create([
            'product_id' => (int) $item->product_id,
            'sku_id' => (int) $item->sku_id,
            'order_id' => (int) $order->id,
            'order_item_id' => (int) $item->id,
            'user_id' => $userId,
            'rating' => $rating,
            'content' => trim($content),
            'status' => $this->defaultStatus(),
            'reply' => '',
        ]);
        $this->reviews->save($review);

        $this->notifier->reviewCreated($review, $order);

        return $review;
    }

    public function moderate(Review $review, string $action): Review
    {
        $review->status = match ($action) {
            'approve' => Review::STATUS_APPROVED,
            'reject' => Review::STATUS_REJECTED,
            default => $this->abortInvalidAction(),
        };

        $this->reviews->save($review);

        $order = $this->orderFor($review);

        if ($order instanceof Order) {
            $this->notifier->reviewModerated($review, $order);
        }

        return $review;
    }

    public function reply(Review $review, string $reply): Review
    {
        $reply = trim($reply);

        if ($reply === '') {
            $this->abort->abort(400, __('sitekit-shop.lib.review_reply_required'));
        }

        $review->reply = $reply;
        $review->replied_at = new \DateTime();
        $this->reviews->save($review);

        $order = $this->orderFor($review);

        if ($order instanceof Order) {
            $this->notifier->reviewReplied($review, $order);
        }

        return $review;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function productReviews(int $productId, int $limit = 20): array
    {
        return array_map(
            fn (Review $review): array => $this->present($review),
            $this->reviews->approvedByProduct($productId, $limit)
        );
    }

    /**
     * @return array{average: float, count: int}
     */
    public function summary(int $productId): array
    {
        return [
            'average' => $this->reviews->averageRating($productId),
            'count' => $this->reviews->countApprovedByProduct($productId),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function orderReviews(int $orderId): array
    {
        return array_map(
            fn (Review $review): array => $this->present($review),
            $this->reviews->findByOrder($orderId)
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function present(Review $review): array
    {
        return [
            'id' => (int) $review->id,
            'product_id' => (int) $review->product_id,
            'product_title' => $review->product instanceof Product ? (string) $review->product->title : '',
            'order_id' => (int) $review->order_id,
            'order_no' => $review->order instanceof Order ? (string) $review->order->order_no : '',
            'order_item_id' => (int) $review->order_item_id,
            'user_id' => (int) $review->user_id,
            'author' => $review->authorName(),
            'rating' => (int) $review->rating,
            'content' => (string) $review->content,
            'status' => (int) $review->status,
            'status_label' => __('sitekit-shop.lib.review_status.'.$this->statusName((int) $review->status)),
            'reply' => (string) $review->reply,
            'replied_at' => $review->replied_at?->format('c'),
            'created' => $review->created?->format('c'),
        ];
    }

    protected function defaultStatus(): int
    {
        return (bool) $this->config->for('shop')->get('review.pending', true)
            ? Review::STATUS_PENDING
            : Review::STATUS_APPROVED;
    }

    private function orderFor(Review $review): ?Order
    {
        $order = $review->order instanceof Order ? $review->order : $this->orders->find((int) $review->order_id);

        return $order instanceof Order ? $order : null;
    }

    protected function statusName(int $status): string
    {
        return match ($status) {
            Review::STATUS_APPROVED => 'approved',
            Review::STATUS_REJECTED => 'rejected',
            default => 'pending',
        };
    }

    protected function abortInvalidAction(): int
    {
        $this->abort->abort(400, __('sitekit-shop.lib.review_invalid_action'));

        return Review::STATUS_PENDING;
    }
}
