<?php
/**
 * 测试支付收银台。
 *
 * 变量：$order、$amount、$action、$back、$view。
 */
$esc = fn (mixed $value): string => $this->escape($value);
$view->style('shop', 'shop:css/shop.css');
?>
<div class="Shop Shop-page">
    <header class="Prose-header">
        <h1 class="Prose-title"><?= __('sitekit-shop.lib.test_payment') ?></h1>
        <p class="Prose-meta">
            <span class="Tag"><?= __('sitekit-shop.lib.test_mode') ?></span>
        </p>
    </header>

    <div class="Surface">
        <dl class="DescriptionList">
            <dt><?= __('sitekit-shop.lib.order') ?></dt>
            <dd><?= $esc($order->order_no) ?></dd>
            <dt><?= __('sitekit-shop.lib.payment_amount_due') ?></dt>
            <dd><strong>¥<?= number_format($amount / 100, 2) ?></strong></dd>
        </dl>

        <p class="text-muted"><?= __('sitekit-shop.lib.test_payment_hint') ?></p>

        <form method="post" action="<?= $esc($action) ?>">
            <button class="Button Button--primary" type="submit">
                <?= __('sitekit-shop.lib.test_payment_confirm') ?>
            </button>
        </form>
    </div>

    <p>
        <a class="Button" href="<?= $esc($back) ?>"><?= __('sitekit-shop.lib.back_to_order') ?></a>
    </p>
</div>
