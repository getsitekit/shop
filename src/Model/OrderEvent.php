<?php

declare(strict_types=1);

namespace Sitekit\Shop\Model;

use Sitekit\Contracts\Persistence\Attribute\MappedColumn;
use Sitekit\Contracts\Persistence\Attribute\MappedEntity;
use Sitekit\Contracts\Persistence\Attribute\MappedId;
use Sitekit\SDK\Persistence\DataModelTrait;
use Sitekit\SDK\Persistence\ModelTrait;

/**
 * 订单事件：记录状态流转与关键操作，作为订单时间线。
 */
#[MappedEntity(tableClass: 'shop_order_event', eventPrefix: 'shop_order_event')]
class OrderEvent implements \JsonSerializable
{
    use DataModelTrait, ModelTrait;

    /** 创建订单 */
    public const string TYPE_CREATED = 'created';

    /** 确认收款 */
    public const string TYPE_PAID = 'paid';

    /** 发货 */
    public const string TYPE_SHIPPED = 'shipped';

    /** 完成 */
    public const string TYPE_COMPLETED = 'completed';

    /** 取消 */
    public const string TYPE_CANCELLED = 'cancelled';

    /** 退款 */
    public const string TYPE_REFUNDED = 'refunded';

    /** 状态变更 */
    public const string TYPE_STATUS_CHANGED = 'status_changed';

    /** 备注 */
    public const string TYPE_NOTE = 'note';

    /** @var int|null */
    #[MappedColumn(type: 'integer')]
    #[MappedId]
    public $id;

    /** @var int */
    #[MappedColumn(type: 'integer')]
    public $order_id = 0;

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $type = '';

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $from_status = '';

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $to_status = '';

    /** @var int 操作人；0 表示系统或游客 */
    #[MappedColumn(type: 'integer')]
    public $actor_id = 0;

    /** @var string */
    #[MappedColumn(type: 'text')]
    public $message = '';

    /** @var \DateTime */
    #[MappedColumn(type: 'datetime')]
    public $created;

    /**
     * {@inheritdoc}
     */
    #[\Override]
    public function jsonSerialize(): mixed
    {
        return $this->toArray();
    }
}
