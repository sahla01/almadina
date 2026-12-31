<?php

namespace App\Services;

use App\Contracts\Repositories\RoleRepositoryInterface;
use App\Models\Permission;
use App\Models\Role;
use App\Support\DashboardWidgets;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RoleService
{
    public function __construct(
        private RoleRepositoryInterface $roleRepository,
    ) {}

    public function list(): Collection
    {
        return $this->roleRepository->allWithMeta();
    }

    public function stats(): array
    {
        return $this->roleRepository->stats();
    }

    public function permissionCatalog(): Collection
    {
        return $this->roleRepository->permissionCatalog();
    }

    public function dashboardWidgetOptions(): array
    {
        return config('permissions.dashboard_widgets', []);
    }

    public function create(array $data): Role
    {
        $permissionIds = $this->resolvePermissionIds($data['permission_ids'] ?? $data['permissions'] ?? []);
        $widgets = DashboardWidgets::normalize($data['dashboard_widgets'] ?? null);

        $attributes = [
            'name' => $data['name'],
            'slug' => $this->uniqueSlug($data['name']),
            'description' => $data['description'] ?? null,
            'is_system' => false,
            'is_active' => (bool) ($data['is_active'] ?? true),
            'dashboard_widgets' => $widgets,
        ];

        if (! empty($data['clone_from_role_id'])) {
            $source = Role::query()->with('permissions')->find($data['clone_from_role_id']);
            if ($source) {
                if ($permissionIds === []) {
                    $permissionIds = $source->permissions->pluck('id')->all();
                }
                if (empty($data['dashboard_widgets'])) {
                    $attributes['dashboard_widgets'] = DashboardWidgets::normalize($source->dashboard_widgets);
                }
            }
        }

        return $this->roleRepository->create($attributes, $permissionIds);
    }

    public function update(Role $role, array $data): Role
    {
        $attributes = [];

        if (array_key_exists('description', $data)) {
            $attributes['description'] = $data['description'];
        }

        if (array_key_exists('is_active', $data)) {
            if ($role->isSuperAdmin() && ! $data['is_active']) {
                throw ValidationException::withMessages([
                    'is_active' => 'The Super Admin role cannot be deactivated.',
                ]);
            }
            $attributes['is_active'] = (bool) $data['is_active'];
        }

        if (array_key_exists('dashboard_widgets', $data)) {
            $attributes['dashboard_widgets'] = DashboardWidgets::normalize($data['dashboard_widgets'] ?? null);
        }

        if (! $role->is_system || (! $role->isSuperAdmin() && ! $role->isSalesmen())) {
            if (array_key_exists('name', $data) && filled($data['name']) && $data['name'] !== $role->name) {
                if ($role->is_system && in_array($role->slug, [Role::SUPER_ADMIN_SLUG, Role::SALESMEN_SLUG], true)) {
                    throw ValidationException::withMessages([
                        'name' => 'This system role name cannot be changed.',
                    ]);
                }
                $attributes['name'] = $data['name'];
                if (! $role->is_system) {
                    $attributes['slug'] = $this->uniqueSlug($data['name'], $role->id);
                }
            }
        }

        $permissionIds = null;
        if (array_key_exists('permission_ids', $data) || array_key_exists('permissions', $data)) {
            $permissionIds = $this->resolvePermissionIds($data['permission_ids'] ?? $data['permissions'] ?? []);
        }

        return $this->roleRepository->update($role, $attributes, $permissionIds);
    }

    public function toggleActive(Role $role): Role
    {
        if ($role->isSuperAdmin()) {
            throw ValidationException::withMessages([
                'role' => 'The Super Admin role cannot be deactivated.',
            ]);
        }

        return $this->roleRepository->update($role, [
            'is_active' => ! $role->is_active,
        ]);
    }

    public function delete(Role $role): void
    {
        if ($role->is_system) {
            throw ValidationException::withMessages([
                'role' => 'System roles cannot be deleted.',
            ]);
        }

        if ($role->users()->exists()) {
            throw ValidationException::withMessages([
                'role' => 'This role is assigned to users and cannot be deleted.',
            ]);
        }

        $this->roleRepository->delete($role);
    }

    /**
     * @param  list<int|string>  $idsOrSlugs
     * @return list<int>
     */
    private function resolvePermissionIds(array $idsOrSlugs): array
    {
        if ($idsOrSlugs === []) {
            return [];
        }

        $numeric = array_values(array_filter($idsOrSlugs, fn ($v) => is_numeric($v)));
        $slugs = array_values(array_filter($idsOrSlugs, fn ($v) => is_string($v) && ! is_numeric($v)));

        $ids = [];
        if ($numeric !== []) {
            $ids = array_merge($ids, Permission::query()->whereIn('id', $numeric)->pluck('id')->all());
        }
        if ($slugs !== []) {
            $ids = array_merge($ids, Permission::query()->whereIn('slug', $slugs)->pluck('id')->all());
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }

    private function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'role';
        $slug = $base;
        $i = 1;

        while (
            Role::query()
                ->where('slug', $slug)
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $slug = $base.'-'.$i;
            $i++;
        }

        return $slug;
    }
}
