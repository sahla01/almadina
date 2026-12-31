<?php

namespace App\Repositories;

use App\Contracts\Repositories\CatalogCategoryRepositoryInterface;
use App\Models\CatalogCategory;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class CatalogCategoryRepository implements CatalogCategoryRepositoryInterface
{
    public function paginate(string $search, string $status, int $page, int $perPage): LengthAwarePaginator
    {
        $roots = $this->tree($search, $status);

        $page = max(1, $page);
        $perPage = max(1, min($perPage, 100));
        $total = count($roots);
        $items = array_slice($roots, ($page - 1) * $perPage, $perPage);

        return new LengthAwarePaginator($items, $total, $perPage, $page, [
            'path' => LengthAwarePaginator::resolveCurrentPath(),
        ]);
    }

    private function tree(string $search, string $status): array
    {
        $categories = CatalogCategory::query()
            ->withCount('catalogs')
            ->orderBy('name')
            ->get();

        $search = mb_strtolower(trim($search));
        $isFiltering = $search !== '' || $status !== 'all';

        $matches = function (CatalogCategory $category) use ($search, $status): bool {
            $matchesSearch = $search === ''
                || str_contains(mb_strtolower($category->name), $search)
                || str_contains(mb_strtolower($category->code), $search);

            $matchesStatus = $status === 'all' || ($status === 'active') === $category->is_active;

            return $matchesSearch && $matchesStatus;
        };

        $matchedIds = $categories->filter($matches)->pluck('id')->all();

        $keepIds = [];

        foreach ($matchedIds as $id) {
            $current = $categories->firstWhere('id', $id);

            while ($current) {
                $keepIds[$current->id] = true;
                $current = $current->parent_id ? $categories->firstWhere('id', $current->parent_id) : null;
            }
        }

        $visible = $isFiltering ? $categories->whereIn('id', array_keys($keepIds)) : $categories;

        return $this->buildBranch($visible, null, $matchedIds, $isFiltering);
    }

    /**
     * @param  Collection<int, CatalogCategory>  $categories
     * @param  array<int, int>  $matchedIds
     */
    private function buildBranch(Collection $categories, ?int $parentId, array $matchedIds, bool $isFiltering): array
    {
        return $categories
            ->where('parent_id', $parentId)
            ->sortBy('name')
            ->values()
            ->map(function (CatalogCategory $category) use ($categories, $matchedIds, $isFiltering) {
                return [
                    'id' => $category->id,
                    'code' => $category->code,
                    'name' => $category->name,
                    'description' => $category->description,
                    'parent_id' => $category->parent_id,
                    'is_active' => $category->is_active,
                    'catalogs_count' => $category->catalogs_count,
                    'matched' => ! $isFiltering || in_array($category->id, $matchedIds, true),
                    'children' => $this->buildBranch($categories, $category->id, $matchedIds, $isFiltering),
                ];
            })
            ->all();
    }

    public function stats(): array
    {
        return [
            'total' => CatalogCategory::query()->count(),
            'active' => CatalogCategory::query()->where('is_active', true)->count(),
            'inactive' => CatalogCategory::query()->where('is_active', false)->count(),
            'roots' => CatalogCategory::query()->whereNull('parent_id')->count(),
        ];
    }

    public function nextCode(): string
    {
        $max = CatalogCategory::query()
            ->where('code', 'like', 'CCAT%')
            ->pluck('code')
            ->map(fn (string $code) => (int) substr($code, 4))
            ->max();

        return 'CCAT'.str_pad((string) (($max ?? 0) + 1), 3, '0', STR_PAD_LEFT);
    }

    public function create(array $attributes): CatalogCategory
    {
        return CatalogCategory::query()->create($attributes);
    }

    public function update(CatalogCategory $category, array $attributes): CatalogCategory
    {
        $category->update($attributes);

        return $category->fresh();
    }

    public function delete(CatalogCategory $category): void
    {
        $category->delete();
    }
}
