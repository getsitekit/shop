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
 * 发票申请。
 *
 * 下单时填写抬头信息，付款后由后台人工登记开票或驳回。
 */
#[MappedEntity(tableClass: 'shop_invoice', eventPrefix: 'shop_invoice')]
class Invoice implements \JsonSerializable
{
    use DataModelTrait, ModelTrait;

    /** 个人 */
    public const string TYPE_PERSONAL = 'personal';

    /** 企业 */
    public const string TYPE_COMPANY = 'company';

    /** 待开票 */
    public const string STATUS_PENDING = 'pending';

    /** 已开票 */
    public const string STATUS_ISSUED = 'issued';

    /** 已驳回 */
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
    public $user_id = 0;

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $type = self::TYPE_PERSONAL;

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $title = '';

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $tax_no = '';

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $email = '';

    /** @var int 开票金额，单位：分 */
    #[MappedColumn(type: 'integer')]
    public $amount = 0;

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $status = self::STATUS_PENDING;

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $invoice_no = '';

    /** @var string */
    #[MappedColumn(type: 'text')]
    public $note = '';

    /** @var \DateTime|null */
    #[MappedColumn(type: 'datetime')]
    public $issued_at;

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

    /**
     * @return array<string, string>
     */
    public static function types(): array
    {
        return [
            self::TYPE_PERSONAL => 'sitekit-shop.lib.invoice_type.personal',
            self::TYPE_COMPANY => 'sitekit-shop.lib.invoice_type.company',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function statuses(): array
    {
        return [
            self::STATUS_PENDING => 'sitekit-shop.lib.invoice_status.pending',
            self::STATUS_ISSUED => 'sitekit-shop.lib.invoice_status.issued',
            self::STATUS_REJECTED => 'sitekit-shop.lib.invoice_status.rejected',
        ];
    }

    public function isIssued(): bool
    {
        return $this->status === self::STATUS_ISSUED;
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
