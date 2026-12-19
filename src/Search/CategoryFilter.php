<?php

declare(strict_types=1);

namespace Sitekit\Shop\Search;

use Sitekit\Contracts\Search\SearchFilterContract;
use Sitekit\Contracts\Search\SearchState;
use Sitekit\Contracts\Taxonomy\TermRepositoryContract;

/**
 * 商品分类过滤：filters[category] 为商品分类 slug。
 */
final class CategoryFilter implements SearchFilterContract
{
    public function __construct(private readonly TermRepositoryContract $terms)
    {
    }

    #[\Override]
    public function filter(SearchState $state, string $value, bool $negate = false): void
    {
        if (!$term = $this->terms->findBySlug('product_category', $value)) {
            if (!$negate) {
                $state->where('1 = 0');
            }

            return;
        }

        $ids = $this->terms->findEntityIdsByTerm('shop_product', (int) $term->getId());

        if ($ids === []) {
            if (!$negate) {
                $state->where('1 = 0');
            }

            return;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $not = $negate ? 'NOT ' : '';

        $state->where('id '.$not.'IN ('.$placeholders.')', $ids);
    }
}
