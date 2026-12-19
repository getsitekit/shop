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
 * 购物车项。
 */
#[MappedEntity(tableClass: 'shop_cart_item', eventPrefix: 'shop_cart_item')]
class CartItem implements \JsonSerializable
{
    use DataModelTrait, ModelTrait;

    /** @var int|null */
    #[MappedColumn(type: 'integer')]
    #[MappedId]
    public $id;

    /** @var int */
    #[MappedColumn(type: 'integer')]
    public $cart_id = 0;

    /** @var int */
    #[MappedColumn(type: 'integer')]
    public $sku_id = 0;

    /** @var int */
    #[MappedColumn(type: 'integer')]
    public $quantity = 0;

    /** @var \DateTime */
    #[MappedColumn(type: 'datetime')]
    public $created;

    /** @var \DateTime */
    #[MappedColumn(type: 'datetime')]
    public $modified;

    /** @var ProductSku|null */
    #[MappedBelongsTo(targetEntity: 'ProductSku', keyFrom: 'sku_id')]
    public $sku;

    /**
     * 按当前 SKU 单价计算的金额（分）。
     */
    public function amount(): int
    {
        return $this->sku instanceof ProductSku
            ? max(0, (int) $this->sku->price) * max(0, (int) $this->quantity)
            : 0;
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
