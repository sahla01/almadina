<?php

use App\Models\Branch;
use App\Models\Catalog;
use App\Models\CatalogAllocation;
use App\Models\CatalogBatch;
use App\Models\CatalogDispatch;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Salesman;
use App\Models\User;
use App\Repositories\CatalogRepository;
use App\Support\RolesBootstrap;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    RolesBootstrap::ensureSeeded();
});

test('customer damage or loss on dispatched catalogs does not change catalog details current stock', function () {
    $branch = Branch::factory()->create(['is_active' => true]);
    $salesmanUser = User::factory()->create(['is_active' => true, 'branch_id' => $branch->id]);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'branch_id' => $branch->id,
        'is_active' => true,
    ]);
    $customerGroup = CustomerGroup::factory()->create();
    $customer = Customer::factory()->create([
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'customer_group_id' => $customerGroup->id,
    ]);

    $catalog = Catalog::factory()->create();
    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'available_stock' => 100,
        'allocated_stock' => 30,
    ]);

    $allocation = CatalogAllocation::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
        'quantity' => 30,
        'consumed_quantity' => 10,
        'returned_quantity' => 0,
        'damaged_quantity' => 0,
        'status' => 'active',
    ]);

    $dispatch = CatalogDispatch::factory()->create([
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'catalog_allocation_id' => $allocation->id,
        'quantity' => 10,
    ]);

    $catalogRepo = app(CatalogRepository::class);

    // Initial state:
    // Godown Stock = 100 - 30 = 70
    // Salesman remaining = 30 - 10 = 20
    // Current stock = 70 + 20 = 90
    $initialDetail = $catalogRepo->detail($catalog);
    expect($initialDetail['stats']['current_stock'])->toBe(90)
        ->and($initialDetail['stats']['godown_stock'])->toBe(70)
        ->and($initialDetail['stats']['dispatched'])->toBe(10);

    // Customer reports 2 catalogs damaged/lost from dispatched catalogs
    $this->actingAs($salesmanUser, 'api')
        ->postJson('/api/return-damage-store', [
            'source' => 'customer',
            'customer_id' => $customer->id,
            'damage' => [[
                'catalog_id' => $catalog->id,
                'quantity' => 2,
                'type' => 'damaged',
            ]],
        ])
        ->assertCreated();

    // In Catalog Details, current_stock should NOT update (remain 90)
    $detailAfterDamage = $catalogRepo->detail($catalog);
    expect($detailAfterDamage['stats']['current_stock'])->toBe(90)
        ->and($detailAfterDamage['stats']['godown_stock'])->toBe(70)
        ->and($detailAfterDamage['stats']['dispatched'])->toBe(8);
});

test('customer return increases catalog details current stock', function () {
    $branch = Branch::factory()->create(['is_active' => true]);
    $salesmanUser = User::factory()->create(['is_active' => true, 'branch_id' => $branch->id]);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'branch_id' => $branch->id,
        'is_active' => true,
    ]);
    $customerGroup = CustomerGroup::factory()->create();
    $customer = Customer::factory()->create([
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'customer_group_id' => $customerGroup->id,
    ]);

    $catalog = Catalog::factory()->create();
    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'available_stock' => 100,
        'allocated_stock' => 30,
    ]);

    $allocation = CatalogAllocation::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
        'quantity' => 30,
        'consumed_quantity' => 10,
        'returned_quantity' => 0,
        'damaged_quantity' => 0,
        'status' => 'active',
    ]);

    $dispatch = CatalogDispatch::factory()->create([
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'catalog_allocation_id' => $allocation->id,
        'quantity' => 10,
    ]);

    $catalogRepo = app(CatalogRepository::class);

    // Initial state: current_stock = 90
    $initialDetail = $catalogRepo->detail($catalog);
    expect($initialDetail['stats']['current_stock'])->toBe(90);

    // Customer returns 4 catalogs back to the salesman
    $this->actingAs($salesmanUser, 'api')
        ->postJson('/api/return-damage-store', [
            'source' => 'customer',
            'customer_id' => $customer->id,
            'return' => [[
                'catalog_id' => $catalog->id,
                'quantity' => 4,
            ]],
        ])
        ->assertCreated();

    // In Catalog Details, current_stock should INCREASE by 4 (to 94)
    $detailAfterReturn = $catalogRepo->detail($catalog);
    expect($detailAfterReturn['stats']['current_stock'])->toBe(94)
        ->and($detailAfterReturn['stats']['godown_stock'])->toBe(70)
        ->and($detailAfterReturn['stats']['dispatched'])->toBe(6)
        ->and($detailAfterReturn['salesmen'][0]['remaining'])->toBe(24);
});
