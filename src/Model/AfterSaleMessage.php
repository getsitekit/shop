<?php

declare(strict_types=1);

namespace Sitekit\Shop\Model;

use Sitekit\Contracts\Persistence\Attribute\MappedEntity;
use Sitekit\Contracts\Persistence\Attribute\MappedColumn;
use Sitekit\Contracts\Persistence\Attribute\MappedId;
use Sitekit\SDK\Persistence\DataModelTrait;
use Sitekit\SDK\Persistence\ModelTrait;

/**
 * 售后工单消息。
 */
#[MappedEntity(tableClass: 'shop_after_sale_message', eventPrefix: 'shop_after_sale_message')]
class AfterSaleMessage implements \JsonSerializable
{
    use DataModelTrait, ModelTrait;

    /** 客户 */
    public const string AUTHOR_CUSTOMER = 'customer';

    /** 客服 */
    public const string AUTHOR_ADMIN = 'admin';

    /** @var int|null */
    #[MappedColumn(type: 'integer')]
    #[MappedId]
    public $id;

    /** @var int */
    #[MappedColumn(type: 'integer')]
    public $after_sale_id = 0;

    /** @var string */
    #[MappedColumn(type: 'string')]
    public $author_type = self::AUTHOR_CUSTOMER;

    /** @var int */
    #[MappedColumn(type: 'integer')]
    public $author_id = 0;

    /** @var string */
    #[MappedColumn(type: 'text')]
    public $content = '';

    /** @var \DateTime */
    #[MappedColumn(type: 'datetime')]
    public $created;

    public function isFromAdmin(): bool
    {
        return $this->author_type === self::AUTHOR_ADMIN;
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
