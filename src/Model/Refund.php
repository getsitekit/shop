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
 * 退款记录。
 */
#[MappedEntity(tableClass: 'shop_refund', eventPrefix: 'shop_refund')]
class Refund implements \JsonSerializable
{
    use DataModelTrait, ModelTrait;

    /** 待处理 */
    public const string STATUS_PENDING = 'pending';

    /** 已批准 */
    public const string STATUS_APPROVED = 'approved';

    /** 已完成 */
    public const string STATUS_COMPLETED = 'completed';

    /** 已拒绝 */
    public const string STATUS_REJECTED = 'rejected';

    /** @var int|null */
    #[MappedColumn(type: 'integer')]
    #[MappedId]
    public $id;

    /** @var int */
    #[MappedColumn(type: 'integer')]
    public $order_id = 0;

    /** @var int */
    #[MappedColumn(type: 'integer')]
    public $payment_id = 0;

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $refund_no = '';

    /** @var int 金额，单位：分 */
    #[MappedColumn(type: 'integer')]
    public $amount = 0;

    /** @var string */
    #[MappedColumn(type: 'text')]
    public $reason = '';

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $status = self::STATUS_PENDING;

    /** @var int 退款凭证媒体 ID */
    #[MappedColumn(type: 'integer')]
    public $voucher_id = 0;

    /** @var int 操作人 */
    #[MappedColumn(type: 'integer')]
    public $operator_id = 0;

    /** @var \DateTime|null */
    #[MappedColumn(type: 'datetime')]
    public $completed_at;

    /** @var string */
    #[MappedColumn(type: 'text')]
    public $note = '';

    /** @var \DateTime */
    #[MappedColumn(type: 'datetime')]
    public $created;

    /** @var \DateTime */
    #[MappedColumn(type: 'datetime')]
    public $modified;

    /** @var Order|null */
    #[MappedBelongsTo(targetEntity: 'Order', keyFrom: 'order_id')]
    public $order;

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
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
