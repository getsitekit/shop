<?php
/**
 * 打印拣货单 / 发货单。
 *
 * 变量：$order、$snapshot、$view。
 */
$esc = fn (mixed $value): string => $this->escape($value);
$money = static fn (int $cents): string => '¥'.number_format($cents / 100, 2);
$created = $snapshot['created'] ? date('Y-m-d H:i', strtotime((string) $snapshot['created'])) : '';

$view->script('shop-print', 'shop:js/print.js', 'sitekit');
?>
<style>
    @media print {
        .Sidebar, .Header, .toolbar, .Button, nav { display: none !important; }
        body { background: #fff; }
        .Surface { border: 0; box-shadow: none; }
    }
</style>

<div class="container" style="max-width: 900px;">

    <p>
        <button class="Button Button--primary" type="button" data-print><?= __('sitekit-shop.lib.print') ?></button>
    </p>

    <header class="Prose-header">
        <h1 class="Prose-title"><?= __('sitekit-shop.lib.picking_slip') ?></h1>
        <p class="Prose-meta">
            <?= $esc($snapshot['order_no']) ?>
            <?php if ($created !== '') : ?>
            <span class="Space--start-sm"><?= $esc($created) ?></span>
            <?php endif ?>
            <span class="Space--start-sm"><?= $esc($snapshot['status_label']) ?></span>
        </p>
    </header>

    <div class="Surface">
        <h2 class="Surface-title"><?= __('sitekit-shop.lib.order_contact') ?></h2>
        <dl class="DescriptionList">
            <dt><?= __('sitekit-shop.lib.contact_name') ?></dt>
            <dd><?= $esc($snapshot['contact_name']) ?></dd>
            <dt><?= __('sitekit-shop.lib.contact_phone') ?></dt>
            <dd><?= $esc($snapshot['contact_phone']) ?></dd>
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
            <?php if ($snapshot['tracking_no'] !== '') : ?>
            <dt><?= __('sitekit-shop.lib.tracking_no') ?></dt>
            <dd><?= $esc($snapshot['tracking_company']) ?> <?= $esc($snapshot['tracking_no']) ?></dd>
            <?php endif ?>
        </dl>
        <?php if ($snapshot['customer_note'] !== '') : ?>
        <p class="text-muted"><?= __('sitekit-shop.lib.customer_note') ?>：<?= nl2br($esc($snapshot['customer_note'])) ?></p>
        <?php endif ?>
    </div>

    <div class="Surface">
        <h2 class="Surface-title"><?= __('sitekit-shop.lib.order_items') ?></h2>
        <div class="scroll">
            <table class="DataTable DataTable--middle">
                <thead>
                    <tr>
                        <th><?= __('sitekit-shop.lib.product') ?></th>
                        <th class="DataTable--width-100"><?= __('sitekit-shop.lib.quantity') ?></th>
                        <th class="DataTable--width-100"><?= __('sitekit-shop.lib.amount') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($snapshot['items'] as $item) : ?>
                    <tr>
                        <td>
                            <?= $esc($item['product_title']) ?>
                            <div class="text-muted"><?= $esc($item['sku_title'] ?: $item['sku_code']) ?></div>
                        </td>
                        <td><?= (int) $item['quantity'] ?> <?= __('sitekit-shop.lib.unit.'.$item['unit']) ?></td>
                        <td><?= $money((int) $item['amount']) ?></td>
                    </tr>
                    <?php endforeach ?>
                </tbody>
                <tfoot>
                    <tr>
                        <th colspan="2" class="text-right"><?= __('sitekit-shop.lib.total') ?></th>
                        <th><?= $money((int) $snapshot['total']) ?></th>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

</div>
