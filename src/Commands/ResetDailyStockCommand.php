<?php

declare(strict_types=1);

namespace Sitekit\Shop\Commands;

use Sitekit\SDK\Console\ConsoleCommand;
use Sitekit\SDK\Persistence\DatabaseConnection;
use Sitekit\Shop\Service\StockService;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * 跨日恢复每日库存额度。
 *
 * 建议由系统 cron 每天凌晨执行：php sitekit shop:stock:reset-daily
 */
final class ResetDailyStockCommand extends ConsoleCommand
{
    /**
     * {@inheritdoc}
     */
    protected $name = 'shop:stock:reset-daily';

    /**
     * {@inheritdoc}
     */
    protected $description = 'Restores the daily stock quota of daily-stock SKUs for a new day';

    /**
     * {@inheritdoc}
     */
    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $services = $this->services();
        $stock = $services->get(StockService::class);
        $db = $services->get(DatabaseConnection::class);

        $db->beginTransaction();

        try {
            $count = $stock->resetDaily();
            $db->commit();
        } catch (\Throwable $error) {
            if ($db->isTransactionActive()) {
                $db->rollBack();
            }

            $this->error(sprintf('Daily stock reset failed: %s', $error->getMessage()));

            return 1;
        }

        $this->info(sprintf('Reset daily stock for %d SKU(s).', $count));

        return 0;
    }
}
