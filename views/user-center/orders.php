<?php
/**
 * 我的订单列表。
 *
 * 变量：$orders、$total、$page、$pages、$sections、$currentPath、$userHeader。
 */
$view->style('user-center', 'system/assets:css/user-center.css');
$listUrl = $view->url()->route('shop/user/orders');
$money = static fn (int $cents): string => '¥'.number_format($cents / 100, 2);
?>
<div class="UserCenter">
    <?= $view->render('site/user-center/_nav.php', ['sections' => $sections, 'currentPath' => $currentPath, 'userHeader' => $userHeader]) ?>

    <div class="UserCenter-main">
<div class="Surface">
    <div class="Surface-header">
        <h1 class="Surface-title"><?= $this->escape(__('sitekit-shop.user_center.my_orders')) ?></h1>
    </div>
    <div class="Surface-body">
        <?php if ($orders === []) : ?>
        <p class="text-muted"><?= $this->escape(__('sitekit-shop.user_center.no_orders')) ?></p>
        <?php else : ?>
        <table class="DataTable DataTable--striped DataTable--middle DataTable--width-100">
            <thead>
                <tr>
                    <th><?= $this->escape(__('sitekit-shop.lib.order_no')) ?></th>
                    <th><?= $this->escape(__('sitekit-shop.user_center.status')) ?></th>
                    <th><?= $this->escape(__('sitekit-shop.lib.total')) ?></th>
                    <th><?= $this->escape(__('sitekit-shop.user_center.date')) ?></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($orders as $order) : ?>
                <tr>
                    <td><?= $this->escape($order['order_no']) ?></td>
                    <td><?= $this->escape($order['status']) ?></td>
                    <td><?= $this->escape($money((int) $order['total'])) ?></td>
                    <td><?= $this->escape($order['date']) ?></td>
                    <td>
                        <a class="Button Button--small" href="<?= $this->escape($order['url']) ?>"><?= $this->escape(__('sitekit-shop.user_center.view')) ?></a>
                    </td>
                </tr>
                <?php endforeach ?>
            </tbody>
        </table>

        <?php if ($pages > 1) : ?>
        <div class="Pager Space--top">
            <?php for ($i = 1; $i <= $pages; $i++) : ?>
            <a class="Button Button--small<?= $i === $page ? ' Button--primary' : '' ?>" href="<?= $this->escape($listUrl) ?>?page=<?= $i ?>"><?= $i ?></a>
            <?php endfor ?>
        </div>
        <?php endif ?>
        <?php endif ?>
    </div>
</div>
    </div>
</div>
