<?php

namespace App\Services;

use App\Contracts\Repositories\CatalogCategoryRepositoryInterface;
use App\Exceptions\DeletionRestrictedException;
use App\Models\CatalogCategory;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class CatalogCategoryService
{
    public function __construct(
        private CatalogCategoryRepositoryInterface $catalogCategoryRepository,
    ) {}

    public function paginate(string $search, string $status, int $page, int $perPage): LengthAwarePaginator
    {
        return $this->catalogCategoryRepository->paginate($search, $status, $page, $perPage);
    }

    public function stats(): array
    {
        return $this->catalogCategoryRepository->stats();
    }

    public function create(array $data): CatalogCategory
    {
        return $this->catalogCategoryRepository->create([
            'code' => $this->catalogCategoryRepository->nextCode(),
            'parent_id' => $data['parent_id'] ?? null,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'is_active' => $data['is_active'] ?? true,
        ]);
    }

    public function update(CatalogCategory $category, array $data): CatalogCategory
    {
        return $this->catalogCategoryRepository->update($category, [
            'parent_id' => $data['parent_id'] ?? null,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'is_active' => $data['is_active'] ?? true,
        ]);
    }

   public function toggleActive(CatalogCategory $category): CatalogCategory
{
    return DB::transaction(function () use ($category) {
        $newStatus = ! $category->is_active;

        // Update the selected category
        $category = $this->catalogCategoryRepository->update(
            $category,
            ['is_active' => $newStatus]
        );

        // When a parent category is deactivated,
        // automatically deactivate all its child categories.
        if (! $newStatus) {
            $this->deactivateDescendants($category);
        }

        return $category;
    });
}

/**
 * Deactivate all descendant categories recursively.
 */
private function deactivateDescendants(CatalogCategory $category): void
{
    $children = CatalogCategory::query()
        ->where('parent_id', $category->id)
        ->get();

    foreach ($children as $child) {
        if ($child->is_active) {
            $this->catalogCategoryRepository->update(
                $child,
                ['is_active' => false]
            );
        }

        // Continue recursively for nested children.
        $this->deactivateDescendants($child);
    }
}

    public function delete(CatalogCategory $category): void
    {
        if ($category->catalogs()->exists()) {
            throw new DeletionRestrictedException(
                'Cannot delete category because it has catalog items attached. Delete or archive the catalog items first.'
            );
        }

        if ($category->children()->exists()) {
            throw new DeletionRestrictedException(
                'Cannot delete category because it has subcategories attached. Delete or archive the subcategories first.'
            );
        }

        $this->catalogCategoryRepository->delete($category);
    }
}
