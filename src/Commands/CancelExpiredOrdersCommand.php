<?php

declare(strict_types=1);

namespace Sitekit\Shop\Commands;

use Sitekit\Contracts\Extension\ModuleConfigContract;
use Sitekit\SDK\Console\ConsoleCommand;
use Sitekit\SDK\Persistence\DatabaseConnection;
use Sitekit\Shop\Model\Order;
use Sitekit\Shop\Model\Payment;
use Sitekit\Shop\Model\ProductSku;
use Sitekit\Shop\Repository\OrderItemRepository;
use Sitekit\Shop\Repository\OrderRepository;
use Sitekit\Shop\Repository\PaymentRepository;
use Sitekit\Shop\Repository\SkuRepository;
use Sitekit\Shop\Service\OrderStateMachine;
use Sitekit\Shop\Service\StockService;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * 取消超时未支付订单并释放库存。
 *
 * 建议由系统 cron 每分钟执行：php sitekit shop:orders:cancel-expired
 */
final class CancelExpiredOrdersCommand extends ConsoleCommand
{
    /**
     * {@inheritdoc}
     */
    protected $name = 'shop:orders:cancel-expired';

    /**
     * {@inheritdoc}
     */
    protected $description = 'Cancels unpaid shop orders past the payment timeout and restores stock';

    /**
     * {@inheritdoc}
     */
    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $services = $this->services();
        $orders = $services->get(OrderRepository::class);
        $items = $services->get(OrderItemRepository::class);
        $skus = $services->get(SkuRepository::class);
        $payments = $services->get(PaymentRepository::class);
        $stock = $services->get(StockService::class);
        $state = $services->get(OrderStateMachine::class);
        $config = $services->get(ModuleConfigContract::class)->for('shop');
        $db = $services->get(DatabaseConnection::class);

        $minutes = max(1, (int) $config->get('checkout.payment_timeout', 30));
        $before = date('Y-m-d H:i:s', time() - $minutes * 60);
        $expired = $orders->expiredPending($before);
        $cancelled = 0;

        foreach ($expired as $order) {
            if ((int) $order->paid_amount > 0) {
                continue;
            }

            $db->beginTransaction();

            try {
                foreach ($items->findByOrder((int) $order->id) as $item) {
                    /** @var ProductSku|null $sku */
                    $sku = $skus->query()->where(['id' => (int) $item->sku_id])->related('product')->first();

                    if ($sku instanceof ProductSku) {
                        $stock->restore(
                            $sku,
                            (int) $item->quantity,
                            (int) $order->id,
                            __('sitekit-shop.lib.inventory_note_order_cancelled')
                        );
                    }
                }

                if ($payment = $payments->findPendingByOrder((int) $order->id)) {
                    $payment->status = Payment::STATUS_FAILED;
                    $payment->note = __('sitekit-shop.lib.order_cancelled_timeout');
                    $payments->save($payment);
                }

                $state->transition(
                    $order,
                    Order::STATUS_CANCELLED,
                    0,
                    __('sitekit-shop.lib.order_cancelled_timeout')
                );

                $db->commit();
                ++$cancelled;
            } catch (\Throwable $error) {
                if ($db->isTransactionActive()) {
                    $db->rollBack();
                }

                $this->error(sprintf('Order %s failed: %s', (string) $order->order_no, $error->getMessage()));
            }
        }

        $this->info(sprintf('Checked %d expired order(s), cancelled %d.', count($expired), $cancelled));

        return 0;
    }
}
