<?php
/**
 * 商店商品列表：分类导航、搜索、商品卡片与分页。
 *
 * 变量：$products、$categories、$category、$search、$pager、$page、$total、$view。
 */
$view->style('shop', 'shop:css/shop.css');

$esc = fn (mixed $value): string => $this->escape($value);
$money = static fn (int $cents): string => '¥'.number_format($cents / 100, 2);

$pageUrl = static fn (int $index): string => $view->route($pager['route'], array_merge((array) ($pager['params'] ?? []), ['page' => $index]));

$pageCount = (int) $total;
$currentPage = (int) $page;
$activeSlug = !empty($category) ? (string) $category->getSlug() : '';
$pagerEntries = [];

if ($pageCount > 1) {
    $windowStart = max(1, $currentPage - 3);
    $windowEnd = min($pageCount, $currentPage + 3);

    if ($windowStart > 1) {
        $pagerEntries[] = ['type' => 'page', 'page' => 1];

        if ($windowStart > 2) {
            $pagerEntries[] = ['type' => 'gap'];
        }
    }

    for ($index = $windowStart; $index <= $windowEnd; $index++) {
        $pagerEntries[] = ['type' => $index === $currentPage ? 'current' : 'page', 'page' => $index];
    }

    if ($windowEnd < $pageCount) {
        if ($windowEnd < $pageCount - 1) {
            $pagerEntries[] = ['type' => 'gap'];
        }

        $pagerEntries[] = ['type' => 'page', 'page' => $pageCount];
    }
}
?>
<div class="Shop" data-shop-list>

    <header class="Shop-hero">
        <div>
            <h1 class="Shop-heroTitle">
                <?php if (!empty($category)) : ?>
                    <?= $esc($category->getTitle()) ?>
                <?php elseif ($search !== '') : ?>
                    <?= __('sitekit-shop.lib.search_results') ?>
                <?php else : ?>
                    <?= __('sitekit-shop.lib.products') ?>
                <?php endif ?>
            </h1>
            <p class="Shop-heroText"><?= __('sitekit-shop.lib.store_tagline') ?></p>
        </div>

        <?php if ($products !== []) : ?>
        <span class="Shop-heroCount"><?= $esc(__('sitekit-shop.lib.product_count', ['%count%' => count($products)])) ?></span>
        <?php endif ?>
    </header>

    <div class="Shop-toolbar">
        <form class="Shop-search" action="<?= $esc($view->route('shop/search')) ?>" method="get" role="search">
            <input class="Form-control" type="search" name="q" value="<?= $esc($search) ?>" placeholder="<?= $esc(__('sitekit-shop.lib.search_products')) ?>" aria-label="<?= $esc(__('sitekit-shop.lib.search_products')) ?>">
            <button class="Button Button--primary" type="submit"><?= __('core.lib.search') ?></button>
        </form>

        <?php if ($categories !== []) : ?>
        <nav class="Shop-categories" aria-label="<?= $esc(__('sitekit-shop.lib.product_categories')) ?>">
            <a class="Shop-chip<?= $activeSlug === '' && $search === '' ? ' is-active' : '' ?>" href="<?= $esc($view->route('shop')) ?>">
                <?= __('sitekit-shop.lib.all_products') ?>
            </a>
            <?php foreach ($categories as $item) : ?>
            <a class="Shop-chip<?= $activeSlug === $item['slug'] ? ' is-active' : '' ?>" href="<?= $esc($item['url']) ?>">
                <?= $esc($item['title']) ?>
            </a>
            <?php endforeach ?>
        </nav>
        <?php endif ?>
    </div>

    <?php if ($products === []) : ?>
    <div class="Shop-empty">
        <p><?= $search !== '' ? __('sitekit-shop.lib.search_empty') : __('sitekit-shop.lib.no_products') ?></p>
    </div>
    <?php else : ?>
    <div class="ShopGrid" data-shop-products>
        <?php foreach ($products as $item) : ?>
        <article class="ShopCard" data-product-id="<?= (int) $item['id'] ?>">
            <a class="ShopCard-media" href="<?= $esc($item['url']) ?>" aria-label="<?= $esc($item['title']) ?>">
                <?php if ($item['cover'] !== '') : ?>
                <img src="<?= $esc($media->variant($item['cover'], 600)) ?>" alt="<?= $esc($item['title']) ?>" loading="lazy">
                <?php else : ?>
                <span class="ShopCard-placeholder" aria-hidden="true"></span>
                <?php endif ?>
            </a>

            <div class="ShopCard-body">
                <h2 class="ShopCard-title">
                    <a href="<?= $esc($item['url']) ?>"><?= $esc($item['title']) ?></a>
                </h2>

                <?php if ($item['subtitle'] !== '') : ?>
                <p class="ShopCard-subtitle"><?= $esc($item['subtitle']) ?></p>
                <?php endif ?>

                <?php if ($item['summary'] !== '') : ?>
                <p class="ShopCard-summary"><?= $esc($item['summary']) ?></p>
                <?php endif ?>

                <div class="ShopCard-foot">
                    <?php if (!$item['in_stock']) : ?>
                    <span class="ShopCard-price"><?= $money((int) $item['price_min']) ?></span>
                    <span class="ShopCard-stock is-out"><?= __('sitekit-shop.lib.out_of_stock') ?></span>
                    <?php elseif ($item['price_min'] === $item['price_max']) : ?>
                    <span class="ShopCard-price"><?= $money((int) $item['price_min']) ?></span>
                    <span class="ShopCard-stock"><?= __('sitekit-shop.lib.in_stock') ?></span>
                    <?php else : ?>
                    <span class="ShopCard-price"><?= $money((int) $item['price_min']) ?><small><?= __('sitekit-shop.lib.price_from') ?></small></span>
                    <span class="ShopCard-stock"><?= __('sitekit-shop.lib.in_stock') ?></span>
                    <?php endif ?>
                </div>
            </div>
        </article>
        <?php endforeach ?>
    </div>
    <?php endif ?>

    <?php if ($pagerEntries !== []) : ?>
    <nav class="Pager-nav">
        <ul class="Pager">
            <?php foreach ($pagerEntries as $entry) : ?>
            <?php if ($entry['type'] === 'gap') : ?>
            <li class="Pager-gap"><span aria-hidden="true">...</span></li>
            <?php elseif ($entry['type'] === 'current') : ?>
            <li class="active" aria-current="page"><span><?= (int) $entry['page'] ?></span></li>
            <?php else : ?>
            <li><a href="<?= $esc($pageUrl((int) $entry['page'])) ?>"><?= (int) $entry['page'] ?></a></li>
            <?php endif ?>
            <?php endforeach ?>
        </ul>
    </nav>
    <?php endif ?>

</div>
