<?php

declare(strict_types=1);

namespace Sitekit\Shop\Repository;

use Sitekit\Shop\Model\AfterSaleMessage;

/**
 * 售后工单消息仓储。
 *
 * @extends ShopRepository<AfterSaleMessage>
 */
final class AfterSaleMessageRepository extends ShopRepository
{
    #[\Override]
    protected function entityClass(): string
    {
        return AfterSaleMessage::class;
    }

    /**
     * @return array<int, AfterSaleMessage>
     */
    public function findByTicket(int $afterSaleId): array
    {
        /** @var array<int, AfterSaleMessage> $messages */
        $messages = array_values($this->query()
            ->where(['after_sale_id' => $afterSaleId])
            ->orderBy('id', 'ASC')
            ->get());

        return $messages;
    }
}
