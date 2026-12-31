<?php

namespace App\Services;

use App\Contracts\Repositories\UserRepositoryInterface;
use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class UserService
{
    public function __construct(
        private UserRepositoryInterface $userRepository
    ) {}

    public function list(array $params): LengthAwarePaginator
    {
        return $this->userRepository->paginate($params);
    }

    public function stats(): array
    {
        return $this->userRepository->stats();
    }

    public function create(array $data): User
    {
        $branchIds = $data['branch_ids'] ?? [];
        unset($data['branch_ids']);

        $data['password'] = Hash::make($data['password']);
        $data = $this->syncRoleFields($data);

        return DB::transaction(function () use ($data, $branchIds) {
            $user = $this->userRepository->create($data);
            $this->syncBranches($user, $branchIds);

            return $user->fresh(['country', 'branch', 'branches']);
        });
    }

    public function update(User $user, array $data): User
    {
        $this->guardSuperAdmin($user);

        $branchIds = $data['branch_ids'] ?? null;
        unset($data['branch_ids']);

        if (! empty($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        } else {
            unset($data['password']);
        }

        $data = $this->syncRoleFields($data);

        return DB::transaction(function () use ($user, $data, $branchIds) {
            $user = $this->userRepository->update($user, $data);

            if (is_array($branchIds)) {
                $this->syncBranches($user, $branchIds);
            }

            return $user->fresh(['country', 'branch', 'branches']);
        });
    }

    /**
     * Keep denormalized role name and role_id in sync.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function syncRoleFields(array $data): array
    {
        if (empty($data['role'])) {
            return $data;
        }

        $role = Role::query()->where('name', $data['role'])->first();
        if ($role) {
            $data['role_id'] = $role->id;
            $data['role'] = $role->name;
        }

        return $data;
    }

    /**
     * @param  list<int>  $branchIds
     */
    private function syncBranches(User $user, array $branchIds): void
    {
        $branchIds = array_values(array_unique(array_map('intval', $branchIds)));

        $user->branches()->sync($branchIds);

        // Keep legacy branch_id as the primary (first) assigned branch for API compatibility.
        $user->forceFill([
            'branch_id' => $branchIds[0] ?? null,
        ])->saveQuietly();
    }

    public function toggleActive(User $user): User
    {
        $this->guardSuperAdmin($user);

        return $this->userRepository->update($user, ['is_active' => ! $user->is_active]);
    }

    public function delete(User $user): void
    {
        $this->guardSuperAdmin($user);

        $this->userRepository->delete($user);
    }

    private function guardSuperAdmin(User $user): void
    {
        if (! $user->isSuperAdmin()) {
            return;
        }

        throw ValidationException::withMessages([
            'user' => 'Super Admin accounts cannot be edited, deleted, or deactivated from the users page.',
        ]);
    }
}
