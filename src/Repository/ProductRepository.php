<?php

declare(strict_types=1);

namespace Sitekit\Shop\Repository;

use Sitekit\Shop\Model\Product;

/**
 * 商品仓储。
 *
 * @extends ShopRepository<Product>
 */
final class ProductRepository extends ShopRepository
{
    #[\Override]
    protected function entityClass(): string
    {
        return Product::class;
    }

    public function findBySlug(string $slug): ?Product
    {
        /** @var Product|null $product */
        $product = $this->query()->where(['slug' => $slug])->first();

        return $product;
    }

    /**
     * @return array<int, Product>
     */
    public function findPublished(int $limit = 20, int $offset = 0): array
    {
        /** @var array<int, Product> $products */
        $products = array_values($this->query()
            ->where(['status' => Product::STATUS_PUBLISHED])
            ->orderBy('priority', 'ASC')
            ->orderBy('id', 'DESC')
            ->limit($limit)
            ->offset($offset)
            ->get());

        return $products;
    }

    public function countPublished(): int
    {
        return $this->query()->where(['status' => Product::STATUS_PUBLISHED])->count();
    }
}
