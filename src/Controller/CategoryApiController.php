<?php

declare(strict_types=1);

namespace Sitekit\Shop\Controller;

use Sitekit\Contracts\Http\AbortContract;
use Sitekit\Contracts\Http\Attribute\Request;
use Sitekit\Contracts\Http\Attribute\Route;
use Sitekit\Contracts\Sanitizer\SanitizerManagerContract;
use Sitekit\Contracts\Taxonomy\TaxonomyManagerContract;
use Sitekit\Contracts\Taxonomy\TermContract;
use Sitekit\Contracts\Taxonomy\TermRepositoryContract;
use Sitekit\Contracts\User\AccessRule;

/**
 * 商品分类接口：复用核心分类法 `product_category`。
 */
#[Route('/api/shop/category', name: 'shop/api/category')]
#[AccessRule('shop.categories.manage')]
class CategoryApiController
{
    private const string TAXONOMY = 'product_category';

    public function __construct(
        private readonly TaxonomyManagerContract $taxonomy,
        private readonly TermRepositoryContract $terms,
        private readonly SanitizerManagerContract $sanitizer,
        private readonly AbortContract $abort
    ) {
    }

    /**
     * @param string $search
     * @return array<int, TermContract>
     */
    #[Route('/', methods: 'GET')]
    #[Request(['search' => 'string'])]
    public function indexAction($search = '')
    {
        $this->definition();

        return $this->taxonomy->getTerms(self::TAXONOMY, (string) $search);
    }

    /**
     * @param array<string, mixed> $data
     * @param int $id
     * @return array<string, mixed>
     */
    #[Route('/', methods: 'POST')]
    #[Route('/{id}', methods: 'POST', requirements: ['id' => '\d+'])]
    #[Request(['term' => 'array', 'id' => 'int'])]
    public function saveAction($data, $id = 0)
    {
        $this->definition();

        if (!$id || !$term = $this->terms->find($id)) {
            if ($id) {
                $this->abort->abort(404, __('sitekit-shop.lib.category_not_found'));
            }

            $term = $this->terms->create(['taxonomy' => self::TAXONOMY]);
        }

        if ($term->getTaxonomy() !== self::TAXONOMY) {
            $this->abort->abort(400, __('sitekit-shop.lib.category_not_found'));
        }

        if (!$title = trim((string) ($data['title'] ?? ''))) {
            $this->abort->abort(400, __('core.lib.title_cannot_be_blank'));
        }

        if (!$slug = $this->sanitizer->apply($data['slug'] ?? $title, 'slugify')) {
            $this->abort->abort(400, __('core.lib.invalid_slug'));
        }

        $base = $slug;
        $i = 2;

        while ($this->terms->slugExists(self::TAXONOMY, $slug, (int) ($term->getId() ?: 0))) {
            $slug = $base.'-'.$i++;
        }

        $parentId = (int) ($data['parent_id'] ?? 0);

        if ($parentId) {
            $this->parentTerm($parentId, (int) $term->getId());
        }

        $this->terms->save($term, [
            'title' => $title,
            'slug' => $slug,
            'description' => trim((string) ($data['description'] ?? '')),
            'parent_id' => $parentId,
            'position' => (int) ($data['position'] ?? 0),
        ]);

        return ['message' => 'success', 'term' => $term];
    }

    /**
     * @param int $id
     * @return array<string, string>
     */
    #[Route('/{id}', methods: 'DELETE', requirements: ['id' => '\d+'])]
    #[Request(['id' => 'int'])]
    public function deleteAction($id)
    {
        if ($term = $this->terms->find($id)) {
            if ($term->getTaxonomy() !== self::TAXONOMY) {
                $this->abort->abort(404, __('sitekit-shop.lib.category_not_found'));
            }

            if ($this->terms->hasChildren((int) $id)) {
                $this->abort->abort(400, __('sitekit-shop.lib.category_has_children'));
            }

            $this->terms->delete((int) $id);
        }

        return ['message' => 'success'];
    }

    /**
     * @param array<int, int|string> $ids
     * @return array<string, string>
     */
    #[Route('/bulk', methods: 'DELETE')]
    #[Request(['ids' => 'array'])]
    public function bulkDeleteAction($ids = [])
    {
        foreach (array_filter($ids) as $id) {
            $this->deleteAction((int) $id);
        }

        return ['message' => 'success'];
    }

    /**
     * @param array<int, array<string, mixed>> $nodes
     * @return array<string, string>
     */
    #[Route('/order', methods: 'POST')]
    #[Request(['nodes' => 'array'])]
    public function orderAction($nodes = [])
    {
        $this->definition();
        $items = [];

        foreach ($nodes as $data) {
            if (!$term = $this->terms->find((int) ($data['id'] ?? 0))) {
                continue;
            }

            if ($term->getTaxonomy() !== self::TAXONOMY) {
                continue;
            }

            $parentId = (int) ($data['parent_id'] ?? 0);

            if ($parentId) {
                $this->parentTerm($parentId, (int) $term->getId());
            }

            $items[] = [$term, $parentId, (int) ($data['order'] ?? 0)];
        }

        foreach ($items as [$term, $parentId, $position]) {
            $this->terms->save($term, [
                'parent_id' => $parentId,
                'position' => $position,
            ]);
        }

        return ['message' => 'success'];
    }

    /**
     * 校验上级分类：同一词表、非自身、不构成环。
     */
    protected function parentTerm(int $parentId, int $termId): TermContract
    {
        if ($parentId === $termId) {
            $this->abort->abort(400, __('sitekit-shop.lib.category_cannot_be_own_parent'));
        }

        $parent = $this->terms->find($parentId);

        if (!$parent || $parent->getTaxonomy() !== self::TAXONOMY) {
            $this->abort->abort(400, __('sitekit-shop.lib.invalid_parent_category'));
        }

        $visited = [];
        $current = $parent;

        while ($current->getParentId()) {
            if ($current->getParentId() === $termId) {
                $this->abort->abort(400, __('sitekit-shop.lib.category_parent_creates_loop'));
            }

            if (isset($visited[(int) $current->getId()])) {
                break;
            }

            $visited[(int) $current->getId()] = true;

            if (!$current = $this->terms->find($current->getParentId())) {
                break;
            }
        }

        return $parent;
    }

    /**
     * @return array<string, mixed>
     */
    protected function definition(): array
    {
        if (!$definition = $this->taxonomy->get(self::TAXONOMY)) {
            $this->abort->abort(400, __('sitekit-shop.lib.category_taxonomy_missing'));
        }

        return $definition;
    }
}
