<?php

declare(strict_types=1);

namespace Sitekit\Shop\Hook;

use Sitekit\Contracts\Foundation\ServiceContainerContract;
use Sitekit\Contracts\Http\UrlGeneratorContract;
use Sitekit\Contracts\Taxonomy\TaxonomyManagerContract;
use Sitekit\Contracts\Taxonomy\TermRepositoryContract;
use Sitekit\SDK\Site\SitemapManager;
use Sitekit\Shop\Repository\ProductRepository;
use Sitekit\Shop\Sitemap\ShopSitemapProvider;

/**
 * Shop 启动钩子：商品分类词表、站点地图与后台小部件脚本。
 */
final class Boot
{
    public function __construct(private ServiceContainerContract $services)
    {
    }

    public function boot($event, $app): void
    {
        $services = $this->services;

        /** @var TaxonomyManagerContract $taxonomy */
        $taxonomy = $services->get(TaxonomyManagerContract::class);

        // 商品分类复用核心分类法；未启用商店时不注册空词表。
        $taxonomy->register('product_category', [
            'label' => 'sitekit-shop.lib.product_categories',
            'hierarchical' => true,
            'models' => ['shop_product'],
        ]);

        // 站点地图：商店首页、已上架商品与商品分类。
        if ($services->has(SitemapManager::class)) {
            $services->get(SitemapManager::class)->add(new ShopSitemapProvider(
                $services->get(UrlGeneratorContract::class),
                $services->get(ProductRepository::class),
                $services->get(TermRepositoryContract::class)
            ));
        }

        // 后台仪表盘：仅在首页渲染时追加商店概览小部件脚本。
        $services->get('events')->on('view.scripts', static function ($event, $scripts) use ($services): void {
            $route = $services->get('request')->attributes->get('_route');

            if ($route !== 'dashboard') {
                return;
            }

            $scripts->add('shop-dashboard-widget', 'shop:js/dashboard-widget.js', ['~dashboard']);
        });
    }
}
