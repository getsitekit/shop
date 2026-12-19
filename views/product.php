<?php
/**
 * 商品详情：多图画廊、SKU 选择与加购、详细介绍 / 商品评价选项卡。
 *
 * 变量：$product、$shopProduct、$productTerms、$reviews、$reviewSummary、$view、$media。
 */
$view->style('shop', 'shop:css/shop.css');

$esc = fn (mixed $value): string => $this->escape($value);
$money = static fn (int $cents): string => '¥'.number_format($cents / 100, 2);

$skus = $shopProduct['skus'] ?? [];
$prices = array_map(static fn (array $sku): int => (int) $sku['price'], $skus);
$cover = (string) ($shopProduct['product']['cover'] ?? '');
$gallery = $shopProduct['product']['gallery'] ?? [];
$gallery = is_array($gallery) ? array_values(array_filter($gallery, 'is_string')) : [];

if ($gallery === [] && $cover !== '') {
    $gallery = [$cover];
}

$detailImages = $shopProduct['product']['detail_images'] ?? [];
$detailImages = is_array($detailImages) ? array_values(array_filter($detailImages, 'is_string')) : [];

$title = (string) $product->title;
$content = (string) $product->content;
$contentIsHtml = $content !== '' && preg_match('/<[a-z][^>]*>/i', $content) === 1;

$inStock = false;

foreach ($skus as $sku) {
    if (!empty($sku['in_stock'])) {
        $inStock = true;
        break;
    }
}

$reviewCount = (int) ($reviewSummary['count'] ?? 0);
$currency = (string) ($shopProduct['currency'] ?? 'CNY');
$lowPrice = $prices === [] ? 0 : min($prices);
$highPrice = $prices === [] ? 0 : max($prices);
$description = (string) $product->seo_description !== ''
    ? (string) $product->seo_description
    : trim(strip_tags((string) $product->summary));
$offer = [
    'priceCurrency' => $currency,
    'availability' => $inStock ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
    'url' => $view->url()->route('shop/product', ['slug' => (string) $product->slug], 0),
];

if ($lowPrice !== $highPrice) {
    $offer = [
        '@type' => 'AggregateOffer',
        'lowPrice' => number_format($lowPrice / 100, 2, '.', ''),
        'highPrice' => number_format($highPrice / 100, 2, '.', ''),
    ] + $offer;
} else {
    $offer = ['@type' => 'Offer', 'price' => number_format($lowPrice / 100, 2, '.', '')] + $offer;
}

$structuredData = [
    '@context' => 'https://schema.org',
    '@type' => 'Product',
    'name' => $title,
    'description' => $description,
    'url' => $view->url()->route('shop/product', ['slug' => (string) $product->slug], 0),
    'offers' => $offer,
];

if (isset($skus[0]['sku_code']) && (string) $skus[0]['sku_code'] !== '') {
    $structuredData['sku'] = (string) $skus[0]['sku_code'];
}
?>
<?php $view->script('shop-product', 'shop:js/product.js', 'sitekit') ?>

<article class="Shop Shop-product" data-product-id="<?= (int) $product->id ?>">

    <nav class="Shop-breadcrumb" aria-label="<?= $esc(__('sitekit-shop.lib.product_categories')) ?>">
        <a href="<?= $esc($view->route('shop')) ?>"><?= __('sitekit-shop.lib.all_products') ?></a>
        <?php foreach ($productTerms as $term) : ?>
        <span aria-hidden="true">/</span>
        <a href="<?= $esc($term['url']) ?>"><?= $esc($term['title']) ?></a>
        <?php endforeach ?>
    </nav>

    <div class="Shop-productGrid">
        <div class="Shop-gallery">
            <div class="Shop-galleryMain">
                <?php if ($gallery !== []) : ?>
                <img src="<?= $esc($media->variant($gallery[0], 1200)) ?>" alt="<?= $esc($title) ?>" data-shop-gallery-main>
                <?php else : ?>
                <span class="ShopCard-placeholder" aria-hidden="true"></span>
                <?php endif ?>
            </div>

            <?php if (count($gallery) > 1) : ?>
            <div class="Shop-galleryThumbs">
                <?php foreach ($gallery as $index => $image) : ?>
                <button
                    class="Shop-galleryThumb<?= $index === 0 ? ' is-active' : '' ?>"
                    type="button"
                    data-shop-gallery-thumb
                    data-src="<?= $esc($media->variant($image, 1200)) ?>"
                    aria-label="<?= $esc(__('sitekit-shop.lib.product_image', ['%index%' => $index + 1])) ?>"
                >
                    <img src="<?= $esc($media->variant($image, 160)) ?>" alt="" loading="lazy">
                </button>
                <?php endforeach ?>
            </div>
            <?php endif ?>
        </div>

        <div class="Shop-productInfo">
            <h1 class="Shop-productTitle"><?= $esc($title) ?></h1>

            <?php if ((string) $product->subtitle !== '') : ?>
            <p class="Shop-productSubtitle"><?= $esc($product->subtitle) ?></p>
            <?php endif ?>

            <?php if ($productTerms !== []) : ?>
            <ul class="Shop-productTerms">
                <?php foreach ($productTerms as $term) : ?>
                <li><a href="<?= $esc($term['url']) ?>"><?= $esc($term['title']) ?></a></li>
                <?php endforeach ?>
            </ul>
            <?php endif ?>

            <section id="shop-product-buy" class="Shop-productBuy">
                <?php if ($prices === []) : ?>
                <p class="Tag Tag--danger"><?= __('sitekit-shop.lib.out_of_stock') ?></p>
                <?php else : ?>
                <p class="ShopBuy-price"><?= $money($lowPrice) ?><?php if ($lowPrice !== $highPrice) : ?> - <?= $money($highPrice) ?><?php endif ?></p>
                <p><button class="Button Button--primary" type="button" disabled><?= __('sitekit-shop.lib.add_to_cart') ?></button></p>
                <?php endif ?>
            </section>

            <?php if ((string) $product->summary !== '') : ?>
            <p class="text-muted"><?= $esc($product->summary) ?></p>
            <?php endif ?>
        </div>
    </div>

    <div class="Shop-tabs" data-shop-tabs>
        <div class="Shop-tabBar" role="tablist">
            <button class="Shop-tab is-active" type="button" role="tab" aria-selected="true" data-shop-tab="detail">
                <?= __('sitekit-shop.lib.product_detail') ?>
            </button>
            <button class="Shop-tab" type="button" role="tab" aria-selected="false" data-shop-tab="reviews">
                <?= __('sitekit-shop.lib.reviews') ?>
                <?php if ($reviewCount > 0) : ?>
                <span class="Shop-tabCount"><?= $reviewCount ?></span>
                <?php endif ?>
            </button>
        </div>

        <div class="Shop-tabPanel is-active" role="tabpanel" data-shop-panel="detail">
            <?php if ($content === '' && $detailImages === []) : ?>
            <p class="ShopReview-empty"><?= __('sitekit-shop.lib.product_detail_empty') ?></p>
            <?php else : ?>
                <?php if ($content !== '') : ?>
                    <?php if ($contentIsHtml) : ?>
                    <div class="Shop-detailContent"><?= $content ?></div>
                    <?php else : ?>
                    <div class="Shop-detailContent"><?= nl2br($esc($content)) ?></div>
                    <?php endif ?>
                <?php endif ?>

                <?php if ($detailImages !== []) : ?>
                <div class="Shop-detailImages">
                    <?php foreach ($detailImages as $image) : ?>
                    <img src="<?= $esc($media->variant($image, 1200)) ?>" alt="<?= $esc($title) ?>" loading="lazy">
                    <?php endforeach ?>
                </div>
                <?php endif ?>
            <?php endif ?>
        </div>

        <div class="Shop-tabPanel" role="tabpanel" data-shop-panel="reviews">
            <?php if ($reviewCount > 0) : ?>
            <p class="text-muted">
                <?= __('sitekit-shop.lib.average_rating') ?>：
                <strong><?= $esc((string) $reviewSummary['average']) ?></strong>
                （<?= $esc(__('sitekit-shop.lib.review_count', ['%count%' => $reviewCount])) ?>）
            </p>
            <?php endif ?>

            <?php if (($reviews ?? []) === []) : ?>
            <p class="ShopReview-empty"><?= __('sitekit-shop.lib.no_reviews') ?></p>
            <?php else : ?>
            <div class="ShopReview-list">
                <?php foreach ($reviews as $review) : ?>
                <article class="ShopReview">
                    <div class="ShopReview-head">
                        <strong><?= $esc($review['author'] !== '' ? $review['author'] : __('sitekit-shop.lib.review_anonymous')) ?></strong>
                        <span class="ShopReview-stars"><?= str_repeat('★', (int) $review['rating']) . str_repeat('☆', max(0, 5 - (int) $review['rating'])) ?></span>
                        <?php if ($review['created'] !== null) : ?>
                        <span class="ShopReview-date"><?= date('Y-m-d', strtotime((string) $review['created'])) ?></span>
                        <?php endif ?>
                    </div>
                    <?php if ($review['content'] !== '') : ?>
                    <p class="ShopReview-content"><?= nl2br($esc($review['content'])) ?></p>
                    <?php endif ?>
                    <?php if ($review['reply'] !== '') : ?>
                    <p class="ShopReview-reply"><?= $esc(__('sitekit-shop.lib.merchant_reply')) ?>：<?= nl2br($esc($review['reply'])) ?></p>
                    <?php endif ?>
                </article>
                <?php endforeach ?>
            </div>
            <?php endif ?>
        </div>
    </div>

    <script type="application/ld+json"><?= json_encode($structuredData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>

</article>

