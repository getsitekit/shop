<?php
/**
 * 支付页：订单应收、线下收款信息与凭证上传。
 *
 * 变量：$payment、$view。
 */
?>
<?php $view->style('shop', 'shop:css/shop.css') ?>
<?php $view->script('shop-payment', 'shop:js/payment.js', 'sitekit') ?>

<div class="Shop Shop-page">
    <h1 class="Prose-title">
        <?= __('sitekit-shop.lib.payment') ?> <?= $this->escape($payment['order']['order_no']) ?>
    </h1>
    <div id="shop-payment">
        <p class="text-muted"><?= __('sitekit-shop.lib.payment_loading') ?></p>
    </div>
</div>
