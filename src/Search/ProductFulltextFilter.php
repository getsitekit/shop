<?php

declare(strict_types=1);

namespace Sitekit\Shop\Search;

use Sitekit\SDK\Search\AbstractFulltextFilter;

/**
 * 商品全文匹配字段：标题权重最高。
 */
final class ProductFulltextFilter extends AbstractFulltextFilter
{
    #[\Override]
    public function columns(): array
    {
        return ['title', 'subtitle', 'summary', 'content'];
    }
}
