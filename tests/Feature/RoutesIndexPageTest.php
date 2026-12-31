<?php

use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Route;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected from the routes index page', function () {
    $this->get(route('routes.index'))
        ->assertRedirect(route('login'));
});

test('authenticated users can view the redesigned routes index page', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get(route('routes.index'))
        ->assertSuccessful()
        ->assertSee('routes-app', false)
        ->assertSee('space-y-4', false)
        ->assertSee('All Routes', false)
        ->assertSee('stats.total', false)
        ->assertSee('stats.active', false)
        ->assertSee('stats.customers', false)
        ->assertSee('stats.empty', false)
        ->assertSee('data-data-url', false)
        ->assertSee(route('routes.data'), false)
        ->assertSee('v-on:click="openCreateModal"', false)
        ->assertSee('v-on:click="toggleAdvancedFilters"', false)
        ->assertSee('v-model="filters.search"', false)
        ->assertSee('v-model="filters.status"', false)
        ->assertSee('hover:bg-brand-gold/[0.04]', false)
        ->assertDontSee('<?php', false);
});

test('routes index keeps row expand filters and modal bindings', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get(route('routes.index'))
        ->assertSuccessful()
        ->assertSee('toggleRow(r.id)', false)
        ->assertSee('isRowExpanded(r.id)', false)
        ->assertSee('showAdvancedFilters', false)
        ->assertSee('activeFilterCount', false)
        ->assertSee('openEditModal(r)', false)
        ->assertSee('confirmDeleteRoute(r)', false)
        ->assertSee('v-if="showModal"', false)
        ->assertSee('v-model="form.name"', false)
        ->assertSee('filterByStatus', false)
        ->assertSee('filterByCoverage', false);
});

test('routes data endpoint returns customer counts and enriched stats', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $branch = Branch::factory()->create(['name' => 'Marina Branch']);

    $withCustomers = Route::query()->create([
        'branch_id' => $branch->id,
        'name' => 'Marina North',
        'description' => 'Waterfront shops',
        'is_active' => true,
    ]);

    $emptyRoute = Route::query()->create([
        'branch_id' => $branch->id,
        'name' => 'Empty South',
        'description' => null,
        'is_active' => false,
    ]);

    $group = CustomerGroup::factory()->create();

    Customer::factory()->count(2)->create([
        'route_id' => $withCustomers->id,
        'customer_group_id' => $group->id,
        'branch_id' => $branch->id,
    ]);

    $response = $this->actingAs($user)
        ->getJson(route('routes.data'))
        ->assertSuccessful()
        ->assertJsonPath('stats.total', 2)
        ->assertJsonPath('stats.active', 1)
        ->assertJsonPath('stats.inactive', 1)
        ->assertJsonPath('stats.customers', 2)
        ->assertJsonPath('stats.empty', 1)
        ->assertJsonPath('stats.branches', 1);

    $data = collect($response->json('data'));

    expect($data->firstWhere('id', $withCustomers->id)['customers_count'])->toBe(2)
        ->and($data->firstWhere('id', $emptyRoute->id)['customers_count'])->toBe(0)
        ->and($data->firstWhere('id', $withCustomers->id)['code'])->toBe('RT-'.str_pad((string) $withCustomers->id, 3, '0', STR_PAD_LEFT))
        ->and($data->firstWhere('id', $withCustomers->id)['branch']['name'])->toBe('Marina Branch');
});

test('routes data endpoint filters by coverage and sorts by customers', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $branch = Branch::factory()->create();
    $group = CustomerGroup::factory()->create();

    $busy = Route::query()->create([
        'branch_id' => $branch->id,
        'name' => 'Busy Route',
        'is_active' => true,
    ]);

    $empty = Route::query()->create([
        'branch_id' => $branch->id,
        'name' => 'Quiet Route',
        'is_active' => true,
    ]);

    Customer::factory()->count(3)->create([
        'route_id' => $busy->id,
        'customer_group_id' => $group->id,
        'branch_id' => $branch->id,
    ]);

    $this->actingAs($user)
        ->getJson(route('routes.data', ['coverage' => 'empty']))
        ->assertSuccessful()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $empty->id);

    $this->actingAs($user)
        ->getJson(route('routes.data', [
            'coverage' => 'assigned',
            'sort_by' => 'customers_count',
            'sort_dir' => 'desc',
        ]))
        ->assertSuccessful()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $busy->id)
        ->assertJsonPath('data.0.customers_count', 3);
});
