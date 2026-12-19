<?php

declare(strict_types=1);

namespace Sitekit\Shop\Model;

use Sitekit\Contracts\Persistence\Attribute\DefaultOrder;
use Sitekit\Contracts\Persistence\Attribute\MappedColumn;
use Sitekit\Contracts\Persistence\Attribute\MappedEntity;
use Sitekit\Contracts\Persistence\Attribute\MappedHasMany;
use Sitekit\Contracts\Persistence\Attribute\MappedId;
use Sitekit\SDK\Persistence\DataModelTrait;
use Sitekit\SDK\Persistence\ModelTrait;

/**
 * 订单。
 *
 * 金额字段统一使用整数分，重量字段统一使用整数克。
 */
#[MappedEntity(tableClass: 'shop_order', eventPrefix: 'shop_order')]
class Order implements \JsonSerializable
{
    use DataModelTrait, ModelTrait;

    /** 待支付 */
    public const string STATUS_PENDING_PAYMENT = 'pending_payment';

    /** 已支付 */
    public const string STATUS_PAID = 'paid';

    /** 处理中（备货 / 待发货） */
    public const string STATUS_PROCESSING = 'processing';

    /** 已发货 */
    public const string STATUS_SHIPPED = 'shipped';

    /** 已完成 */
    public const string STATUS_COMPLETED = 'completed';

    /** 已取消 */
    public const string STATUS_CANCELLED = 'cancelled';

    /** 退款处理中 */
    public const string STATUS_REFUND_PENDING = 'refund_pending';

    /** 已全额退款 */
    public const string STATUS_REFUNDED = 'refunded';

    /** 部分退款 */
    public const string STATUS_PARTIALLY_REFUNDED = 'partially_refunded';

    /** @var int|null */
    #[MappedColumn(type: 'integer')]
    #[MappedId]
    public $id;

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $order_no = '';

    /** @var int 游客为 0 */
    #[MappedColumn(type: 'integer')]
    public $user_id = 0;

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $status = self::STATUS_PENDING_PAYMENT;

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $payment_method = Payment::METHOD_BANK_TRANSFER;

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $payment_provider = 'manual';

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $currency = 'CNY';

    /** @var int 商品小计，单位：分 */
    #[MappedColumn(type: 'integer')]
    public $subtotal = 0;

    /** @var int 运费，单位：分 */
    #[MappedColumn(type: 'integer')]
    public $shipping_fee = 0;

    /** @var int 优惠，单位：分 */
    #[MappedColumn(type: 'integer')]
    public $discount = 0;

    /** @var int 人工 / 称重调整，单位：分 */
    #[MappedColumn(type: 'integer')]
    public $adjustment = 0;

    /** @var int 应付总额，单位：分 */
    #[MappedColumn(type: 'integer')]
    public $total = 0;

    /** @var int 已收款，单位：分 */
    #[MappedColumn(type: 'integer')]
    public $paid_amount = 0;

    /** @var int 已退款，单位：分 */
    #[MappedColumn(type: 'integer')]
    public $refunded_amount = 0;

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $contact_name = '';

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $contact_phone = '';

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $contact_email = '';

    /** @var string */
    #[MappedColumn(type: 'text')]
    public $shipping_address = '';

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $delivery_method = Product::FULFILLMENT_SHIPPING;

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $delivery_date = '';

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $delivery_slot = '';

    /** @var string */
    #[MappedColumn(type: 'text')]
    public $customer_note = '';

    /** @var string */
    #[MappedColumn(type: 'text')]
    public $admin_note = '';

    /** @var string|null */
    #[MappedColumn(type: 'string')]
    public $idempotency_key;

    /** @var string 订单查询 token */
    #[MappedColumn(type: 'string')]
    public $query_token = '';

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $tracking_company = '';

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $tracking_no = '';

    /** @var \DateTime|null */
    #[MappedColumn(type: 'datetime')]
    public $paid_at;

    /** @var \DateTime|null */
    #[MappedColumn(type: 'datetime')]
    public $shipped_at;

    /** @var \DateTime|null */
    #[MappedColumn(type: 'datetime')]
    public $completed_at;

    /** @var \DateTime|null */
    #[MappedColumn(type: 'datetime')]
    public $cancelled_at;

    /** @var \DateTime */
    #[MappedColumn(type: 'datetime')]
    public $created;

    /** @var \DateTime */
    #[MappedColumn(type: 'datetime')]
    public $modified;

    /** @var array<int, OrderItem>|null */
    #[MappedHasMany(targetEntity: 'OrderItem', keyFrom: 'id', keyTo: 'order_id')]
    #[DefaultOrder(['id' => 'ASC'])]
    public $items;

    /** @var array<int, Payment>|null */
    #[MappedHasMany(targetEntity: 'Payment', keyFrom: 'id', keyTo: 'order_id')]
    #[DefaultOrder(['id' => 'ASC'])]
    public $payments;

    /** @var array<int, Refund>|null */
    #[MappedHasMany(targetEntity: 'Refund', keyFrom: 'id', keyTo: 'order_id')]
    #[DefaultOrder(['id' => 'ASC'])]
    public $refunds;

    /** @var array<int, OrderEvent>|null */
    #[MappedHasMany(targetEntity: 'OrderEvent', keyFrom: 'id', keyTo: 'order_id')]
    #[DefaultOrder(['id' => 'ASC'])]
    public $events;

    /**
     * @return array<string, string>
     */
    public static function statuses(): array
    {
        return [
            self::STATUS_PENDING_PAYMENT => 'sitekit-shop.lib.order_status.pending_payment',
            self::STATUS_PAID => 'sitekit-shop.lib.order_status.paid',
            self::STATUS_PROCESSING => 'sitekit-shop.lib.order_status.processing',
            self::STATUS_SHIPPED => 'sitekit-shop.lib.order_status.shipped',
            self::STATUS_COMPLETED => 'sitekit-shop.lib.order_status.completed',
            self::STATUS_CANCELLED => 'sitekit-shop.lib.order_status.cancelled',
            self::STATUS_REFUND_PENDING => 'sitekit-shop.lib.order_status.refund_pending',
            self::STATUS_REFUNDED => 'sitekit-shop.lib.order_status.refunded',
            self::STATUS_PARTIALLY_REFUNDED => 'sitekit-shop.lib.order_status.partially_refunded',
        ];
    }

    public function statusLabel(): string
    {
        return self::statuses()[$this->status] ?? (string) $this->status;
    }

    /**
     * 待收金额（分）。
     */
    public function outstandingAmount(): int
    {
        return max(0, (int) $this->total - (int) $this->paid_amount);
    }

    /**
     * 可退款余额（分）。
     */
    public function refundableAmount(): int
    {
        return max(0, (int) $this->paid_amount - (int) $this->refunded_amount);
    }

    public function isPaid(): bool
    {
        return (int) $this->paid_amount >= (int) $this->total;
    }

    /**
     * @return array<int, OrderItem>
     */
    public function allItems(): array
    {
        return array_values($this->items ?? []);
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
