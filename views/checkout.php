<?php
/**
 * 结算页面：表单与金额摘要由 shop/js/checkout.js 渲染。
 *
 * 变量：$checkout、$view。
 */
?>
<?php $view->style('shop', 'shop:css/shop.css') ?>
<?php $view->script('shop-checkout', 'shop:js/checkout.js', 'sitekit') ?>

<div class="Shop Shop-page Shop-page--wide">
    <h1 class="Prose-title"><?= __('sitekit-shop.lib.checkout') ?></h1>
    <div id="shop-checkout">
        <?php if (!empty($checkout['empty'])) : ?>
        <p class="text-muted"><?= __('sitekit-shop.lib.cart_empty') ?></p>
        <a class="Button Button--primary" href="<?= $view->route('shop') ?>"><?= __('sitekit-shop.lib.continue_shopping') ?></a>
        <?php else : ?>
        <p class="text-muted"><?= __('sitekit-shop.lib.checkout_loading') ?></p>
        <?php endif ?>
    </div>
</div>
