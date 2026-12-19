<?php

declare(strict_types=1);

namespace Sitekit\Shop\Repository;

use Sitekit\Shop\Model\ProductSku;

/**
 * SKU 仓储。
 *
 * @extends ShopRepository<ProductSku>
 */
final class SkuRepository extends ShopRepository
{
    #[\Override]
    protected function entityClass(): string
    {
        return ProductSku::class;
    }

    public function findByCode(string $code): ?ProductSku
    {
        /** @var ProductSku|null $sku */
        $sku = $this->query()->where(['sku_code' => $code])->first();

        return $sku;
    }

    /**
     * @return array<int, ProductSku>
     */
    public function findByProduct(int $productId): array
    {
        /** @var array<int, ProductSku> $skus */
        $skus = array_values($this->query()
            ->where(['product_id' => $productId])
            ->orderBy('priority', 'ASC')
            ->orderBy('id', 'ASC')
            ->get());

        return $skus;
    }

    /**
     * @return array<int, ProductSku>
     */
    public function findEnabledByProduct(int $productId): array
    {
        /** @var array<int, ProductSku> $skus */
        $skus = array_values($this->query()
            ->where(['product_id' => $productId, 'status' => ProductSku::STATUS_ENABLED])
            ->orderBy('priority', 'ASC')
            ->orderBy('id', 'ASC')
            ->get());

        return $skus;
    }
}
