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
 * 库存流水：记录每一次预留、扣减、释放与调整。
 */
#[MappedEntity(tableClass: 'shop_inventory_log', eventPrefix: 'shop_inventory')]
class InventoryLog implements \JsonSerializable
{
    use DataModelTrait, ModelTrait;

    /** 预留库存 */
    public const string TYPE_RESERVE = 'reserve';

    /** 释放预留 */
    public const string TYPE_RELEASE = 'release';

    /** 确认扣减 */
    public const string TYPE_DEDUCT = 'deduct';

    /** 恢复库存 */
    public const string TYPE_RESTORE = 'restore';

    /** 人工调整 */
    public const string TYPE_ADJUST = 'adjust';

    /** 每日库存重置 */
    public const string TYPE_DAILY_RESET = 'daily_reset';

    /** @var int|null */
    #[MappedColumn(type: 'integer')]
    #[MappedId]
    public $id;

    /** @var int */
    #[MappedColumn(type: 'integer')]
    public $sku_id = 0;

    /** @var int */
    #[MappedColumn(type: 'integer')]
    public $order_id = 0;

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $type = self::TYPE_ADJUST;

    /** @var int 变更数量（正数入库、负数出库） */
    #[MappedColumn(type: 'integer')]
    public $quantity = 0;

    /** @var int */
    #[MappedColumn(type: 'integer')]
    public $stock_before = 0;

    /** @var int */
    #[MappedColumn(type: 'integer')]
    public $stock_after = 0;

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $note = '';

    /** @var \DateTime */
    #[MappedColumn(type: 'datetime')]
    public $created;

    /** @var ProductSku|null */
    #[MappedBelongsTo(targetEntity: 'ProductSku', keyFrom: 'sku_id')]
    public $sku;

    /**
     * @return array<string, string>
     */
    public static function types(): array
    {
        return [
            self::TYPE_RESERVE => 'sitekit-shop.lib.inventory_type.reserve',
            self::TYPE_RELEASE => 'sitekit-shop.lib.inventory_type.release',
            self::TYPE_DEDUCT => 'sitekit-shop.lib.inventory_type.deduct',
            self::TYPE_RESTORE => 'sitekit-shop.lib.inventory_type.restore',
            self::TYPE_ADJUST => 'sitekit-shop.lib.inventory_type.adjust',
            self::TYPE_DAILY_RESET => 'sitekit-shop.lib.inventory_type.daily_reset',
        ];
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
