<?php
/**
 * 售后工单详情与消息往来。
 *
 * 变量：$ticket、$messages、$canReply、$csrf、$messageSent、$sections、$currentPath、$userHeader。
 */
$view->style('user-center', 'system/assets:css/user-center.css');
$messageUrl = $view->url()->route('shop/user/after-sales/message', ['id' => (int) $ticket['id']]);
?>
<div class="UserCenter">
    <?= $view->render('site/user-center/_nav.php', ['sections' => $sections, 'currentPath' => $currentPath, 'userHeader' => $userHeader]) ?>

    <div class="UserCenter-main">
<div class="Surface">
    <div class="Surface-header">
        <h1 class="Surface-title"><?= $this->escape(__('sitekit-shop.user_center.after_sale')) ?> <?= $this->escape($ticket['ticket_no']) ?></h1>
    </div>
    <div class="Surface-body">
        <?php if ($messageSent) : ?>
        <p class="Tag Tag--success"><?= $this->escape(__('sitekit-shop.user_center.message_sent')) ?></p>
        <?php endif ?>

        <dl class="Space">
            <dt><?= $this->escape(__('sitekit-shop.lib.order_no')) ?></dt>
            <dd><?= $this->escape($ticket['order_no']) ?></dd>
            <dt><?= $this->escape(__('sitekit-shop.lib.after_sale_type_label')) ?></dt>
            <dd><?= $this->escape($ticket['type_label']) ?></dd>
            <dt><?= $this->escape(__('sitekit-shop.user_center.status')) ?></dt>
            <dd><?= $this->escape($ticket['status_label']) ?></dd>
            <dt><?= $this->escape(__('sitekit-shop.lib.after_sale_reason')) ?></dt>
            <dd><?= $this->escape($ticket['reason']) ?></dd>
            <?php if ($ticket['description'] !== '') : ?>
            <dt><?= $this->escape(__('sitekit-shop.lib.after_sale_description')) ?></dt>
            <dd><?= nl2br($this->escape($ticket['description'])) ?></dd>
            <?php endif ?>
            <?php if ($ticket['resolution'] !== '') : ?>
            <dt><?= $this->escape(__('sitekit-shop.lib.after_sale_resolution')) ?></dt>
            <dd><?= nl2br($this->escape($ticket['resolution'])) ?></dd>
            <?php endif ?>
        </dl>

        <h2 class="Surface-title"><?= $this->escape(__('sitekit-shop.lib.after_sale_messages')) ?></h2>
        <?php if ($messages === []) : ?>
        <p class="text-muted"><?= $this->escape(__('sitekit-shop.user_center.no_messages')) ?></p>
        <?php else : ?>
        <ul class="list-plain">
            <?php foreach ($messages as $message) : ?>
            <li class="Space--bottom-sm">
                <div class="text-muted">
                    <?= $this->escape($message['from_admin'] ? __('sitekit-shop.lib.after_sale_from_admin') : __('sitekit-shop.lib.after_sale_from_customer')) ?>
                    <?php if ($message['created'] !== null) : ?>
                    · <?= date('Y-m-d H:i', strtotime((string) $message['created'])) ?>
                    <?php endif ?>
                </div>
                <div><?= nl2br($this->escape($message['content'])) ?></div>
            </li>
            <?php endforeach ?>
        </ul>
        <?php endif ?>

        <?php if ($canReply) : ?>
        <h2 class="Surface-title"><?= $this->escape(__('sitekit-shop.user_center.reply_after_sale')) ?></h2>
        <form method="post" action="<?= $this->escape($messageUrl) ?>" class="Space">
            <input type="hidden" name="_csrf" value="<?= $this->escape($csrf) ?>">
            <textarea name="content" rows="3" required></textarea>
            <button class="Button Button--primary" type="submit"><?= $this->escape(__('sitekit-shop.user_center.send_message')) ?></button>
        </form>
        <?php endif ?>

        <p class="Space">
            <a class="Button Button--small" href="<?= $this->escape($view->url()->route('shop/user/after-sales')) ?>"><?= $this->escape(__('sitekit-shop.user_center.back_to_after_sales')) ?></a>
        </p>
    </div>
</div>
    </div>
</div>
