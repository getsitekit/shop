<?php
/**
 * 我的订单详情与退款申请。
 *
 * 变量：$order、$refunds、$canRequestRefund、$refundRequested、$refundError、
 *       $csrf、$orderUrl、$sections、$currentPath、$userHeader。
 */
$view->style('user-center', 'system/assets:css/user-center.css');
$money = static fn (int $cents): string => '¥'.number_format($cents / 100, 2);
$refundUrl = $view->url()->route('shop/user/orders/refund', ['id' => (int) $order['id']]);
?>
<div class="UserCenter">
    <?= $view->render('site/user-center/_nav.php', ['sections' => $sections, 'currentPath' => $currentPath, 'userHeader' => $userHeader]) ?>

    <div class="UserCenter-main">
<div class="Surface">
    <div class="Surface-header">
        <h1 class="Surface-title"><?= $this->escape(__('sitekit-shop.user_center.order')) ?> <?= $this->escape($order['order_no']) ?></h1>
    </div>
    <div class="Surface-body">
        <?php if ($refundRequested) : ?>
        <p class="Tag Tag--success"><?= $this->escape(__('sitekit-shop.user_center.refund_requested_success')) ?></p>
        <?php endif ?>
        <?php if ($refundError !== '') : ?>
        <p class="Tag Tag--danger"><?= $this->escape(__('sitekit-shop.user_center.refund_request_invalid')) ?></p>
        <?php endif ?>
        <?php if (!empty($reviewSubmitted)) : ?>
        <p class="Tag Tag--success"><?= $this->escape(__('sitekit-shop.user_center.review_submitted')) ?></p>
        <?php endif ?>
        <?php if (!empty($reviewError)) : ?>
        <p class="Tag Tag--danger"><?= $this->escape(__('sitekit-shop.user_center.review_invalid')) ?></p>
        <?php endif ?>
        <?php if (!empty($afterSaleSubmitted)) : ?>
        <p class="Tag Tag--success"><?= $this->escape(__('sitekit-shop.user_center.after_sale_submitted')) ?></p>
        <?php endif ?>
        <?php if (!empty($afterSaleError)) : ?>
        <p class="Tag Tag--danger"><?= $this->escape(__('sitekit-shop.user_center.after_sale_invalid')) ?></p>
        <?php endif ?>

        <dl class="Space">
            <dt><?= $this->escape(__('sitekit-shop.user_center.status')) ?></dt>
            <dd><?= $this->escape($order['status_label']) ?></dd>
            <dt><?= $this->escape(__('sitekit-shop.lib.total')) ?></dt>
            <dd><?= $this->escape($money((int) $order['total'])) ?></dd>
            <dt><?= $this->escape(__('sitekit-shop.lib.paid_amount')) ?></dt>
            <dd><?= $this->escape($money((int) $order['paid_amount'])) ?></dd>
            <dt><?= $this->escape(__('sitekit-shop.lib.refunds')) ?></dt>
            <dd><?= $this->escape($money((int) $order['refunded_amount'])) ?></dd>
        </dl>

        <?php if ((string) $order['tracking_no'] !== '') : ?>
        <p><?= $this->escape(__('sitekit-shop.lib.shipping_info')) ?>：<?= $this->escape($order['tracking_company']) ?> <?= $this->escape($order['tracking_no']) ?></p>
        <?php endif ?>

        <h2 class="Surface-title"><?= $this->escape(__('sitekit-shop.lib.order_items')) ?></h2>
        <table class="DataTable DataTable--striped DataTable--middle DataTable--width-100">
            <thead>
                <tr>
                    <th><?= $this->escape(__('sitekit-shop.lib.product')) ?></th>
                    <th><?= $this->escape(__('sitekit-shop.lib.price')) ?></th>
                    <th><?= $this->escape(__('sitekit-shop.lib.quantity')) ?></th>
                    <th><?= $this->escape(__('sitekit-shop.lib.amount')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($order['items'] as $item) : ?>
                <tr>
                    <td><?= $this->escape($item['product_title']) ?><?php if ((string) $item['sku_title'] !== '') : ?>（<?= $this->escape($item['sku_title']) ?>）<?php endif ?></td>
                    <td><?= $this->escape($money((int) $item['price'])) ?></td>
                    <td><?= (int) $item['quantity'] ?></td>
                    <td><?= $this->escape($money((int) $item['amount'])) ?></td>
                </tr>
                <?php endforeach ?>
            </tbody>
        </table>

        <p class="Space">
            <a class="Button Button--small" href="<?= $this->escape($orderUrl) ?>"><?= $this->escape(__('sitekit-shop.lib.order')) ?></a>
        </p>

        <?php if ($refunds !== []) : ?>
        <h2 class="Surface-title"><?= $this->escape(__('sitekit-shop.lib.refunds')) ?></h2>
        <table class="DataTable DataTable--striped DataTable--middle DataTable--width-100">
            <thead>
                <tr>
                    <th><?= $this->escape(__('sitekit-shop.user_center.refund_no')) ?></th>
                    <th><?= $this->escape(__('sitekit-shop.lib.refund_amount')) ?></th>
                    <th><?= $this->escape(__('sitekit-shop.lib.refund_reason')) ?></th>
                    <th><?= $this->escape(__('sitekit-shop.user_center.status')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($refunds as $refund) : ?>
                <tr>
                    <td><?= $this->escape($refund['refund_no']) ?></td>
                    <td><?= $this->escape($money((int) $refund['amount'])) ?></td>
                    <td><?= $this->escape($refund['reason']) ?></td>
                    <td><?= $this->escape($refund['status']) ?></td>
                </tr>
                <?php endforeach ?>
            </tbody>
        </table>
        <?php endif ?>

        <?php if ($canRequestRefund) : ?>
        <h2 class="Surface-title"><?= $this->escape(__('sitekit-shop.user_center.request_refund')) ?></h2>
        <p class="text-muted"><?= $this->escape(__('sitekit-shop.user_center.request_refund_hint')) ?></p>
        <form method="post" action="<?= $this->escape($refundUrl) ?>" class="Space">
            <input type="hidden" name="_csrf" value="<?= $this->escape($csrf) ?>">
            <label for="shop-refund-reason"><?= $this->escape(__('sitekit-shop.lib.refund_reason')) ?></label>
            <textarea id="shop-refund-reason" name="reason" rows="3" required></textarea>
            <button class="Button Button--primary" type="submit"><?= $this->escape(__('sitekit-shop.user_center.submit_refund')) ?></button>
        </form>
        <?php endif ?>

        <?php if ($invoice !== null) : ?>
        <h2 class="Surface-title"><?= $this->escape(__('sitekit-shop.lib.invoice')) ?></h2>
        <dl class="Space">
            <dt><?= $this->escape(__('sitekit-shop.lib.invoice_type_label')) ?></dt>
            <dd><?= $this->escape($invoice['type_label']) ?></dd>
            <dt><?= $this->escape(__('sitekit-shop.lib.invoice_title')) ?></dt>
            <dd><?= $this->escape($invoice['title']) ?></dd>
            <?php if ($invoice['tax_no'] !== '') : ?>
            <dt><?= $this->escape(__('sitekit-shop.lib.invoice_tax_no')) ?></dt>
            <dd><?= $this->escape($invoice['tax_no']) ?></dd>
            <?php endif ?>
            <dt><?= $this->escape(__('sitekit-shop.lib.invoice_email')) ?></dt>
            <dd><?= $this->escape($invoice['email']) ?></dd>
            <dt><?= $this->escape(__('sitekit-shop.lib.invoice_status_label')) ?></dt>
            <dd><?= $this->escape($invoice['status_label']) ?><?php if ($invoice['invoice_no'] !== '') : ?>（<?= $this->escape($invoice['invoice_no']) ?>）<?php endif ?></dd>
            <?php if ($invoice['note'] !== '') : ?>
            <dt><?= $this->escape(__('sitekit-shop.lib.note')) ?></dt>
            <dd><?= nl2br($this->escape($invoice['note'])) ?></dd>
            <?php endif ?>
        </dl>
        <?php endif ?>

        <?php if ($afterSales !== []) : ?>
        <h2 class="Surface-title"><?= $this->escape(__('sitekit-shop.lib.after_sales')) ?></h2>
        <table class="DataTable DataTable--striped DataTable--middle DataTable--width-100">
            <thead>
                <tr>
                    <th><?= $this->escape(__('sitekit-shop.lib.after_sale_ticket_no')) ?></th>
                    <th><?= $this->escape(__('sitekit-shop.lib.after_sale_type_label')) ?></th>
                    <th><?= $this->escape(__('sitekit-shop.user_center.status')) ?></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($afterSales as $ticket) : ?>
                <tr>
                    <td><?= $this->escape($ticket['ticket_no']) ?></td>
                    <td><?= $this->escape($ticket['type_label']) ?></td>
                    <td><?= $this->escape($ticket['status_label']) ?></td>
                    <td><a class="Button Button--small" href="<?= $this->escape($view->url()->route('shop/user/after-sales/detail', ['id' => (int) $ticket['id']])) ?>"><?= $this->escape(__('sitekit-shop.user_center.view')) ?></a></td>
                </tr>
                <?php endforeach ?>
            </tbody>
        </table>
        <?php endif ?>

        <?php if ($canReview) : ?>
        <h2 class="Surface-title"><?= $this->escape(__('sitekit-shop.lib.review_products')) ?></h2>
        <p class="text-muted"><?= $this->escape(__('sitekit-shop.user_center.review_hint')) ?></p>
        <?php foreach ($order['items'] as $item) : ?>
        <?php $review = $reviews[(int) $item['id']] ?? null ?>
        <div class="Space">
            <strong><?= $this->escape($item['product_title']) ?></strong>
            <?php if ($review !== null) : ?>
            <p class="text-muted">
                <?= str_repeat('★', (int) $review['rating']) . str_repeat('☆', max(0, 5 - (int) $review['rating'])) ?>
                · <?= $this->escape($review['status_label']) ?>
            </p>
            <?php if ($review['content'] !== '') : ?>
            <p><?= nl2br($this->escape($review['content'])) ?></p>
            <?php endif ?>
            <?php if ($review['reply'] !== '') : ?>
            <p class="text-muted"><?= $this->escape(__('sitekit-shop.lib.merchant_reply')) ?>：<?= nl2br($this->escape($review['reply'])) ?></p>
            <?php endif ?>
            <?php else : ?>
            <form method="post" action="<?= $this->escape($view->url()->route('shop/user/orders/review', ['id' => (int) $order['id']])) ?>">
                <input type="hidden" name="_csrf" value="<?= $this->escape($csrf) ?>">
                <input type="hidden" name="item_id" value="<?= (int) $item['id'] ?>">
                <select name="rating" class="Form-select">
                    <?php for ($star = 5; $star >= 1; $star--) : ?>
                    <option value="<?= $star ?>"><?= str_repeat('★', $star) ?></option>
                    <?php endfor ?>
                </select>
                <textarea name="content" rows="2" placeholder="<?= $this->escape(__('sitekit-shop.lib.review_content')) ?>"></textarea>
                <button class="Button Button--small Button--primary" type="submit"><?= $this->escape(__('sitekit-shop.user_center.submit_review')) ?></button>
            </form>
            <?php endif ?>
        </div>
        <?php endforeach ?>
        <?php endif ?>

        <?php if ($canApplyAfterSale) : ?>
        <h2 class="Surface-title"><?= $this->escape(__('sitekit-shop.user_center.apply_after_sale')) ?></h2>
        <p class="text-muted"><?= $this->escape(__('sitekit-shop.user_center.apply_after_sale_hint')) ?></p>
        <form method="post" action="<?= $this->escape($view->url()->route('shop/user/orders/after-sale', ['id' => (int) $order['id']])) ?>" class="Space">
            <input type="hidden" name="_csrf" value="<?= $this->escape($csrf) ?>">
            <label><?= $this->escape(__('sitekit-shop.lib.after_sale_type_label')) ?></label>
            <select name="type" class="Form-select">
                <?php foreach ($afterSaleTypes as $value => $labelKey) : ?>
                <option value="<?= $this->escape($value) ?>"><?= $this->escape(__($labelKey)) ?></option>
                <?php endforeach ?>
            </select>
            <label><?= $this->escape(__('sitekit-shop.lib.after_sale_item')) ?></label>
            <select name="order_item_id" class="Form-select">
                <option value="0"><?= $this->escape(__('sitekit-shop.lib.after_sale_whole_order')) ?></option>
                <?php foreach ($order['items'] as $item) : ?>
                <option value="<?= (int) $item['id'] ?>"><?= $this->escape($item['product_title']) ?></option>
                <?php endforeach ?>
            </select>
            <label><?= $this->escape(__('sitekit-shop.lib.after_sale_reason')) ?></label>
            <input type="text" name="reason" required>
            <label><?= $this->escape(__('sitekit-shop.lib.after_sale_description')) ?></label>
            <textarea name="description" rows="3"></textarea>
            <button class="Button Button--primary" type="submit"><?= $this->escape(__('sitekit-shop.user_center.submit_after_sale')) ?></button>
        </form>
        <?php endif ?>
    </div>
</div>
    </div>
</div>
