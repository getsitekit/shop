<?php
/**
 * 后台报表：经营概览。
 *
 * 变量：$stats、$view。
 */
$money = static fn (int $cents): string => '¥'.number_format($cents / 100, 2);

$groups = [
    [
        'label' => __('sitekit-shop.lib.dashboard.today'),
        'accent' => '#2b7de9',
        'cards' => [
            ['label' => __('sitekit-shop.lib.dashboard.today_orders'), 'value' => (string) $stats['today_orders']],
            ['label' => __('sitekit-shop.lib.dashboard.today_sales'), 'value' => $money((int) $stats['today_sales'])],
        ],
    ],
    [
        'label' => __('sitekit-shop.lib.dashboard.todo'),
        'accent' => '#e6a23c',
        'cards' => [
            ['label' => __('sitekit-shop.lib.dashboard.pending_payment'), 'value' => (string) $stats['pending_payment']],
            ['label' => __('sitekit-shop.lib.dashboard.outstanding'), 'value' => $money((int) $stats['outstanding'])],
            ['label' => __('sitekit-shop.lib.dashboard.pending_shipment'), 'value' => (string) $stats['pending_shipment']],
            ['label' => __('sitekit-shop.lib.dashboard.refund_pending'), 'value' => (string) $stats['refund_pending']],
        ],
    ],
    [
        'label' => __('sitekit-shop.lib.dashboard.total'),
        'accent' => '#67c23a',
        'cards' => [
            ['label' => __('sitekit-shop.lib.dashboard.total_orders'), 'value' => (string) $stats['total_orders']],
            ['label' => __('sitekit-shop.lib.dashboard.total_sales'), 'value' => $money((int) $stats['total_sales'])],
            ['label' => __('sitekit-shop.lib.dashboard.refunded_total'), 'value' => $money((int) $stats['refunded_total'])],
        ],
    ],
];
?>
<div class="container shop-report">

    <header class="Prose-header">
        <h1 class="Prose-title"><?= __('sitekit-shop.lib.reports') ?></h1>
        <p class="Prose-meta"><?= date('Y-m-d') ?></p>
    </header>

    <?php foreach ($groups as $group) : ?>
    <section class="shop-report-group">
        <h2 class="shop-report-group__title"><?= $group['label'] ?></h2>
        <div class="shop-report-grid">
            <?php foreach ($group['cards'] as $card) : ?>
            <div class="Surface shop-report-card" style="--shop-report-accent: <?= $group['accent'] ?>;">
                <div class="shop-report-card__label"><?= $card['label'] ?></div>
                <div class="shop-report-card__value"><?= $card['value'] ?></div>
            </div>
            <?php endforeach ?>
        </div>
    </section>
    <?php endforeach ?>

    <div class="shop-report-actions">
        <a class="Button" href="<?= $view->url()->get('admin/shop/order') ?>"><?= __('sitekit-shop.lib.orders') ?></a>
        <a class="Button Button--primary" href="<?= $view->url()->get('admin/shop/report/export') ?>"><?= __('sitekit-shop.lib.export_orders') ?></a>
    </div>

</div>

<style>
    .shop-report { max-width: 1200px; }
    .shop-report-group + .shop-report-group { margin-top: 28px; }
    .shop-report-group__title {
        margin: 0 0 12px;
        font-size: 12px;
        font-weight: 600;
        letter-spacing: .08em;
        text-transform: uppercase;
        opacity: .6;
    }
    .shop-report-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
        gap: 16px;
    }
    .shop-report-card {
        position: relative;
        padding: 18px 20px 18px 24px;
        border-radius: 10px;
        overflow: hidden;
        transition: transform .15s ease, box-shadow .15s ease;
    }
    .shop-report-card::before {
        content: '';
        position: absolute;
        left: 0;
        top: 14px;
        bottom: 14px;
        width: 3px;
        border-radius: 0 3px 3px 0;
        background: var(--shop-report-accent, #2b7de9);
    }
    .shop-report-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 20px rgba(0, 0, 0, .08);
    }
    .shop-report-card__label { font-size: 13px; opacity: .65; }
    .shop-report-card__value {
        margin-top: 10px;
        font-size: 26px;
        font-weight: 700;
        line-height: 1.1;
        font-variant-numeric: tabular-nums;
    }
    .shop-report-actions { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 28px; }
    @media (max-width: 640px) {
        .shop-report-card__value { font-size: 22px; }
    }
</style>
