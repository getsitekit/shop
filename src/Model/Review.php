<?php

declare(strict_types=1);

namespace Sitekit\Shop\Model;

use Sitekit\Contracts\Persistence\Attribute\MappedBelongsTo;
use Sitekit\Contracts\Persistence\Attribute\MappedColumn;
use Sitekit\Contracts\Persistence\Attribute\MappedEntity;
use Sitekit\Contracts\Persistence\Attribute\MappedId;
use Sitekit\SDK\Persistence\DataModelTrait;
use Sitekit\SDK\Persistence\ModelTrait;

/**
 * 商品评价。
 *
 * 每个订单项仅可评价一次，需后台审核后才公开。
 */
#[MappedEntity(tableClass: 'shop_review', eventPrefix: 'shop_review')]
class Review implements \JsonSerializable
{
    use DataModelTrait, ModelTrait;

    /** 待审核 */
    public const int STATUS_PENDING = 0;

    /** 已通过 */
    public const int STATUS_APPROVED = 1;

    /** 已驳回 */
    public const int STATUS_REJECTED = 2;

    /** @var int|null */
    #[MappedColumn(type: 'integer')]
    #[MappedId]
    public $id;

    /** @var int */
    #[MappedColumn(type: 'integer')]
    public $product_id = 0;

    /** @var int */
    #[MappedColumn(type: 'integer')]
    public $sku_id = 0;

    /** @var int */
    #[MappedColumn(type: 'integer')]
    public $order_id = 0;

    /** @var int */
    #[MappedColumn(type: 'integer')]
    public $order_item_id = 0;

    /** @var int */
    #[MappedColumn(type: 'integer')]
    public $user_id = 0;

    /** @var int 1-5 星 */
    #[MappedColumn(type: 'integer')]
    public $rating = 5;

    /** @var string */
    #[MappedColumn(type: 'text')]
    public $content = '';

    /** @var int */
    #[MappedColumn(type: 'integer')]
    public $status = self::STATUS_PENDING;

    /** @var string 商家回复 */
    #[MappedColumn(type: 'text')]
    public $reply = '';

    /** @var \DateTime|null */
    #[MappedColumn(type: 'datetime')]
    public $replied_at;

    /** @var \DateTime */
    #[MappedColumn(type: 'datetime')]
    public $created;

    /** @var \DateTime */
    #[MappedColumn(type: 'datetime')]
    public $modified;

    /** @var Product|null */
    #[MappedBelongsTo(targetEntity: 'Product', keyFrom: 'product_id')]
    public $product;

    /** @var Order|null */
    #[MappedBelongsTo(targetEntity: 'Order', keyFrom: 'order_id')]
    public $order;

    /** @var \Sitekit\User\Model\UserAccount|null */
    #[MappedBelongsTo(targetEntity: 'Sitekit\User\Model\UserAccount', keyFrom: 'user_id')]
    public $user;

    /**
     * @return array<int, string>
     */
    public static function statuses(): array
    {
        return [
            self::STATUS_PENDING => 'sitekit-shop.lib.review_status.pending',
            self::STATUS_APPROVED => 'sitekit-shop.lib.review_status.approved',
            self::STATUS_REJECTED => 'sitekit-shop.lib.review_status.rejected',
        ];
    }

    public function isApproved(): bool
    {
        return (int) $this->status === self::STATUS_APPROVED;
    }

    public function authorName(): string
    {
        if (is_object($this->user)) {
            return (string) ($this->user->name ?: $this->user->username);
        }

        return '';
    }

    /**
     * {@inheritdoc}
     */
    #[\Override]
    public function jsonSerialize(): mixed
    {
        return $this->toArray();
    }
}
