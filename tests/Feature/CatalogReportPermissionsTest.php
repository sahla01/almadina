<?php

use App\Models\Permission;
use App\Models\Role;
use App\Support\RolesBootstrap;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('customer catalog damage and returns permissions are seeded and assigned to roles', function () {
    RolesBootstrap::ensureSeeded();

    $damageView = Permission::query()->where('slug', 'reports.customer_catalog_damage.view')->first();
    $damageUpdate = Permission::query()->where('slug', 'reports.customer_catalog_damage.update')->first();
    $returnsView = Permission::query()->where('slug', 'reports.customer_catalog_returns.view')->first();

    expect($damageView)->not->toBeNull()
        ->and($damageView->module)->toBe('reports.customer_catalog_damage')
        ->and($damageUpdate)->not->toBeNull()
        ->and($returnsView)->not->toBeNull()
        ->and($returnsView->module)->toBe('reports.customer_catalog_returns');

    $managerRole = Role::query()->where('slug', 'manager')->first();
    expect($managerRole->permissions->pluck('slug')->all())
        ->toContain('reports.customer_catalog_damage.view')
        ->toContain('reports.customer_catalog_damage.update')
        ->toContain('reports.customer_catalog_returns.view');

    $warehouseRole = Role::query()->where('slug', 'warehouse')->first();
    expect($warehouseRole->permissions->pluck('slug')->all())
        ->toContain('reports.customer_catalog_damage.view')
        ->toContain('reports.customer_catalog_damage.update')
        ->toContain('reports.customer_catalog_returns.view');
});
