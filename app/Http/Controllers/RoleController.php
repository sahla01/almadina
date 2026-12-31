<?php

namespace App\Http\Controllers;

use App\Http\Requests\Role\StoreRoleRequest;
use App\Http\Requests\Role\UpdateRoleRequest;
use App\Models\Role;
use App\Services\RoleService;
use App\Support\DashboardWidgets;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class RoleController extends Controller
{
    public function __construct(
        private RoleService $roleService,
    ) {}

    public function index(): View
    {
        return view('roles.index', [
            'modules' => config('permissions.modules', []),
            'dashboardWidgets' => $this->roleService->dashboardWidgetOptions(),
        ]);
    }

    public function data(): JsonResponse
    {
        $roles = $this->roleService->list()->map(fn (Role $role) => $this->transformRole($role));

        return response()->json([
            'data' => $roles,
            'stats' => $this->roleService->stats(),
            'permissions' => $this->roleService->permissionCatalog(),
            'modules' => config('permissions.modules', []),
            'dashboard_widgets' => $this->roleService->dashboardWidgetOptions(),
        ]);
    }

    public function store(StoreRoleRequest $request): JsonResponse
    {
        $role = $this->roleService->create($request->validated());

        return response()->json(['data' => $this->transformRole($role)], 201);
    }

    public function update(UpdateRoleRequest $request, Role $role): JsonResponse
    {
        $role = $this->roleService->update($role, $request->validated());

        return response()->json(['data' => $this->transformRole($role)]);
    }

    public function toggle(Role $role): JsonResponse
    {
        $role = $this->roleService->toggleActive($role);

        return response()->json(['data' => $this->transformRole($role)]);
    }

    public function destroy(Role $role): JsonResponse
    {
        $this->roleService->delete($role);

        return response()->json(['message' => 'Role deleted successfully.']);
    }

    private function transformRole(Role $role): array
    {
        return [
            'id' => $role->id,
            'name' => $role->name,
            'slug' => $role->slug,
            'description' => $role->description,
            'is_system' => $role->is_system,
            'is_active' => $role->is_active,
            'dashboard_widgets' => DashboardWidgets::normalize($role->dashboard_widgets),
            'users_count' => $role->users_count ?? $role->users()->count(),
            'permissions_count' => $role->permissions_count ?? $role->permissions->count(),
            'permission_ids' => $role->relationLoaded('permissions')
                ? $role->permissions->pluck('id')->values()->all()
                : $role->permissions()->pluck('permissions.id')->all(),
            'permission_slugs' => $role->relationLoaded('permissions')
                ? $role->permissions->pluck('slug')->values()->all()
                : $role->permissions()->pluck('slug')->all(),
            'is_super_admin' => $role->isSuperAdmin(),
            'is_salesmen' => $role->isSalesmen(),
            'name_locked' => $role->isSuperAdmin() || $role->isSalesmen(),
        ];
    }
}
