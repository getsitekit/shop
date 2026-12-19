<?php

declare(strict_types=1);

namespace Sitekit\Shop\Search;

use Sitekit\Contracts\Extension\ModuleConfigContract;
use Sitekit\Contracts\Http\UrlGeneratorContract;
use Sitekit\Contracts\Search\SearchQueryContract;
use Sitekit\Contracts\Search\SearchResult;
use Sitekit\Contracts\Search\SearchState;
use Sitekit\Contracts\User\UserContract;
use Sitekit\SDK\Search\AbstractSearcher;
use Sitekit\SDK\Search\SearchQuery;
use Sitekit\Shop\Model\Product;
use Sitekit\Shop\Repository\ProductRepository;

/**
 * 商品搜索数据源：只返回已上架商品。
 */
final class ProductSearcher extends AbstractSearcher
{
    public function __construct(
        private readonly ProductRepository $products,
        private readonly UrlGeneratorContract $url,
        private readonly ModuleConfigContract $config
    ) {
    }

    #[\Override]
    public function resource(): string
    {
        return 'shop_product';
    }

    #[\Override]
    public function getQuery(?UserContract $actor): SearchQueryContract
    {
        $query = $this->products->query()->where(['status = ?'], [Product::STATUS_PUBLISHED]);

        return new SearchQuery($query);
    }

    #[\Override]
    protected function orderBy(SearchState $state): void
    {
        $state->orderBy('priority', 'DESC');
        $state->orderBy('id', 'DESC');
    }

    #[\Override]
    protected function toResult(object $model): SearchResult
    {
        if (!$model instanceof Product) {
            throw new \LogicException('ProductSearcher expects a Product model.');
        }

        return new SearchResult(
            'shop_product',
            (string) $model->id,
            (string) $model->title,
            $this->snippet($model),
            $this->url->route('shop/product', ['slug' => (string) $model->slug]),
            $model->created
        );
    }

    private function snippet(Product $product): string
    {
        $text = (string) $product->summary !== '' ? (string) $product->summary : (string) $product->content;
        $text = trim((string) preg_replace('/\s+/u', ' ', strip_tags($text)));

        $length = max(1, (int) $this->config->for('search')->get('excerpt_length', 160));

        if (mb_strlen($text) > $length) {
            $text = rtrim(mb_substr($text, 0, $length)).'…';
        }

        return $text;
    }
}
