<?php

namespace App\Repositories;

use App\Contracts\Repositories\RoleRepositoryInterface;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RoleRepository implements RoleRepositoryInterface
{
    public function allWithMeta(): Collection
    {
        return Role::query()
            ->withCount(['users', 'permissions'])
            ->with('permissions:id,slug,module,action,name')
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get();
    }

    public function stats(): array
    {
        return [
            'total' => Role::query()->count(),
            'system' => Role::query()->where('is_system', true)->count(),
            'custom' => Role::query()->where('is_system', false)->count(),
            'active' => Role::query()->where('is_active', true)->count(),
        ];
    }

    public function permissionCatalog(): Collection
    {
        return Permission::query()
            ->orderBy('sort_order')
            ->get(['id', 'module', 'action', 'name', 'slug', 'sort_order']);
    }

    public function create(array $attributes, array $permissionIds = []): Role
    {
        return DB::transaction(function () use ($attributes, $permissionIds): Role {
            $role = Role::query()->create($attributes);

            if ($permissionIds !== []) {
                $role->permissions()->sync($permissionIds);
                $role->clearPermissionCache();
            }

            return $role->load('permissions')->loadCount(['users', 'permissions']);
        });
    }

    public function update(Role $role, array $attributes, ?array $permissionIds = null): Role
    {
        return DB::transaction(function () use ($role, $attributes, $permissionIds): Role {
            $originalName = $role->name;

            $role->update($attributes);

            if ($permissionIds !== null) {
                $role->permissions()->sync($permissionIds);
                $role->clearPermissionCache();
            }

            if (array_key_exists('name', $attributes) && $attributes['name'] !== $originalName) {
                User::query()
                    ->where('role_id', $role->id)
                    ->update(['role' => $role->name]);
            }

            return $role->fresh()->load('permissions')->loadCount(['users', 'permissions']);
        });
    }

    public function delete(Role $role): void
    {
        $role->permissions()->detach();
        $role->delete();
        $role->clearPermissionCache();
    }

    public function find(int $id): ?Role
    {
        return Role::query()
            ->with('permissions')
            ->withCount(['users', 'permissions'])
            ->find($id);
    }
}
