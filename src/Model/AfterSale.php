<?php

declare(strict_types=1);

namespace Sitekit\Shop\Model;

use Sitekit\Contracts\Persistence\Attribute\DefaultOrder;
use Sitekit\Contracts\Persistence\Attribute\MappedBelongsTo;
use Sitekit\Contracts\Persistence\Attribute\MappedColumn;
use Sitekit\Contracts\Persistence\Attribute\MappedEntity;
use Sitekit\Contracts\Persistence\Attribute\MappedHasMany;
use Sitekit\Contracts\Persistence\Attribute\MappedId;
use Sitekit\SDK\Persistence\DataModelTrait;
use Sitekit\SDK\Persistence\ModelTrait;

/**
 * 售后工单。
 */
#[MappedEntity(tableClass: 'shop_after_sale', eventPrefix: 'shop_after_sale')]
class AfterSale implements \JsonSerializable
{
    use DataModelTrait, ModelTrait;

    /** 仅退款 */
    public const string TYPE_REFUND = 'refund';

    /** 退货退款 */
    public const string TYPE_RETURN = 'return';

    /** 换货 */
    public const string TYPE_EXCHANGE = 'exchange';

    /** 其他 */
    public const string TYPE_OTHER = 'other';

    /** 待处理 */
    public const string STATUS_PENDING = 'pending';

    /** 处理中 */
    public const string STATUS_PROCESSING = 'processing';

    /** 已解决 */
    public const string STATUS_RESOLVED = 'resolved';

    /** 已关闭 */
    public const string STATUS_CLOSED = 'closed';

    /** @var int|null */
    #[MappedColumn(type: 'integer')]
    #[MappedId]
    public $id;

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $ticket_no = '';

    /** @var int */
    #[MappedColumn(type: 'integer')]
    public $order_id = 0;

    /** @var int 0 表示整单 */
    #[MappedColumn(type: 'integer')]
    public $order_item_id = 0;

    /** @var int */
    #[MappedColumn(type: 'integer')]
    public $user_id = 0;

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $type = self::TYPE_OTHER;

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $reason = '';

    /** @var string */
    #[MappedColumn(type: 'text')]
    public $description = '';

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $status = self::STATUS_PENDING;

    /** @var string 处理结果 */
    #[MappedColumn(type: 'text')]
    public $resolution = '';

    /** @var int 关联退款单 */
    #[MappedColumn(type: 'integer')]
    public $refund_id = 0;

    /** @var int */
    #[MappedColumn(type: 'integer')]
    public $handled_by = 0;

    /** @var \DateTime|null */
    #[MappedColumn(type: 'datetime')]
    public $handled_at;

    /** @var \DateTime */
    #[MappedColumn(type: 'datetime')]
    public $created;

    /** @var \DateTime */
    #[MappedColumn(type: 'datetime')]
    public $modified;

    /** @var Order|null */
    #[MappedBelongsTo(targetEntity: 'Order', keyFrom: 'order_id')]
    public $order;

    /** @var \Sitekit\User\Model\UserAccount|null */
    #[MappedBelongsTo(targetEntity: 'Sitekit\User\Model\UserAccount', keyFrom: 'user_id')]
    public $user;

    /** @var array<int, AfterSaleMessage>|null */
    #[MappedHasMany(targetEntity: 'AfterSaleMessage', keyFrom: 'id', keyTo: 'after_sale_id')]
    #[DefaultOrder(['id' => 'ASC'])]
    public $messages;

    /**
     * @return array<string, string>
     */
    public static function types(): array
    {
        return [
            self::TYPE_REFUND => 'sitekit-shop.lib.after_sale_type.refund',
            self::TYPE_RETURN => 'sitekit-shop.lib.after_sale_type.return',
            self::TYPE_EXCHANGE => 'sitekit-shop.lib.after_sale_type.exchange',
            self::TYPE_OTHER => 'sitekit-shop.lib.after_sale_type.other',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function statuses(): array
    {
        return [
            self::STATUS_PENDING => 'sitekit-shop.lib.after_sale_status.pending',
            self::STATUS_PROCESSING => 'sitekit-shop.lib.after_sale_status.processing',
            self::STATUS_RESOLVED => 'sitekit-shop.lib.after_sale_status.resolved',
            self::STATUS_CLOSED => 'sitekit-shop.lib.after_sale_status.closed',
        ];
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_PROCESSING], true);
    }

    public function isWholeOrder(): bool
    {
        return (int) $this->order_item_id === 0;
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
