<?php

use App\Models\Branch;
use App\Models\Catalog;
use App\Models\CatalogAllocation;
use App\Models\CatalogBatch;
use App\Models\CatalogDispatch;
use App\Models\Customer;
use App\Models\CustomerCatalogDamage;
use App\Models\CustomerCatalogReturn;
use App\Models\CustomerGroup;
use App\Models\OpeningStock;
use App\Models\Salesman;
use App\Models\SalesmanCatalogReturn;
use App\Models\StockMovement;
use App\Models\User;
use App\Repositories\StockMovementRepository;
use App\Support\RolesBootstrap;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    RolesBootstrap::ensureSeeded();
});

test('point 1: customer return does not increase godown stock and increases available stock in stock movements', function () {
    $branch = Branch::factory()->create();
    $admin = User::factory()->superAdmin()->create(['branch_id' => $branch->id, 'is_active' => true]);
    $salesmanUser = User::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);
    $salesman = Salesman::factory()->create(['user_id' => $salesmanUser->id, 'branch_id' => $branch->id]);
    $customerGroup = CustomerGroup::factory()->create();
    $customer = Customer::factory()->create(['branch_id' => $branch->id, 'salesman_id' => $salesman->id, 'customer_group_id' => $customerGroup->id]);

    $catalog = Catalog::factory()->create();
    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'available_stock' => 100,
        'allocated_stock' => 50,
    ]);

    // Initial incoming movement
    StockMovement::query()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'movement_type' => 'incoming',
        'quantity' => 100,
        'created_at' => now()->subMinutes(10),
    ]);

    // Allocation to salesman: 50 (godown was 100 -> 50, available was 100)
    StockMovement::query()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
        'movement_type' => 'allocated',
        'quantity' => 50,
        'created_at' => now()->subMinutes(8),
    ]);

    // Dispatch to customer: 20 (godown remains 50, available 100 -> 80)
    StockMovement::query()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
        'movement_type' => 'outgoing',
        'quantity' => 20,
        'reference_type' => CatalogDispatch::class,
        'created_at' => now()->subMinutes(6),
    ]);

    // Customer returns 5 to salesman
    $customerReturn = CustomerCatalogReturn::query()->create([
        'code' => 'RET-001',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'quantity' => 5,
        'returned_at' => now()->subMinutes(4),
        'created_by' => $salesmanUser->id,
    ]);

    $returnMovement = StockMovement::query()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
        'movement_type' => 'return',
        'quantity' => 5,
        'reference_type' => CustomerCatalogReturn::class,
        'reference_id' => $customerReturn->id,
        'notes' => 'Catalog returned from customer to salesman',
        'created_at' => now()->subMinutes(4),
    ]);

    $repo = app(StockMovementRepository::class);
    $paginator = $repo->paginate(['catalog_id' => $catalog->id]);
    $rows = collect($paginator->items())->keyBy('id');

    // Godown stock should remain 50 (NOT 55) because customer returned to salesman, not godown.
    // Available stock should increase back from 80 to 85.
    expect($rows[$returnMovement->id]['godown_stock'])->toBe(50)
        ->and($rows[$returnMovement->id]['available_stock'])->toBe(85);
});

test('point 2: customer loss or damage does not decrease available stock in stock movements', function () {
    $branch = Branch::factory()->create();
    $salesmanUser = User::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);
    $salesman = Salesman::factory()->create(['user_id' => $salesmanUser->id, 'branch_id' => $branch->id]);
    $customerGroup = CustomerGroup::factory()->create();
    $customer = Customer::factory()->create(['branch_id' => $branch->id, 'salesman_id' => $salesman->id, 'customer_group_id' => $customerGroup->id]);

    $catalog = Catalog::factory()->create();
    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'available_stock' => 100,
        'allocated_stock' => 50,
    ]);

    // Initial incoming: 100
    StockMovement::query()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'movement_type' => 'incoming',
        'quantity' => 100,
        'created_at' => now()->subMinutes(10),
    ]);

    // Allocation: 50
    StockMovement::query()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
        'movement_type' => 'allocated',
        'quantity' => 50,
        'created_at' => now()->subMinutes(8),
    ]);

    // Dispatch: 20 (Available stock becomes 80)
    StockMovement::query()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
        'movement_type' => 'outgoing',
        'quantity' => 20,
        'reference_type' => CatalogDispatch::class,
        'created_at' => now()->subMinutes(6),
    ]);

    // Customer damage: 2 (Already deducted on dispatch, so available stock must remain 80)
    $custDamage = CustomerCatalogDamage::query()->create([
        'code' => 'DMG-001',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'type' => 'damaged',
        'quantity' => 2,
        'status' => 'reported',
        'reported_at' => now()->subMinutes(4),
        'created_by' => $salesmanUser->id,
    ]);

    $damageMovement = StockMovement::query()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
        'movement_type' => 'damage',
        'quantity' => 2,
        'reference_type' => CustomerCatalogDamage::class,
        'reference_id' => $custDamage->id,
        'notes' => 'Customer catalog damaged',
        'created_at' => now()->subMinutes(4),
    ]);

    $repo = app(StockMovementRepository::class);
    $paginator = $repo->paginate(['catalog_id' => $catalog->id]);
    $rows = collect($paginator->items())->keyBy('id');

    // Available stock should remain 80 (not 78), and godown stock remains 50
    expect($rows[$damageMovement->id]['available_stock'])->toBe(80)
        ->and($rows[$damageMovement->id]['godown_stock'])->toBe(50);
});

test('point 3: salesman return to godown creates only 1 entry with unchanged available stock and increased godown stock', function () {
    $branch = Branch::factory()->create();
    $salesmanUser = User::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);
    $salesman = Salesman::factory()->create(['user_id' => $salesmanUser->id, 'branch_id' => $branch->id]);

    $catalog = Catalog::factory()->create();
    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'available_stock' => 100,
        'allocated_stock' => 40,
    ]);

    $allocation = CatalogAllocation::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
        'quantity' => 40,
        'consumed_quantity' => 0,
        'returned_quantity' => 0,
        'damaged_quantity' => 0,
        'status' => 'active',
    ]);

    // Initial incoming: 100
    StockMovement::query()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'movement_type' => 'incoming',
        'quantity' => 100,
        'created_at' => now()->subMinutes(10),
    ]);

    // Allocation: 40 (Godown = 60, Available = 100)
    StockMovement::query()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
        'movement_type' => 'allocated',
        'quantity' => 40,
        'created_at' => now()->subMinutes(8),
    ]);

    // Salesman returns 10 to godown via API service
    $this->actingAs($salesmanUser, 'api')
        ->postJson('/api/salesman/catalog-return', [
            'catalog_id' => $catalog->id,
            'catalog_allocation_id' => $allocation->id,
            'quantity' => 10,
        ])
        ->assertCreated();

    // Verify ONLY ONE stock movement created for this return (no duplicate outgoing)
    $movements = StockMovement::query()
        ->where('reference_type', SalesmanCatalogReturn::class)
        ->get();

    expect($movements)->toHaveCount(1)
        ->and($movements->first()->movement_type)->toBe('return');

    $repo = app(StockMovementRepository::class);
    $paginator = $repo->paginate(['catalog_id' => $catalog->id]);
    $rows = collect($paginator->items())->keyBy('id');

    // Available stock must NOT change (remains 100), and godown stock MUST increase from 60 to 70
    $returnRow = $rows[$movements->first()->id];
    expect($returnRow['available_stock'])->toBe(100)
        ->and($returnRow['godown_stock'])->toBe(70);
});

test('point 4: salesman damage decreases available stock and does not change godown stock', function () {
    $branch = Branch::factory()->create();
    $salesmanUser = User::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);
    $salesman = Salesman::factory()->create(['user_id' => $salesmanUser->id, 'branch_id' => $branch->id]);

    $catalog = Catalog::factory()->create();
    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'available_stock' => 100,
        'allocated_stock' => 50,
    ]);

    $allocation = CatalogAllocation::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
        'quantity' => 50,
        'consumed_quantity' => 0,
        'returned_quantity' => 0,
        'damaged_quantity' => 0,
        'status' => 'active',
    ]);

    // Initial incoming: 100
    StockMovement::query()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'movement_type' => 'incoming',
        'quantity' => 100,
        'created_at' => now()->subMinutes(10),
    ]);

    // Allocation: 50 (Godown = 50, Available = 100)
    StockMovement::query()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
        'movement_type' => 'allocated',
        'quantity' => 50,
        'created_at' => now()->subMinutes(8),
    ]);

    // Salesman reports 3 damaged from salesman stock
    $this->actingAs($salesmanUser, 'api')
        ->postJson('/api/return-damage-store', [
            'source' => 'my_stock',
            'damage' => [[
                'catalog_id' => $catalog->id,
                'catalog_allocation_id' => $allocation->id,
                'quantity' => 3,
            ]],
        ])
        ->assertCreated();

    $damageMovement = StockMovement::query()
        ->where('movement_type', 'damage')
        ->where('catalog_batch_id', $batch->id)
        ->first();

    expect($damageMovement)->not->toBeNull();

    $repo = app(StockMovementRepository::class);
    $paginator = $repo->paginate(['catalog_id' => $catalog->id]);
    $rows = collect($paginator->items())->keyBy('id');

    // Available stock must decrease from 100 to 97, godown stock remains 50
    expect($rows[$damageMovement->id]['available_stock'])->toBe(97)
        ->and($rows[$damageMovement->id]['godown_stock'])->toBe(50);
});

test('point 5: opening stock return increases available stock and does not change godown stock', function () {
    $branch = Branch::factory()->create();
    $salesmanUser = User::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);
    $salesman = Salesman::factory()->create(['user_id' => $salesmanUser->id, 'branch_id' => $branch->id]);
    $customerGroup = CustomerGroup::factory()->create();
    $customer = Customer::factory()->create(['branch_id' => $branch->id, 'salesman_id' => $salesman->id, 'customer_group_id' => $customerGroup->id]);

    $catalog = Catalog::factory()->create();
    $openingStock = OpeningStock::query()->create([
        'code' => 'OPN-001',
        'customer_id' => $customer->id,
        'catalog_id' => $catalog->id,
        'quantity' => 10,
    ]);

    // Customer returns 4 opening stock catalogs to salesman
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

    $returnMovement = StockMovement::query()
        ->where('movement_type', 'return')
        ->where('reference_type', CustomerCatalogReturn::class)
        ->first();

    expect($returnMovement)->not->toBeNull()
        ->and($returnMovement->quantity)->toBe(4);

    $repo = app(StockMovementRepository::class);
    $paginator = $repo->paginate(['catalog_id' => $catalog->id]);
    $rows = collect($paginator->items())->keyBy('id');

    // Available stock must be 4, godown stock must be 0 (no change to godown)
    expect($rows[$returnMovement->id]['available_stock'])->toBe(4)
        ->and($rows[$returnMovement->id]['godown_stock'])->toBe(0);
});
