<?php

use App\Models\Branch;
use App\Models\Catalog;
use App\Models\CatalogAllocation;
use App\Models\CatalogBatch;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\OpeningStock;
use App\Models\Salesman;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected from catalog allocations page', function () {
    $this->get(route('catalog-allocations.index'))
        ->assertRedirect(route('login'));
});

test('authenticated users can view the compact catalog allocations index page', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get(route('catalog-allocations.index'))
        ->assertSuccessful()
        ->assertSee('catalog-allocations-app', false)
        ->assertSee('space-y-4', false)
        ->assertSee('Batches &amp; Allocations', false)
        ->assertSee('Assign multiple catalogs in one form', false)
        ->assertSee('Assign to salesman', false)
        ->assertSee(route('catalog-allocations.assign'), false)
        ->assertSee('stats.total_batches', false)
        ->assertSee('stats.total_available', false)
        ->assertSee('stats.total_allocated', false)
        ->assertSee('stats.total_remaining', false)
        ->assertSee('data-data-url', false)
        ->assertSee(route('catalog-allocations.data'), false)
        ->assertSee('v-on:click="toggleAdvancedFilters"', false)
        ->assertSee('v-model="search"', false)
        ->assertSee('v-model="catalogFilter"', false)
        ->assertSee('hover:bg-brand-gold/[0.04]', false)
        ->assertDontSee('<?php', false);
});

test('catalog allocations index keeps row expand filters and modal bindings', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get(route('catalog-allocations.index'))
        ->assertSuccessful()
        ->assertSee('toggleRow(batch.id)', false)
        ->assertSee('isRowExpanded(batch.id)', false)
        ->assertSee('showAdvancedFilters', false)
        ->assertSee('activeFilterCount', false)
        ->assertSee('openAllocationsModal(batch)', false)
        ->assertSee('v-if="showAllocationsModal"', false);
});

test('opening stock return is already allocated to the salesman on catalog allocations page', function () {
    $branch = Branch::factory()->create(['is_active' => true]);
    $user = User::factory()->create([
        'is_active' => true,
        'branch_id' => $branch->id,
    ]);
    $user->branches()->sync([$branch->id]);
    $salesmanUser = User::factory()->create(['is_active' => true]);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'branch_id' => $branch->id,
        'is_active' => true,
    ]);

    $customerGroup = CustomerGroup::factory()->create();
    $customer = Customer::factory()->create([
        'salesman_id' => $salesman->id,
        'customer_group_id' => $customerGroup->id,
    ]);

    $catalog = Catalog::factory()->create();

    OpeningStock::query()->create([
        'code' => 'OS-ALLOC-01',
        'catalog_id' => $catalog->id,
        'customer_id' => $customer->id,
        'quantity' => 5,
        'added_by' => $user->id,
        'added_at' => now(),
    ]);

    // Customer returns 3 units of opening stock
    $this->actingAs($salesmanUser, 'api')
        ->postJson('/api/return-damage-store', [
            'source' => 'customer',
            'customer_id' => $customer->id,
            'return' => [[
                'catalog_id' => $catalog->id,
                'quantity' => 3,
            ]],
        ])
        ->assertCreated();

    // The returned stock appears allocated to the salesman, not as godown stock.
    $response = $this->actingAs($user)
        ->getJson(route('catalog-allocations.data'))
        ->assertSuccessful()
        ->assertJsonPath('data.0.available_stock', 3)
        ->assertJsonPath('data.0.allocated_stock', 3)
        ->assertJsonPath('data.0.remaining_stock', 0);

    $batchId = $response->json('data.0.id');
    $batchNumber = $response->json('data.0.batch_number');
    expect($batchNumber)->toStartWith('OPENING-RETURN-');

    expect(CatalogAllocation::query()
        ->where('catalog_batch_id', $batchId)
        ->where('salesman_id', $salesman->id)
        ->where('source_type', 'opening_return')
        ->value('quantity'))->toBe(3);
});

test('batch allocations endpoint returns net quantity deducting returns and damages', function () {
    $branch = Branch::factory()->create(['is_active' => true]);
    $user = User::factory()->superAdmin()->create([
        'is_active' => true,
        'branch_id' => $branch->id,
    ]);
    $user->branches()->sync([$branch->id]);

    $salesmanUser = User::factory()->create(['is_active' => true]);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'branch_id' => $branch->id,
        'is_active' => true,
    ]);

    $catalog = Catalog::factory()->create();
    $batch = CatalogBatch::factory()->create([
        'branch_id' => $branch->id,
        'catalog_id' => $catalog->id,
        'available_stock' => 98,
        'allocated_stock' => 37,
    ]);

    $allocation = CatalogAllocation::query()->create([
        'code' => 'CAT00382',
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
        'quantity' => 40,
        'consumed_quantity' => 0,
        'returned_quantity' => 1,
        'damaged_quantity' => 2,
        'status' => 'active',
        'allocated_by' => $user->id,
        'allocated_at' => now(),
    ]);

    $this->actingAs($user)
        ->getJson(route('catalog-allocations.batch-allocations', $batch->id))
        ->assertSuccessful()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.quantity', 37)
        ->assertJsonPath('data.0.initial_quantity', 40)
        ->assertJsonPath('data.0.returned_quantity', 1)
        ->assertJsonPath('data.0.damaged_quantity', 2);
});
