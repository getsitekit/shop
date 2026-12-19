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
 * 支付记录。
 *
 * 首期只使用人工确认的线下支付；在线支付通过 provider 字段扩展。
 */
#[MappedEntity(tableClass: 'shop_payment', eventPrefix: 'shop_payment')]
class Payment implements \JsonSerializable
{
    use DataModelTrait, ModelTrait;

    /** 人工确认 */
    public const string PROVIDER_MANUAL = 'manual';

    /** 微信支付（预留） */
    public const string PROVIDER_WECHAT = 'wechat';

    /** 支付宝 */
    public const string PROVIDER_ALIPAY = 'alipay';

    /** 测试在线支付（仅开发/联调） */
    public const string PROVIDER_TEST = 'test';

    /** 银行转账 */
    public const string METHOD_BANK_TRANSFER = 'bank_transfer';

    /** 微信转账 */
    public const string METHOD_WECHAT_TRANSFER = 'wechat_transfer';

    /** 货到付款 */
    public const string METHOD_COD = 'cod';

    /** 在线支付（预留） */
    public const string METHOD_ONLINE = 'online';

    /** 待确认 */
    public const string STATUS_PENDING = 'pending';

    /** 已确认 */
    public const string STATUS_CONFIRMED = 'confirmed';

    /** 失败 */
    public const string STATUS_FAILED = 'failed';

    /** 已退款 */
    public const string STATUS_REFUNDED = 'refunded';

    /** @var int|null */
    #[MappedColumn(type: 'integer')]
    #[MappedId]
    public $id;

    /** @var int */
    #[MappedColumn(type: 'integer')]
    public $order_id = 0;

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $provider = self::PROVIDER_MANUAL;

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $method = self::METHOD_BANK_TRANSFER;

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $status = self::STATUS_PENDING;

    /** @var int 金额，单位：分 */
    #[MappedColumn(type: 'integer')]
    public $amount = 0;

    /** @var string 渠道流水号 */
    #[MappedColumn(type: 'string')]
    public $transaction_no = '';

    /** @var int 支付凭证媒体 ID */
    #[MappedColumn(type: 'integer')]
    public $voucher_id = 0;

    /** @var \DateTime|null */
    #[MappedColumn(type: 'datetime')]
    public $paid_at;

    /** @var int 确认人 */
    #[MappedColumn(type: 'integer')]
    public $confirmed_by = 0;

    /** @var \DateTime|null */
    #[MappedColumn(type: 'datetime')]
    public $confirmed_at;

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

    /**
     * @return array<string, string>
     */
    public static function methods(): array
    {
        return [
            self::METHOD_BANK_TRANSFER => 'sitekit-shop.lib.payment_method.bank_transfer',
            self::METHOD_WECHAT_TRANSFER => 'sitekit-shop.lib.payment_method.wechat_transfer',
            self::METHOD_COD => 'sitekit-shop.lib.payment_method.cod',
            self::METHOD_ONLINE => 'sitekit-shop.lib.payment_method.online',
        ];
    }

    public function isConfirmed(): bool
    {
        return $this->status === self::STATUS_CONFIRMED;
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
