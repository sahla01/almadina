<?php

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Country;
use App\Models\User;
use App\Support\RolesBootstrap;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    RolesBootstrap::ensureSeeded();
});

/**
 * @return list<int>
 */
function branchIdsFromView($response): array
{
    $branches = $response->viewData('branches');

    return collect($branches)->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
}

test('restricted manager only receives assigned branches in page select lists', function () {
    $country = Country::factory()->create();
    $assignedA = Branch::factory()->create(['country_id' => $country->id, 'name' => 'Assigned A', 'is_active' => true]);
    $assignedB = Branch::factory()->create(['country_id' => $country->id, 'name' => 'Assigned B', 'is_active' => true]);
    $other = Branch::factory()->create(['country_id' => $country->id, 'name' => 'Other Branch', 'is_active' => true]);

    $manager = User::factory()->create([
        'role' => UserRole::Manager->value,
        'is_active' => true,
        'country_id' => $country->id,
        'branch_id' => $assignedA->id,
    ]);
    $manager->branches()->sync([$assignedA->id, $assignedB->id]);

    $pages = [
        'customers.index',
        'salesmen.index',
        'routes.index',
        'catalog-stocks.index',
        'catalog-allocations.index',
        'stock-movements.index',
        'users.index',
        'report-visit-dispatch',
        'report-customer-performance',
        'report-salesman-performance',
        'report-catalog-performance',
        'report-catalog-stock',
    ];

    foreach ($pages as $routeName) {
        $response = $this->actingAs($manager)->get(route($routeName));

        // Skip pages this role cannot open; branch list is still verified on accessible ones.
        if ($response->status() === 403) {
            continue;
        }

        $response->assertSuccessful();
        $ids = branchIdsFromView($response);

        expect($ids)
            ->toContain($assignedA->id)
            ->toContain($assignedB->id)
            ->not->toContain($other->id)
            ->and($ids)->toHaveCount(2);
    }
});

test('admin is limited to assigned branches in page select lists', function () {
    $country = Country::factory()->create();
    $assigned = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true]);
    $other = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true]);

    $admin = User::factory()->admin()->create([
        'is_active' => true,
        'country_id' => $country->id,
        'branch_id' => $assigned->id,
    ]);
    $admin->branches()->sync([$assigned->id]);

    $response = $this->actingAs($admin)->get(route('customers.index'))->assertSuccessful();
    $ids = branchIdsFromView($response);

    expect($ids)
        ->toContain($assigned->id)
        ->not->toContain($other->id)
        ->and($ids)->toHaveCount(1);
});

test('super admin receives all branches in page select lists', function () {
    $country = Country::factory()->create();
    $branchA = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true]);
    $branchB = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true]);

    $superAdmin = User::factory()->superAdmin()->create(['is_active' => true]);

    $response = $this->actingAs($superAdmin)->get(route('customers.index'))->assertSuccessful();
    $ids = branchIdsFromView($response);

    expect($ids)
        ->toContain($branchA->id)
        ->toContain($branchB->id);
});
