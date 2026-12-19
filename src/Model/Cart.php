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
 * 购物车：游客按 token，登录用户按 user_id 归属。
 */
#[MappedEntity(tableClass: 'shop_cart', eventPrefix: 'shop_cart')]
class Cart implements \JsonSerializable
{
    use DataModelTrait, ModelTrait;

    /** @var int|null */
    #[MappedColumn(type: 'integer')]
    #[MappedId]
    public $id;

    /** @var int 游客为 0 */
    #[MappedColumn(type: 'integer')]
    public $user_id = 0;

    /** @var string 游客会话标识 */
    #[MappedColumn(type: 'string')]
    public $token = '';

    /** @var \DateTime */
    #[MappedColumn(type: 'datetime')]
    public $created;

    /** @var \DateTime */
    #[MappedColumn(type: 'datetime')]
    public $modified;

    /** @var array<int, CartItem>|null */
    #[MappedHasMany(targetEntity: 'CartItem', keyFrom: 'id', keyTo: 'cart_id')]
    #[DefaultOrder(['id' => 'ASC'])]
    public $items;

    /**
     * @return array<int, CartItem>
     */
    public function allItems(): array
    {
        return array_values($this->items ?? []);
    }

    /**
     * 商品小计（分）。
     */
    public function subtotal(): int
    {
        return array_sum(array_map(
            static fn (CartItem $item): int => $item->amount(),
            $this->allItems()
        ));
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
