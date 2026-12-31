<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\Salesman;
use App\Models\User;
use App\Rules\AccessibleBranch;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

class BranchAccess
{
    /**
     * Assigned branch IDs for the user, or null when unrestricted (Super Admin only).
     *
     * @return list<int>|null
     */
    public static function ids(?User $user = null): ?array
    {
        $user ??= Auth::user() ?? Auth::guard('api')->user();

        // Only Super Admin is unrestricted (see User::isBranchRestricted).
        if (! $user instanceof User || ! $user->isBranchRestricted()) {
            return null;
        }

        $ids = $user->assignedBranchIds();

        if ($ids === [] && $user->isDirector() && $user->country_id) {
            return Branch::query()->where('country_id', $user->country_id)->pluck('id')->map(fn ($id) => (int) $id)->all();
        }

        // A null country is the web UI's "All countries" assignment.
        if ($ids === [] && $user->isDirector() && ! $user->country_id) {
            return null;
        }

        return $ids;
    }

    public static function isRestricted(?User $user = null): bool
    {
        return self::ids($user) !== null;
    }

    public static function allows(int $branchId, ?User $user = null): bool
    {
        $ids = self::ids($user);

        return $ids === null || in_array($branchId, $ids, true);
    }

    /**
     * Query active salesmen within the selected branch and the user's access scope.
     *
     * @return Builder<Salesman>
     */
    public static function salesmenQuery(?int $branchId = null, ?User $user = null): Builder
    {
        /** @var Builder<Salesman> $query */
        $query = Salesman::query()->where('is_active', true);

        return self::constrain($query, 'branch_id', $branchId, $user);
    }

    /**
     * Constrain a query that has a direct branch column (e.g. branch_id or id on branches).
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    public static function constrain(Builder $query, string $column = 'branch_id', ?int $filterBranchId = null, ?User $user = null): Builder
    {
        $allowed = self::ids($user);

        if ($filterBranchId) {
            if ($allowed !== null && ! in_array($filterBranchId, $allowed, true)) {
                return $query->whereRaw('0 = 1');
            }

            return $query->where($column, $filterBranchId);
        }

        if ($allowed === null) {
            return $query;
        }

        if ($allowed === []) {
            return $query->whereRaw('0 = 1');
        }

        return $query->whereIn($column, $allowed);
    }

    /**
     * Constrain via a relation that has a branch column (e.g. salesman, batch).
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    public static function constrainRelation(
        Builder $query,
        string $relation,
        string $column = 'branch_id',
        ?int $filterBranchId = null,
        ?User $user = null,
    ): Builder {
        $allowed = self::ids($user);

        if ($filterBranchId) {
            if ($allowed !== null && ! in_array($filterBranchId, $allowed, true)) {
                return $query->whereRaw('0 = 1');
            }

            return $query->whereHas($relation, fn (Builder $q) => $q->where($column, $filterBranchId));
        }

        if ($allowed === null) {
            return $query;
        }

        if ($allowed === []) {
            return $query->whereRaw('0 = 1');
        }

        return $query->whereHas($relation, fn (Builder $q) => $q->whereIn($column, $allowed));
    }

    /**
     * Base query for branch dropdowns / option lists.
     *
     * @return Builder<Branch>
     */
    public static function branchesQuery(?User $user = null): Builder
    {
        /** @var Builder<Branch> $query */
        $query = Branch::query();

        return self::constrain($query, 'id', null, $user);
    }

    /**
     * Branches for filter/form select options (assigned only when restricted).
     *
     * @param  list<string>  $columns
     * @return Collection<int, Branch>
     */
    public static function options(array $columns = ['id', 'name'], bool $activeOnly = false, ?User $user = null)
    {
        $query = self::branchesQuery($user)->orderBy('name');

        if ($activeOnly) {
            $query->where('is_active', true);
        }

        return $query->get($columns);
    }

    /**
     * Validation rule list for a branch_id field (exists + assigned-branch access).
     *
     * @return list<ValidationRule|string>
     */
    public static function branchIdRules(bool $required = true): array
    {
        return array_values(array_filter([
            $required ? 'required' : 'nullable',
            'integer',
            'exists:branches,id',
            new AccessibleBranch,
        ]));
    }
}
