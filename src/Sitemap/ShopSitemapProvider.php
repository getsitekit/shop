<?php

declare(strict_types=1);

namespace Sitekit\Shop\Sitemap;

use Sitekit\Contracts\Http\UrlGeneratorContract;
use Sitekit\Contracts\Site\SitemapProviderContract;
use Sitekit\Contracts\Taxonomy\TermRepositoryContract;
use Sitekit\Shop\Model\Product;
use Sitekit\Shop\Repository\ProductRepository;

/**
 * 商店站点地图：商品列表、已上架商品与商品分类。
 */
class ShopSitemapProvider implements SitemapProviderContract
{
    public function __construct(
        private readonly UrlGeneratorContract $url,
        private readonly ProductRepository $products,
        private readonly TermRepositoryContract $terms
    ) {
    }

    #[\Override]
    public function getUrls(): array
    {
        $urls = [$this->url->route('shop', [], 0)];

        /** @var array<int, Product> $products */
        $products = array_values($this->products->query()
            ->where(['status = ?'], [Product::STATUS_PUBLISHED])
            ->orderBy('id', 'DESC')
            ->get());

        foreach ($products as $product) {
            $urls[] = $this->url->route('shop/product', ['slug' => (string) $product->slug], 0);
        }

        foreach ($this->terms->findByTaxonomy('product_category') as $term) {
            $urls[] = $this->url->route('shop/category', ['slug' => (string) $term->getSlug()], 0);
        }

        return $urls;
    }
}
