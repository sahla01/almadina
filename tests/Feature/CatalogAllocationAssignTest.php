<?php

use App\Models\Branch;
use App\Models\Catalog;
use App\Models\CatalogAllocation;
use App\Models\CatalogBatch;
use App\Models\Country;
use App\Models\Salesman;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected from the assign catalogs page', function () {
    $this->get(route('catalog-allocations.assign'))
        ->assertRedirect(route('login'));
});

test('authenticated users can view the assign catalogs page', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get(route('catalog-allocations.assign'))
        ->assertSuccessful()
        ->assertSee('catalog-allocation-assign-app', false)
        ->assertSee('Assign catalogs to a salesman', false)
        ->assertSee('Allocate selected catalogs', false)
        ->assertSee('Available catalogs', false)
        ->assertSee('selectSalesman(salesman)', false)
        ->assertSee('addBatch(batch)', false)
        ->assertSee(route('catalog-allocations.store-for-salesman'), false)
        ->assertSee(route('catalog-allocations.available-batches'), false)
        ->assertDontSee('<?php', false);
});

test('assign page can preselect a salesman from the query string', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);
    $salesman = Salesman::factory()->create(['is_active' => true]);

    $this->actingAs($user)
        ->get(route('catalog-allocations.assign', ['salesman_id' => $salesman->id]))
        ->assertSuccessful()
        ->assertSee('data-preselected-salesman-id="'.$salesman->id.'"', false);
});

test('available batches are limited to remaining stock in the salesman branch', function () {
    $country = Country::factory()->create();
    $branch = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true]);
    $otherBranch = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true]);
    $user = User::factory()->superAdmin()->create(['is_active' => true]);
    $salesman = Salesman::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branch->id,
        'is_active' => true,
    ]);

    $catalog = Catalog::factory()->create(['name' => 'Luxury Collection']);
    $ready = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'available_stock' => 80,
        'allocated_stock' => 20,
    ]);
    CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'available_stock' => 10,
        'allocated_stock' => 10,
    ]);
    CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $otherBranch->id,
        'available_stock' => 50,
        'allocated_stock' => 0,
    ]);

    $this->actingAs($user)
        ->getJson(route('catalog-allocations.available-batches', ['salesman_id' => $salesman->id]))
        ->assertSuccessful()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $ready->id)
        ->assertJsonPath('data.0.catalog', 'Luxury Collection')
        ->assertJsonPath('data.0.remaining_stock', 60);
});

test('a salesman can receive multiple catalogs in a single allocation', function () {
    $country = Country::factory()->create();
    $branch = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true]);
    $user = User::factory()->superAdmin()->create(['is_active' => true]);
    $salesman = Salesman::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branch->id,
        'is_active' => true,
    ]);

    $catalogOne = Catalog::factory()->create(['name' => 'Luxury Collection']);
    $catalogTwo = Catalog::factory()->create(['name' => 'Premium Collection']);

    $batchOne = CatalogBatch::factory()->create([
        'catalog_id' => $catalogOne->id,
        'branch_id' => $branch->id,
        'available_stock' => 50,
        'allocated_stock' => 10,
    ]);
    $batchTwo = CatalogBatch::factory()->create([
        'catalog_id' => $catalogTwo->id,
        'branch_id' => $branch->id,
        'available_stock' => 30,
        'allocated_stock' => 0,
    ]);

    $this->actingAs($user)
        ->postJson(route('catalog-allocations.store-for-salesman'), [
            'salesman_id' => $salesman->id,
            'allocations' => [
                ['catalog_batch_id' => $batchOne->id, 'quantity' => 15, 'notes' => 'Launch kit'],
                ['catalog_batch_id' => $batchTwo->id, 'quantity' => 8],
            ],
        ])
        ->assertCreated()
        ->assertJsonPath('message', '2 catalogs were allocated to '.$salesman->user->name.'.');

    expect($batchOne->fresh()->allocated_stock)->toBe(25)
        ->and($batchTwo->fresh()->allocated_stock)->toBe(8)
        ->and(CatalogAllocation::query()->where('salesman_id', $salesman->id)->count())->toBe(2);

    $this->actingAs($user)
        ->getJson(route('catalog-allocations.salesman-allocations', $salesman))
        ->assertSuccessful()
        ->assertJsonCount(2, 'data')
        ->assertJsonFragment([
            'catalog' => 'Luxury Collection',
            'quantity' => 15,
            'notes' => 'Launch kit',
        ])
        ->assertJsonFragment([
            'catalog' => 'Premium Collection',
            'quantity' => 8,
        ]);
});

test('assigning more than remaining stock to a salesman is rejected', function () {
    $country = Country::factory()->create();
    $branch = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true]);
    $user = User::factory()->superAdmin()->create(['is_active' => true]);
    $salesman = Salesman::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branch->id,
        'is_active' => true,
    ]);
    $batch = CatalogBatch::factory()->create([
        'branch_id' => $branch->id,
        'available_stock' => 20,
        'allocated_stock' => 15,
    ]);

    $this->actingAs($user)
        ->postJson(route('catalog-allocations.store-for-salesman'), [
            'salesman_id' => $salesman->id,
            'allocations' => [
                ['catalog_batch_id' => $batch->id, 'quantity' => 6],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['allocations.0.quantity']);

    expect($batch->fresh()->allocated_stock)->toBe(15)
        ->and(CatalogAllocation::query()->count())->toBe(0);
});

test('a catalog from another branch cannot be allocated to the salesman', function () {
    $country = Country::factory()->create();
    $branch = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true]);
    $otherBranch = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true]);
    $user = User::factory()->superAdmin()->create(['is_active' => true]);
    $salesman = Salesman::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branch->id,
        'is_active' => true,
    ]);
    $batch = CatalogBatch::factory()->create([
        'branch_id' => $otherBranch->id,
        'available_stock' => 40,
        'allocated_stock' => 0,
    ]);

    $this->actingAs($user)
        ->postJson(route('catalog-allocations.store-for-salesman'), [
            'salesman_id' => $salesman->id,
            'allocations' => [
                ['catalog_batch_id' => $batch->id, 'quantity' => 5],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['allocations.0.catalog_batch_id']);
});
