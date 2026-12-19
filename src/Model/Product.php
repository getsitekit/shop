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
 * 商品。
 */
#[MappedEntity(tableClass: 'shop_product', eventPrefix: 'shop_product')]
class Product implements \JsonSerializable
{
    use DataModelTrait, ModelTrait;

    /** 草稿 */
    public const int STATUS_DRAFT = 0;

    /** 已上架 */
    public const int STATUS_PUBLISHED = 1;

    /** 已下架 */
    public const int STATUS_ARCHIVED = 2;

    /** 普通实体商品 */
    public const string TYPE_PHYSICAL = 'physical';

    /** 数字商品 */
    public const string TYPE_VIRTUAL = 'virtual';

    /** 服务类商品 */
    public const string TYPE_SERVICE = 'service';

    /** 固定价 */
    public const string PRICING_FIXED = 'fixed';

    /** 按重量计价 */
    public const string PRICING_WEIGHT = 'weight';

    /** 阶梯价 */
    public const string PRICING_TIERED = 'tiered';

    /** 有限库存 */
    public const string STOCK_FINITE = 'finite';

    /** 每日库存 */
    public const string STOCK_DAILY = 'daily';

    /** 不限库存 */
    public const string STOCK_UNLIMITED = 'unlimited';

    /** 预售 */
    public const string STOCK_PREORDER = 'preorder';

    /** 快递 */
    public const string FULFILLMENT_SHIPPING = 'shipping';

    /** 同城配送 */
    public const string FULFILLMENT_LOCAL_DELIVERY = 'local_delivery';

    /** 自提 */
    public const string FULFILLMENT_PICKUP = 'pickup';

    /** 数字发货 */
    public const string FULFILLMENT_DIGITAL = 'digital';

    /** 服务履约 */
    public const string FULFILLMENT_SERVICE = 'service';

    /** @var int|null */
    #[MappedColumn(type: 'integer')]
    #[MappedId]
    public $id;

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $slug = '';

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $title = '';

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $subtitle = '';

    /** @var string */
    #[MappedColumn(type: 'text')]
    public $summary = '';

    /** @var string */
    #[MappedColumn(type: 'text')]
    public $content = '';

    /** @var int */
    #[MappedColumn(type: 'smallint')]
    public $status = self::STATUS_DRAFT;

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $product_type = self::TYPE_PHYSICAL;

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $pricing_mode = self::PRICING_FIXED;

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $stock_mode = self::STOCK_FINITE;

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $fulfillment_type = self::FULFILLMENT_SHIPPING;

    /** @var int */
    #[MappedColumn(type: 'integer')]
    public $cover_id = 0;

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $seo_title = '';

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $seo_description = '';

    /** @var int */
    #[MappedColumn(type: 'integer')]
    public $og_image_id = 0;

    /** @var int */
    #[MappedColumn(type: 'integer')]
    public $priority = 0;

    /** @var \DateTime */
    #[MappedColumn(type: 'datetime')]
    public $created;

    /** @var \DateTime */
    #[MappedColumn(type: 'datetime')]
    public $modified;

    /** @var array<int, ProductSku>|null */
    #[MappedHasMany(targetEntity: 'ProductSku', keyFrom: 'id', keyTo: 'product_id')]
    #[DefaultOrder(['priority' => 'ASC', 'id' => 'ASC'])]
    public $skus;

    /**
     * @return array<int, string>
     */
    public static function statuses(): array
    {
        return [
            self::STATUS_DRAFT => 'sitekit-shop.lib.status.draft',
            self::STATUS_PUBLISHED => 'sitekit-shop.lib.status.published',
            self::STATUS_ARCHIVED => 'sitekit-shop.lib.status.archived',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function productTypes(): array
    {
        return [
            self::TYPE_PHYSICAL => 'sitekit-shop.lib.product_type.physical',
            self::TYPE_VIRTUAL => 'sitekit-shop.lib.product_type.virtual',
            self::TYPE_SERVICE => 'sitekit-shop.lib.product_type.service',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function pricingModes(): array
    {
        return [
            self::PRICING_FIXED => 'sitekit-shop.lib.pricing_mode.fixed',
            self::PRICING_WEIGHT => 'sitekit-shop.lib.pricing_mode.weight',
            self::PRICING_TIERED => 'sitekit-shop.lib.pricing_mode.tiered',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function stockModes(): array
    {
        return [
            self::STOCK_FINITE => 'sitekit-shop.lib.stock_mode.finite',
            self::STOCK_DAILY => 'sitekit-shop.lib.stock_mode.daily',
            self::STOCK_UNLIMITED => 'sitekit-shop.lib.stock_mode.unlimited',
            self::STOCK_PREORDER => 'sitekit-shop.lib.stock_mode.preorder',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function fulfillmentTypes(): array
    {
        return [
            self::FULFILLMENT_SHIPPING => 'sitekit-shop.lib.fulfillment.shipping',
            self::FULFILLMENT_LOCAL_DELIVERY => 'sitekit-shop.lib.fulfillment.local_delivery',
            self::FULFILLMENT_PICKUP => 'sitekit-shop.lib.fulfillment.pickup',
            self::FULFILLMENT_DIGITAL => 'sitekit-shop.lib.fulfillment.digital',
            self::FULFILLMENT_SERVICE => 'sitekit-shop.lib.fulfillment.service',
        ];
    }

    public function isPublished(): bool
    {
        return (int) $this->status === self::STATUS_PUBLISHED;
    }

    public function isWeightPriced(): bool
    {
        return $this->pricing_mode === self::PRICING_WEIGHT;
    }

    public function requiresShipping(): bool
    {
        return in_array($this->fulfillment_type, [
            self::FULFILLMENT_SHIPPING,
            self::FULFILLMENT_LOCAL_DELIVERY,
        ], true);
    }

    /**
     * 可售 SKU 列表（已启用）。
     *
     * @return array<int, ProductSku>
     */
    public function sellableSkus(): array
    {
        return array_values(array_filter(
            $this->skus ?? [],
            static fn (ProductSku $sku): bool => $sku->isEnabled()
        ));
    }

    /**
     * 最低售价（分）。
     */
    public function lowestPrice(): int
    {
        $prices = array_map(
            static fn (ProductSku $sku): int => (int) $sku->price,
            $this->sellableSkus()
        );

        return $prices === [] ? 0 : min($prices);
    }

    /**
     * {@inheritdoc}
     */
    #[\Override]
    public function jsonSerialize(): mixed
    {
        $data = $this->toArray();

        if (is_array($this->skus)) {
            $data['skus'] = array_values(array_map(
                static fn (ProductSku $sku): array => $sku->toArray(),
                $this->skus
            ));
        }

        return $data;
    }
}
