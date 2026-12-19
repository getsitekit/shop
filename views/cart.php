<?php
/**
 * 购物车页面：内容由 shop/js/cart.js 从 API 拉取并渲染。
 *
 * 变量：$view。
 */
?>
<?php $view->style('shop', 'shop:css/shop.css') ?>
<?php $view->script('shop-cart', 'shop:js/cart.js', 'sitekit') ?>

<div class="Shop Shop-page">
    <h1 class="Prose-title"><?= __('sitekit-shop.lib.cart') ?></h1>
    <div id="shop-cart" data-shop-cart>
        <p class="text-muted"><?= __('sitekit-shop.lib.cart_loading') ?></p>
    </div>
</div>
