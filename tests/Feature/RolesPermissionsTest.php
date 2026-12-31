<?php

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\RolesBootstrap;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    RolesBootstrap::ensureSeeded();
});

test('permission catalog and system roles are seeded', function () {
    expect(Permission::query()->count())->toBeGreaterThan(20)
        ->and(Role::query()->where('is_system', true)->count())->toBe(6)
        ->and(Role::query()->where('slug', Role::SUPER_ADMIN_SLUG)->exists())->toBeTrue();
});

test('permission catalog includes stock transfer modules from config', function () {
    $modules = [
        'catalog_stock_transfers' => ['view', 'create', 'update', 'delete'],
        'reports.stock_transfer' => ['view', 'create', 'update', 'delete'],
        'reports.catalog_stock' => ['view', 'create', 'update', 'delete'],
    ];

    foreach ($modules as $module => $actions) {
        foreach ($actions as $action) {
            expect(Permission::query()->where('slug', "{$module}.{$action}")->exists())
                ->toBeTrue("Missing permission {$module}.{$action}");
        }
    }
});

test('super admin can access roles page and data', function () {
    $user = User::factory()->superAdmin()->create(['is_active' => true]);

    $this->actingAs($user)
        ->get(route('roles.index'))
        ->assertSuccessful()
        ->assertSee('roles-app', false);

    $this->actingAs($user)
        ->getJson(route('roles.data'))
        ->assertSuccessful()
        ->assertJsonStructure(['data', 'stats', 'permissions', 'modules', 'dashboard_widgets']);
});

test('user without roles view is forbidden from roles index', function () {
    $role = Role::factory()->create([
        'name' => 'Limited Viewer',
        'slug' => 'limited-viewer',
        'dashboard_widgets' => ['visits_trend'],
    ]);
    $dashboardView = Permission::query()->where('slug', 'dashboard.view')->firstOrFail();
    $role->permissions()->sync([$dashboardView->id]);
    $role->clearPermissionCache();

    $user = User::factory()->create([
        'role' => $role->name,
        'role_id' => $role->id,
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get(route('roles.index'))
        ->assertForbidden();
});

test('user without customers view is forbidden from customers index', function () {
    $role = Role::factory()->create([
        'name' => 'No Customers',
        'slug' => 'no-customers',
    ]);
    $dashboardView = Permission::query()->where('slug', 'dashboard.view')->firstOrFail();
    $role->permissions()->sync([$dashboardView->id]);
    $role->clearPermissionCache();

    $user = User::factory()->create([
        'role' => $role->name,
        'role_id' => $role->id,
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get(route('customers.index'))
        ->assertForbidden();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertSuccessful();
});

test('can create custom role and sync permissions', function () {
    $admin = User::factory()->superAdmin()->create(['is_active' => true]);
    $permissionIds = Permission::query()->whereIn('slug', ['dashboard.view', 'customers.view'])->pluck('id')->all();

    $response = $this->actingAs($admin)
        ->postJson(route('roles.store'), [
            'name' => 'Regional Lead',
            'description' => 'Custom field lead',
            'permission_ids' => $permissionIds,
            'dashboard_widgets' => ['visits_trend', 'recent_visits'],
        ])
        ->assertCreated();

    $roleId = $response->json('data.id');
    $role = Role::query()->findOrFail($roleId);

    expect($role->is_system)->toBeFalse()
        ->and($role->permissions()->pluck('slug')->sort()->values()->all())
        ->toBe(collect(['customers.view', 'dashboard.view'])->sort()->values()->all())
        ->and($role->dashboard_widgets)->toBe(['visits_trend', 'recent_visits']);
});

test('cannot delete system role', function () {
    $admin = User::factory()->superAdmin()->create(['is_active' => true]);
    $system = Role::query()->where('slug', 'admin')->firstOrFail();

    $this->actingAs($admin)
        ->deleteJson(route('roles.destroy', $system))
        ->assertUnprocessable();
});

test('cannot delete role assigned to users', function () {
    $admin = User::factory()->superAdmin()->create(['is_active' => true]);
    $role = Role::factory()->create(['name' => 'Temp Role', 'slug' => 'temp-role']);
    User::factory()->create([
        'role' => $role->name,
        'role_id' => $role->id,
        'is_active' => true,
    ]);

    $this->actingAs($admin)
        ->deleteJson(route('roles.destroy', $role))
        ->assertUnprocessable();
});

test('updating role permissions takes effect on next request', function () {
    $admin = User::factory()->superAdmin()->create(['is_active' => true]);
    $role = Role::factory()->create(['name' => 'Flip Role', 'slug' => 'flip-role']);
    $dashboard = Permission::query()->where('slug', 'dashboard.view')->firstOrFail();
    $customers = Permission::query()->where('slug', 'customers.view')->firstOrFail();
    $role->permissions()->sync([$dashboard->id]);
    $role->clearPermissionCache();

    $user = User::factory()->create([
        'role' => $role->name,
        'role_id' => $role->id,
        'is_active' => true,
    ]);

    $this->actingAs($user)->get(route('customers.index'))->assertForbidden();

    $this->actingAs($admin)
        ->putJson(route('roles.update', $role), [
            'permission_ids' => [$dashboard->id, $customers->id],
            'dashboard_widgets' => ['visits_trend'],
        ])
        ->assertSuccessful();

    $user->unsetRelation('roleRelation');

    $this->actingAs($user)->get(route('customers.index'))->assertSuccessful();
});

test('can save role when legacy dashboard widgets are no longer configured', function () {
    $admin = User::factory()->superAdmin()->create(['is_active' => true]);
    $role = Role::factory()->create([
        'name' => 'Legacy Widget Role',
        'slug' => 'legacy-widget-role',
        'dashboard_widgets' => ['stats', 'visits_trend'],
    ]);
    $dashboard = Permission::query()->where('slug', 'dashboard.view')->firstOrFail();

    $this->actingAs($admin)
        ->putJson(route('roles.update', $role), [
            'dashboard_widgets' => ['stats', 'visits_trend', 'regions'],
            'permission_ids' => [$dashboard->id],
        ])
        ->assertSuccessful();

    expect($role->fresh()->dashboard_widgets)->toBe(['visits_trend', 'regions']);
});

test('nav hides pages the role cannot access', function () {
    $role = Role::factory()->create(['name' => 'Nav Test', 'slug' => 'nav-test']);
    $dashboard = Permission::query()->where('slug', 'dashboard.view')->firstOrFail();
    $role->permissions()->sync([$dashboard->id]);
    $role->clearPermissionCache();

    $user = User::factory()->create([
        'role' => $role->name,
        'role_id' => $role->id,
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertSuccessful()
        ->assertDontSee('>Customers</', false)
        ->assertDontSee('Roles &amp; Permissions', false);
});
