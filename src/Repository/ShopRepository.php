<?php

declare(strict_types=1);

namespace Sitekit\Shop\Repository;

use Sitekit\SDK\Persistence\Repository;

/**
 * 商店仓储基类：统一补齐时间戳。
 *
 * @template T of object
 * @extends Repository<T>
 */
abstract class ShopRepository extends Repository
{
    /**
     * 新建实体时补齐 created / modified。
     *
     * @param  array<string, mixed> $data
     * @return array<string, mixed>
     */
    #[\Override]
    public function create(array $data = []): object
    {
        $fields = $this->fields();
        $now = new \DateTime();

        if (isset($fields['created']) && !array_key_exists('created', $data)) {
            $data['created'] = $now;
        }

        if (isset($fields['modified']) && !array_key_exists('modified', $data)) {
            $data['modified'] = $now;
        }

        return parent::create($data);
    }

    /**
     * 保存实体时刷新 modified。
     *
     * @param array<string, mixed> $data
     */
    #[\Override]
    public function save(object $entity, array $data = []): void
    {
        if (isset($this->fields()['modified'])) {
            $entity->modified = new \DateTime();
        }

        parent::save($entity, $data);
    }

    /**
     * @return array<string, mixed>
     */
    protected function fields(): array
    {
        return $this->manager->getMetadata($this->entityClass())->fields;
    }
}
