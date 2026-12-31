<?php

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\DashboardService;
use App\Support\RolesBootstrap;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    RolesBootstrap::ensureSeeded();
});

test('dashboard payload only includes configured widgets for the role', function () {
    $role = Role::factory()->create([
        'name' => 'Warehouse Lite',
        'slug' => 'warehouse-lite',
        'dashboard_widgets' => ['activity'],
    ]);
    $dashboard = Permission::query()->where('slug', 'dashboard.view')->firstOrFail();
    $role->permissions()->sync([$dashboard->id]);
    $role->clearPermissionCache();

    $user = User::factory()->create([
        'role' => $role->name,
        'role_id' => $role->id,
        'is_active' => true,
    ]);

    $summary = app(DashboardService::class)->summary($user);

    expect($summary['enabledWidgets'])->toBe(['activity'])
        ->and($summary['stats'])->toBe([])
        ->and($summary['visitsTrend'])->toBe([])
        ->and($summary['recentVisits'])->toBe([])
        ->and($summary['topSalesmen'])->toBe([])
        ->and($summary['regions'])->toBe([])
        ->and($summary['activity'])->not->toBeEmpty()
        ->and($summary['customerLocations']['points'] ?? [])->toBe([]);
});

test('dashboard page renders only selected widgets', function () {
    $role = Role::factory()->create([
        'name' => 'Map Only',
        'slug' => 'map-only',
        'dashboard_widgets' => ['customer_map'],
    ]);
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
        ->assertSee('Customer Locations', false)
        ->assertDontSee('Weekly Visits Trend', false)
        ->assertDontSee('Stock Alerts', false)
        ->assertDontSee('Top Salesmen', false);
});

test('admin role dashboard includes full widget set', function () {
    $user = User::factory()->admin()->create(['is_active' => true]);

    $summary = app(DashboardService::class)->summary($user);

    expect($summary['enabledWidgets'])->toContain('customer_map')
        ->and($summary['enabledWidgets'])->toContain('visits_trend')
        ->and($summary['enabledWidgets'])->toContain('activity');
});

test('super admin without a role record still receives every dashboard widget', function () {
    $user = User::factory()->superAdmin()->create(['is_active' => true]);

    Role::query()->delete();
    $user->forceFill(['role_id' => null])->saveQuietly();
    $user->unsetRelation('roleRelation');

    $summary = app(DashboardService::class)->summary($user->fresh());

    expect($summary['enabledWidgets'])->toEqualCanonicalizing(
        array_keys(config('permissions.dashboard_widgets'))
    );
});

test('users without role_id resolve dashboard widgets from the role name', function () {
    $user = User::factory()->create([
        'role' => 'Warehouse',
        'is_active' => true,
    ]);
    $user->forceFill(['role_id' => null])->saveQuietly();
    $user->unsetRelation('roleRelation');

    $summary = app(DashboardService::class)->summary($user->fresh());

    expect($summary['enabledWidgets'])->toBe(['activity']);
});

test('super admin dashboard page renders the full widget set without role_id', function () {
    $user = User::factory()->superAdmin()->create(['is_active' => true]);
    $user->forceFill(['role_id' => null])->saveQuietly();

    Role::query()->delete();

    $this->actingAs($user->fresh())
        ->get(route('dashboard'))
        ->assertSuccessful()
        ->assertSee('Weekly Visits Trend', false)
        ->assertSee('Regional Performance', false)
        ->assertSee('Customer Locations', false)
        ->assertSee('Recent Dispatches', false)
        ->assertSee('Recent Visits', false)
        ->assertSee('Top Salesmen', false)
        ->assertSee('Recent Activity', false);
});
