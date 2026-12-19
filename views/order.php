<?php
/**
 * 订单详情（凭查询 token 访问）。
 *
 * 变量：$order、$snapshot、$view。
 */
$esc = fn (mixed $value): string => $this->escape($value);
$money = static fn (int $cents): string => '¥'.number_format($cents / 100, 2);
$created = $snapshot['created'] ? date('Y-m-d H:i', strtotime((string) $snapshot['created'])) : '';
$view->style('shop', 'shop:css/shop.css');
?>
<div class="Shop Shop-page">

    <header class="Prose-header">
        <h1 class="Prose-title"><?= __('sitekit-shop.lib.order') ?> <?= $esc($snapshot['order_no']) ?></h1>
        <p class="Prose-meta">
            <span class="Tag"><?= $esc($snapshot['status_label']) ?></span>
            <?php if ($created !== '') : ?>
            <span class="Space--start-sm"><?= $esc($created) ?></span>
            <?php endif ?>
        </p>
    </header>

    <?php if ($snapshot['status'] === 'pending_payment' && $snapshot['payment_method'] !== 'cod') : ?>
    <p>
        <a class="Button Button--primary" href="<?= $view->route('shop/payment', ['token' => $order->query_token]) ?>">
            <?= __('sitekit-shop.lib.go_to_payment') ?>
        </a>
    </p>
    <?php endif ?>

    <div class="Surface">
        <h2 class="Surface-title"><?= __('sitekit-shop.lib.order_items') ?></h2>
        <div class="scroll">
            <table class="DataTable DataTable--middle">
                <thead>
                    <tr>
                        <th><?= __('sitekit-shop.lib.product') ?></th>
                        <th class="DataTable--width-100"><?= __('sitekit-shop.lib.price') ?></th>
                        <th class="DataTable--width-100"><?= __('sitekit-shop.lib.quantity') ?></th>
                        <th class="DataTable--width-100"><?= __('sitekit-shop.lib.amount') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($snapshot['items'] as $item) : ?>
                    <tr>
                        <td>
                            <?= $esc($item['product_title']) ?>
                            <div class="text-muted">
                                <?= $esc($item['sku_title'] ?: $item['sku_code']) ?>
                                <?php if (!empty($snapshot['weight_visible']) && (int) $item['weight'] > 0) : ?>
                                · <?= (int) $item['weight'] ?>g
                                <?php endif ?>
                            </div>
                        </td>
                        <td><?= $money((int) $item['price']) ?></td>
                        <td><?= (int) $item['quantity'] ?></td>
                        <td><?= $money((int) $item['amount']) ?></td>
                    </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        </div>

        <dl class="DescriptionList Space">
            <dt><?= __('sitekit-shop.lib.subtotal') ?></dt>
            <dd><?= $money((int) $snapshot['subtotal']) ?></dd>
            <dt><?= __('sitekit-shop.lib.shipping_fee') ?></dt>
            <dd><?= $money((int) $snapshot['shipping_fee']) ?></dd>
            <?php if ((int) $snapshot['discount'] > 0) : ?>
            <dt><?= __('sitekit-shop.lib.discount') ?></dt>
            <dd>-<?= $money((int) $snapshot['discount']) ?></dd>
            <?php endif ?>
            <?php if ((int) $snapshot['adjustment'] !== 0) : ?>
            <dt><?= __('sitekit-shop.lib.adjustment') ?></dt>
            <dd><?= $money((int) $snapshot['adjustment']) ?></dd>
            <?php endif ?>
            <dt><strong><?= __('sitekit-shop.lib.total') ?></strong></dt>
            <dd><strong><?= $money((int) $snapshot['total']) ?></strong></dd>
            <?php if ((int) $snapshot['paid_amount'] > 0) : ?>
            <dt><?= __('sitekit-shop.lib.paid_amount') ?></dt>
            <dd><?= $money((int) $snapshot['paid_amount']) ?></dd>
            <?php endif ?>
            <?php if ((int) $snapshot['paid_amount'] < (int) $snapshot['total']) : ?>
            <dt><?= __('sitekit-shop.lib.payment_amount_due') ?></dt>
            <dd><?= $money((int) $snapshot['total'] - (int) $snapshot['paid_amount']) ?></dd>
            <?php endif ?>
        </dl>
    </div>

    <div class="Surface">
        <h2 class="Surface-title"><?= __('sitekit-shop.lib.order_contact') ?></h2>
        <dl class="DescriptionList">
            <dt><?= __('sitekit-shop.lib.contact_name') ?></dt>
            <dd><?= $esc($snapshot['contact_name']) ?></dd>
            <dt><?= __('sitekit-shop.lib.contact_phone') ?></dt>
            <dd><?= $esc($snapshot['contact_phone']) ?></dd>
            <?php if ($snapshot['contact_email'] !== '') : ?>
            <dt><?= __('sitekit-shop.lib.contact_email') ?></dt>
            <dd><?= $esc($snapshot['contact_email']) ?></dd>
            <?php endif ?>
            <?php if ($snapshot['shipping_address'] !== '') : ?>
            <dt><?= __('sitekit-shop.lib.shipping_address') ?></dt>
            <dd><?= nl2br($esc($snapshot['shipping_address'])) ?></dd>
            <?php endif ?>
            <dt><?= __('sitekit-shop.lib.delivery_method_label') ?></dt>
            <dd><?= __('sitekit-shop.lib.delivery_method.'.$snapshot['delivery_method']) ?></dd>
            <?php if ($snapshot['delivery_date'] !== '') : ?>
            <dt><?= __('sitekit-shop.lib.delivery_date') ?></dt>
            <dd><?= $esc($snapshot['delivery_date']) ?><?= $snapshot['delivery_slot'] !== '' ? ' '.$esc($snapshot['delivery_slot']) : '' ?></dd>
            <?php endif ?>
            <dt><?= __('sitekit-shop.lib.payment_method_label') ?></dt>
            <dd><?= __('sitekit-shop.lib.payment_method.'.$snapshot['payment_method']) ?></dd>
            <?php if ($snapshot['customer_note'] !== '') : ?>
            <dt><?= __('sitekit-shop.lib.customer_note') ?></dt>
            <dd><?= nl2br($esc($snapshot['customer_note'])) ?></dd>
            <?php endif ?>
        </dl>
    </div>

    <?php if ($snapshot['tracking_no'] !== '') : ?>
    <div class="Surface">
        <h2 class="Surface-title"><?= __('sitekit-shop.lib.shipping_info') ?></h2>
        <dl class="DescriptionList">
            <dt><?= __('sitekit-shop.lib.tracking_company') ?></dt>
            <dd><?= $esc($snapshot['tracking_company']) ?></dd>
            <dt><?= __('sitekit-shop.lib.tracking_no') ?></dt>
            <dd><?= $esc($snapshot['tracking_no']) ?></dd>
        </dl>
    </div>
    <?php endif ?>

    <?php if ($snapshot['events'] !== []) : ?>
    <div class="Surface">
        <h2 class="Surface-title"><?= __('sitekit-shop.lib.order_timeline') ?></h2>
        <ul class="list-plain">
            <?php foreach ($snapshot['events'] as $event) : ?>
            <li>
                <span class="text-muted"><?= $event['created'] ? date('Y-m-d H:i', strtotime((string) $event['created'])) : '' ?></span>
                <?= $esc($event['message']) ?>
            </li>
            <?php endforeach ?>
        </ul>
    </div>
    <?php endif ?>

</div>
