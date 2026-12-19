<?php
/**
 * 我的售后工单列表。
 *
 * 变量：$tickets、$total、$page、$pages、$created、$sections、$currentPath、$userHeader。
 */
$view->style('user-center', 'system/assets:css/user-center.css');
$listUrl = $view->url()->route('shop/user/after-sales');
?>
<div class="UserCenter">
    <?= $view->render('site/user-center/_nav.php', ['sections' => $sections, 'currentPath' => $currentPath, 'userHeader' => $userHeader]) ?>

    <div class="UserCenter-main">
<div class="Surface">
    <div class="Surface-header">
        <h1 class="Surface-title"><?= $this->escape(__('sitekit-shop.user_center.after_sales')) ?></h1>
    </div>
    <div class="Surface-body">
        <?php if ($created) : ?>
        <p class="Tag Tag--success"><?= $this->escape(__('sitekit-shop.user_center.after_sale_created')) ?></p>
        <?php endif ?>
        <?php if ($tickets === []) : ?>
        <p class="text-muted"><?= $this->escape(__('sitekit-shop.user_center.no_after_sales')) ?></p>
        <?php else : ?>
        <table class="DataTable DataTable--striped DataTable--middle DataTable--width-100">
            <thead>
                <tr>
                    <th><?= $this->escape(__('sitekit-shop.lib.after_sale_ticket_no')) ?></th>
                    <th><?= $this->escape(__('sitekit-shop.lib.order_no')) ?></th>
                    <th><?= $this->escape(__('sitekit-shop.lib.after_sale_type_label')) ?></th>
                    <th><?= $this->escape(__('sitekit-shop.user_center.status')) ?></th>
                    <th><?= $this->escape(__('sitekit-shop.user_center.date')) ?></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($tickets as $ticket) : ?>
                <tr>
                    <td><?= $this->escape($ticket['ticket_no']) ?></td>
                    <td><?= $this->escape($ticket['order_no']) ?></td>
                    <td><?= $this->escape($ticket['type']) ?></td>
                    <td><?= $this->escape($ticket['status']) ?></td>
                    <td><?= $this->escape($ticket['date']) ?></td>
                    <td><a class="Button Button--small" href="<?= $this->escape($ticket['url']) ?>"><?= $this->escape(__('sitekit-shop.user_center.view')) ?></a></td>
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
