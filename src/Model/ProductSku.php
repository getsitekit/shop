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
 * 商品 SKU。
 */
#[MappedEntity(tableClass: 'shop_product_sku', eventPrefix: 'shop_sku')]
class ProductSku implements \JsonSerializable
{
    use DataModelTrait, ModelTrait;

    /** 停用 */
    public const int STATUS_DISABLED = 0;

    /** 启用 */
    public const int STATUS_ENABLED = 1;

    /** 份 */
    public const string UNIT_PIECE = 'piece';

    /** 斤 */
    public const string UNIT_JIN = 'jin';

    /** 千克 */
    public const string UNIT_KG = 'kg';

    /** 箱 */
    public const string UNIT_BOX = 'box';

    /** @var int|null */
    #[MappedColumn(type: 'integer')]
    #[MappedId]
    public $id;

    /** @var int */
    #[MappedColumn(type: 'integer')]
    public $product_id = 0;

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $sku_code = '';

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $title = '';

    /** @var int 单价，单位：分 */
    #[MappedColumn(type: 'integer')]
    public $price = 0;

    /** @var int 划线价，单位：分 */
    #[MappedColumn(type: 'integer')]
    public $compare_price = 0;

    /** @var int 成本价，单位：分 */
    #[MappedColumn(type: 'integer')]
    public $cost_price = 0;

    /** @var string 计价单位 */
    #[MappedColumn(type: 'string')]
    public $unit = self::UNIT_PIECE;

    /** @var int 单份重量，单位：克 */
    #[MappedColumn(type: 'integer')]
    public $weight = 0;

    /** @var int 可用库存 */
    #[MappedColumn(type: 'integer')]
    public $stock = 0;

    /** @var int 每日库存上限 */
    #[MappedColumn(type: 'integer')]
    public $daily_stock = 0;

    /** @var string 每日库存对应日期（Y-m-d） */
    #[MappedColumn(type: 'string')]
    public $daily_date = '';

    /** @var int 每日库存额度，跨日重置的基准值 */
    #[MappedColumn(type: 'integer')]
    public $daily_quota = 0;

    /** @var int */
    #[MappedColumn(type: 'smallint')]
    public $status = self::STATUS_ENABLED;

    /** @var int */
    #[MappedColumn(type: 'integer')]
    public $priority = 0;

    /** @var \DateTime */
    #[MappedColumn(type: 'datetime')]
    public $created;

    /** @var \DateTime */
    #[MappedColumn(type: 'datetime')]
    public $modified;

    /** @var Product|null */
    #[MappedBelongsTo(targetEntity: 'Product', keyFrom: 'product_id')]
    public $product;

    /**
     * @return array<string, string>
     */
    public static function units(): array
    {
        return [
            self::UNIT_PIECE => 'sitekit-shop.lib.unit.piece',
            self::UNIT_JIN => 'sitekit-shop.lib.unit.jin',
            self::UNIT_KG => 'sitekit-shop.lib.unit.kg',
            self::UNIT_BOX => 'sitekit-shop.lib.unit.box',
        ];
    }

    public function isEnabled(): bool
    {
        return (int) $this->status === self::STATUS_ENABLED;
    }

    /**
     * 当前可售数量；不限库存返回 PHP_INT_MAX。
     */
    public function availableStock(): int
    {
        $product = $this->product;

        if ($product instanceof Product) {
            if (in_array($product->stock_mode, [Product::STOCK_UNLIMITED, Product::STOCK_PREORDER], true)) {
                return PHP_INT_MAX;
            }

            if ($product->stock_mode === Product::STOCK_DAILY && (int) $this->daily_stock > 0) {
                return max(0, min((int) $this->stock, (int) $this->daily_stock));
            }
        }

        return max(0, (int) $this->stock);
    }

    public function isInStock(): bool
    {
        return $this->isEnabled() && $this->availableStock() > 0;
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
