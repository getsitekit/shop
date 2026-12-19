<?php

declare(strict_types=1);

namespace Sitekit\Shop\Model;

use Sitekit\Contracts\Persistence\Attribute\MappedColumn;
use Sitekit\Contracts\Persistence\Attribute\MappedEntity;
use Sitekit\Contracts\Persistence\Attribute\MappedId;
use Sitekit\SDK\Persistence\DataModelTrait;
use Sitekit\SDK\Persistence\ModelTrait;

/**
 * 订单项（下单时的商品快照）。
 */
#[MappedEntity(tableClass: 'shop_order_item', eventPrefix: 'shop_order_item')]
class OrderItem implements \JsonSerializable
{
    use DataModelTrait, ModelTrait;

    /** @var int|null */
    #[MappedColumn(type: 'integer')]
    #[MappedId]
    public $id;

    /** @var int */
    #[MappedColumn(type: 'integer')]
    public $order_id = 0;

    /** @var int */
    #[MappedColumn(type: 'integer')]
    public $product_id = 0;

    /** @var int */
    #[MappedColumn(type: 'integer')]
    public $sku_id = 0;

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $product_title = '';

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $sku_title = '';

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $sku_code = '';

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $unit = ProductSku::UNIT_PIECE;

    /** @var int 单价，单位：分 */
    #[MappedColumn(type: 'integer')]
    public $price = 0;

    /** @var int */
    #[MappedColumn(type: 'integer')]
    public $quantity = 0;

    /** @var int 预估重量，单位：克 */
    #[MappedColumn(type: 'integer')]
    public $weight = 0;

    /** @var int 实称重量，单位：克 */
    #[MappedColumn(type: 'integer')]
    public $actual_weight = 0;

    /** @var int 金额，单位：分 */
    #[MappedColumn(type: 'integer')]
    public $amount = 0;

    /** @var int 调整金额，单位：分 */
    #[MappedColumn(type: 'integer')]
    public $adjustment = 0;

    /** @var \DateTime */
    #[MappedColumn(type: 'datetime')]
    public $created;

    /**
     * 按数量与单价重算金额。
     */
    public function recalculate(): void
    {
        $this->amount = max(0, (int) $this->price) * max(0, (int) $this->quantity);
    }

    public function effectiveWeight(): int
    {
        return (int) ($this->actual_weight ?: $this->weight);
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
