<?php

namespace App\Repositories;

use App\Contracts\Repositories\BranchRepositoryInterface;
use App\Models\Branch;
use App\Support\BranchAccess;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class BranchRepository implements BranchRepositoryInterface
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
        $branchQuery = Branch::query()->with('country');
        BranchAccess::constrain($branchQuery, 'id');

        $branches = $branchQuery
            ->orderBy('name')
            ->get();

        $search = mb_strtolower(trim($search));
        $isFiltering = $search !== '' || $status !== 'all';

        $matches = function (Branch $branch) use ($search, $status): bool {
            $matchesSearch = $search === ''
                || str_contains(mb_strtolower($branch->name), $search)
                || str_contains(mb_strtolower($branch->code), $search)
                || str_contains(mb_strtolower((string) $branch->city), $search)
                || str_contains(
                 mb_strtolower((string) $branch->country?->name),
                 $search
                );

            $matchesStatus = $status === 'all' || ($status === 'active') === $branch->is_active;

            return $matchesSearch && $matchesStatus;
        };

        $matchedIds = $branches->filter($matches)->pluck('id')->all();

        $keepIds = [];

        foreach ($matchedIds as $id) {
            $current = $branches->firstWhere('id', $id);

            while ($current) {
                $keepIds[$current->id] = true;
                $current = $current->parent_id ? $branches->firstWhere('id', $current->parent_id) : null;
            }
        }

        $visible = $isFiltering ? $branches->whereIn('id', array_keys($keepIds)) : $branches;

        return $this->buildBranch($visible, null, $matchedIds, $isFiltering);
    }

    /**
     * @param  Collection<int, Branch>  $branches
     * @param  array<int, int>  $matchedIds
     */
    private function buildBranch(Collection $branches, ?int $parentId, array $matchedIds, bool $isFiltering): array
    {
        return $branches
            ->where('parent_id', $parentId)
            ->sortBy('name')
            ->values()
            ->map(function (Branch $branch) use ($branches, $matchedIds, $isFiltering) {
                return [
                    'id' => $branch->id,
                    'code' => $branch->code,
                    'name' => $branch->name,
                    'country_id' => $branch->country_id,
                    'country' => $branch->country?->name,
                    'parent_id' => $branch->parent_id,
                    'address' => $branch->address,
                    'city' => $branch->city,
                    'state' => $branch->state,
                    'phone' => $branch->phone,
                    'email' => $branch->email,
                    'is_active' => $branch->is_active,
                    'matched' => ! $isFiltering || in_array($branch->id, $matchedIds, true),
                    'children' => $this->buildBranch($branches, $branch->id, $matchedIds, $isFiltering),
                ];
            })
            ->all();
    }

    public function stats(): array
    {
        return [
            'total' => BranchAccess::branchesQuery()->count(),
            'active' => BranchAccess::branchesQuery()->where('is_active', true)->count(),
            'inactive' => BranchAccess::branchesQuery()->where('is_active', false)->count(),
            'roots' => BranchAccess::branchesQuery()->whereNull('parent_id')->count(),
        ];
    }

    public function nextCode(): string
    {
        $max = Branch::query()
            ->where('code', 'like', 'BR%')
            ->pluck('code')
            ->map(fn (string $code) => (int) substr($code, 2))
            ->max();

        return 'BR'.str_pad((string) (($max ?? 0) + 1), 5, '0', STR_PAD_LEFT);
    }

    public function create(array $attributes): Branch
    {
        return Branch::query()->create($attributes);
    }

  public function update(Branch $branch, array $attributes): Branch
{
    $branch->update($attributes);

    /*
    |--------------------------------------------------------------------------
    | Sync Child Branch Status
    |--------------------------------------------------------------------------
    */

    if (array_key_exists('is_active', $attributes)) {

        $isActive = (bool) $attributes['is_active'];

        $this->updateChildrenStatus($branch, $isActive);
    }

    return $branch->fresh();
}

/**
 * Update all child branches recursively.
 */
private function updateChildrenStatus(Branch $parent, bool $isActive): void
{
    $children = Branch::query()
        ->where('parent_id', $parent->id)
        ->get();

    foreach ($children as $child) {

        $child->update([
            'is_active' => $isActive,
        ]);

        // Update nested children also
        $this->updateChildrenStatus($child, $isActive);
    }
}
    public function delete(Branch $branch): void
    {
        $branch->delete();
    }
}
