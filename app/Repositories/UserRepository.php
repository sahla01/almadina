<?php

namespace App\Repositories;

use App\Contracts\Repositories\UserRepositoryInterface;
use App\Enums\UserRole;
use App\Models\User;
use App\Support\BranchAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class UserRepository implements UserRepositoryInterface
{
    private const SORTABLE_COLUMNS = ['name', 'email', 'id', 'created_at'];

    public function paginate(array $filters): LengthAwarePaginator
    {
        $query = $this->staffUsersQuery()->with(['country', 'branch', 'branches']);

        $this->applyBranchScope($query);

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if (($filters['status'] ?? 'all') !== 'all') {
            $query->where('is_active', $filters['status'] === 'active');
        }

        if (($filters['role'] ?? 'all') !== 'all') {
            $query->where('role', $filters['role']);
        }

        $sortBy = in_array($filters['sort_by'] ?? null, self::SORTABLE_COLUMNS, true)
            ? $filters['sort_by']
            : 'id';

        $sortDir = ($filters['sort_dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        $perPage = min(max((int) ($filters['per_page'] ?? 10), 1), 100);

        $paginator = $query->orderBy($sortBy, $sortDir)
            ->paginate($perPage)
            ->withQueryString();

        $currentUserId = auth()->id();

        $paginator->getCollection()->transform(function (User $user) use ($currentUserId) {
            $user->setAttribute('branch_ids', $user->assignedBranchIds());
            $user->setAttribute(
                'branch_names',
                $user->relationLoaded('branches')
                    ? $user->branches->pluck('name')->values()->all()
                    : []
            );
            $user->setAttribute('is_super_admin', $user->isSuperAdmin());
            $user->setAttribute('is_current_user', $currentUserId !== null && (int) $user->id === (int) $currentUserId);

            return $user;
        });

        return $paginator;
    }

    public function stats(): array
    {
        $base = $this->staffUsersQuery();
        $this->applyBranchScope($base);

        return [
            'total' => (clone $base)->count(),
            'active' => (clone $base)->where('is_active', true)->count(),
            'inactive' => (clone $base)->where('is_active', false)->count(),
            'admins' => (clone $base)->where('role', UserRole::Admin->value)->count(),
        ];
    }

    public function create(array $attributes): User
    {
        return User::query()->create($attributes);
    }

    public function update(User $user, array $attributes): User
    {
        $user->update($attributes);

        return $user->fresh();
    }

    public function delete(User $user): void
    {
        $user->delete();
    }

    public function findByEmail(string $email): ?User
    {
        $users = User::query()
            ->where('email', $email)
            ->get();

        foreach ($users as $user) {
            if ($user->email === $email) {
                return $user;
            }
        }

        return null;
    }

    public function updateLastLogin(User $user): void
    {
        $user->update(['last_login_at' => now()]);
    }

    /**
     * Users page manages staff accounts only; SalesMen live under /salesmen.
     */
    private function staffUsersQuery(): Builder
    {
        return User::query()->where('role', '!=', UserRole::Salesman->value);
    }

    /**
     * @param  Builder<User>  $query
     */
    private function applyBranchScope(Builder $query): void
    {
        $allowed = BranchAccess::ids();

        if ($allowed === null) {
            return;
        }

        if ($allowed === []) {
            $query->whereRaw('0 = 1');

            return;
        }

        $query->where(function (Builder $q) use ($allowed): void {
            $q->whereIn('branch_id', $allowed)
                ->orWhereHas('branches', fn (Builder $b) => $b->whereIn('branches.id', $allowed));
        });
    }
}
