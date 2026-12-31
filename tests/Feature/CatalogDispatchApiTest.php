<?php

use App\Models\Catalog;
use App\Models\CatalogAllocation;
use App\Models\CatalogBatch;
use App\Models\CatalogDispatch;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Salesman;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * @return array{user: User, salesman: Salesman, customer: Customer, visit: Visit, catalog: Catalog, batch: CatalogBatch}
 */
function createDispatchContext(): array
{
    $user = User::factory()->create([
        'role' => 'SalesMen',
        'is_active' => true,
    ]);
    $salesman = Salesman::factory()->create([
        'user_id' => $user->id,
        'is_active' => true,
    ]);
    $customer = Customer::factory()->create([
        'salesman_id' => $salesman->id,
        'customer_group_id' => CustomerGroup::factory(),
    ]);
    $visit = Visit::factory()->create([
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'visit_type' => 'distribution',
    ]);
    $catalog = Catalog::factory()->create(['name' => 'Luxury Collection']);
    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'batch_number' => 'B-2026-05-001',
        'available_stock' => 200,
        'allocated_stock' => 100,
    ]);

    return compact('user', 'salesman', 'customer', 'visit', 'catalog', 'batch');
}

test('guests cannot dispatch catalog', function () {
    $this->postJson('/api/catalog-dispatch', [])
        ->assertUnauthorized();
});

test('individual customers can receive a catalog dispatch without a customer location', function () {
    [
        'user' => $user,
        'salesman' => $salesman,
        'customer' => $customer,
        'catalog' => $catalog,
        'batch' => $batch,
    ] = createDispatchContext();

    $customer->update([
        'customer_type' => 'individual',
        'latitude' => null,
        'longitude' => null,
    ]);

    CatalogAllocation::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
        'quantity' => 10,
        'status' => 'active',
    ]);

    $this->actingAs($user, 'api')
        ->postJson('/api/catalog-dispatch', [
            'customer_id' => $customer->id,
            'items' => [
                ['catalog_id' => $catalog->id, 'quantity' => 1],
            ],
        ])
        ->assertSuccessful()
        ->assertJsonPath('status', true);
});

test('dispatching catalog increments allocation consumed quantity', function () {
    [
        'user' => $user,
        'salesman' => $salesman,
        'customer' => $customer,
        'visit' => $visit,
        'catalog' => $catalog,
        'batch' => $batch,
    ] = createDispatchContext();

    $allocation = CatalogAllocation::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
        'quantity' => 50,
        'returned_quantity' => 5,
        'consumed_quantity' => 10,
        'status' => 'active',
    ]);

    $response = $this->actingAs($user, 'api')
        ->postJson('/api/catalog-dispatch', [
            'customer_id' => $customer->id,
            'items' => [
                ['catalog_id' => $catalog->id, 'quantity' => 8],
            ],
            'remarks' => 'Handed over at shop',
        ])
        ->assertSuccessful()
        ->assertJsonPath('status', true)
        ->assertJsonPath('message', 'Catalog dispatched successfully.');

    $dispatchId = $response->json('result.dispatch_id');

    expect($dispatchId)->not->toBeNull();

    $allocation->refresh();
    expect($allocation->consumed_quantity)->toBe(18)
        ->and($batch->fresh()->available_stock)->toBe(200);

    $dispatch = CatalogDispatch::query()->findOrFail($dispatchId);

    expect($dispatch->catalog_allocation_id)->toBe($allocation->id)
        ->and($dispatch->salesman_id)->toBe($salesman->id)
        ->and($dispatch->quantity)->toBe(8)
        ->and($dispatch->notes)->toBe('Handed over at shop')
        ->and($dispatch->catalog_batch_id)->toBe($batch->id);

    $movement = StockMovement::query()
        ->where('reference_type', CatalogDispatch::class)
        ->where('reference_id', $dispatch->id)
        ->first();

    expect($movement)->not->toBeNull()
        ->and($movement->catalog_id)->toBe($catalog->id)
        ->and($movement->catalog_batch_id)->toBe($batch->id)
        ->and($movement->salesman_id)->toBe($salesman->id)
        ->and($movement->movement_type)->toBe('outgoing')
        ->and($movement->quantity)->toBe(8)
        ->and($movement->notes)->toBe('Handed over at shop')
        ->and($movement->performed_by)->toBe($user->id);
});

test('dispatch fails when allocated remaining stock is insufficient', function () {
    [
        'user' => $user,
        'salesman' => $salesman,
        'customer' => $customer,
        'visit' => $visit,
        'catalog' => $catalog,
        'batch' => $batch,
    ] = createDispatchContext();

    CatalogAllocation::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
        'quantity' => 20,
        'returned_quantity' => 5,
        'consumed_quantity' => 10,
        'status' => 'active',
    ]);

    $this->actingAs($user, 'api')
        ->postJson('/api/catalog-dispatch', [
            'customer_id' => $customer->id,
            'items' => [
                ['catalog_id' => $catalog->id, 'quantity' => 10],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['quantity']);

    expect(CatalogDispatch::query()->count())->toBe(0)
        ->and(StockMovement::query()->count())->toBe(0)
        ->and(CatalogAllocation::query()->value('consumed_quantity'))->toBe(10);
});

test('dispatch fails when salesman has no allocation for the catalog', function () {
    [
        'user' => $user,
        'customer' => $customer,
        'catalog' => $catalog,
    ] = createDispatchContext();

    $this->actingAs($user, 'api')
        ->postJson('/api/catalog-dispatch', [
            'customer_id' => $customer->id,
            'items' => [
                ['catalog_id' => $catalog->id, 'quantity' => 1],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['quantity']);
});

test('dispatch consumes stock across multiple allocations for the same batch', function () {
    [
        'user' => $user,
        'salesman' => $salesman,
        'customer' => $customer,
        'visit' => $visit,
        'catalog' => $catalog,
        'batch' => $batch,
    ] = createDispatchContext();

    $first = CatalogAllocation::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
        'quantity' => 10,
        'returned_quantity' => 0,
        'consumed_quantity' => 7,
        'status' => 'active',
        'allocated_at' => now()->subDay(),
    ]);
    $second = CatalogAllocation::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
        'quantity' => 20,
        'returned_quantity' => 0,
        'consumed_quantity' => 0,
        'status' => 'active',
        'allocated_at' => now(),
    ]);

    $this->actingAs($user, 'api')
        ->postJson('/api/catalog-dispatch', [
            'customer_id' => $customer->id,
            'items' => [
                ['catalog_id' => $catalog->id, 'quantity' => 8],
            ],
        ])
        ->assertSuccessful();

    $first->refresh();
    $second->refresh();

    expect($first->consumed_quantity)->toBe(10)
        ->and($second->consumed_quantity)->toBe(5)
        ->and(CatalogDispatch::query()->count())->toBe(1)
        ->and(CatalogDispatch::query()->sum('quantity'))->toBe(8)
        ->and(StockMovement::query()->count())->toBe(1)
        ->and(StockMovement::query()->sum('quantity'))->toBe(8);

    $dispatch = CatalogDispatch::query()->first();

    expect($dispatch->quantity)->toBe(8)
        ->and($dispatch->catalog_allocation_id)->toBe($first->id)
        ->and($dispatch->catalog_batch_id)->toBe($batch->id);

    $movement = StockMovement::query()
        ->where('reference_type', CatalogDispatch::class)
        ->first();

    expect($movement)->not->toBeNull()
        ->and($movement->quantity)->toBe(8)
        ->and($movement->movement_type)->toBe('outgoing')
        ->and($movement->salesman_id)->toBe($salesman->id)
        ->and($movement->catalog_batch_id)->toBe($batch->id);
});

test('dispatching multiple catalogs in single request with separate quantities', function () {
    [
        'user' => $user,
        'salesman' => $salesman,
        'customer' => $customer,
        'visit' => $visit,
        'catalog' => $catalog1,
        'batch' => $batch1,
    ] = createDispatchContext();

    $catalog2 = Catalog::factory()->create(['name' => 'Winter Special']);
    $batch2 = CatalogBatch::factory()->create([
        'catalog_id' => $catalog2->id,
        'batch_number' => 'B-2026-05-002',
        'available_stock' => 200,
    ]);

    $alloc1 = CatalogAllocation::factory()->create([
        'catalog_id' => $catalog1->id,
        'catalog_batch_id' => $batch1->id,
        'salesman_id' => $salesman->id,
        'quantity' => 20,
        'consumed_quantity' => 5,
        'status' => 'active',
    ]);

    $alloc2 = CatalogAllocation::factory()->create([
        'catalog_id' => $catalog2->id,
        'catalog_batch_id' => $batch2->id,
        'salesman_id' => $salesman->id,
        'quantity' => 15,
        'consumed_quantity' => 3,
        'status' => 'active',
    ]);

    $response = $this->actingAs($user, 'api')
        ->postJson('/api/catalog-dispatch', [
            'customer_id' => $customer->id,
            'items' => [
                ['catalog_id' => $catalog1->id, 'quantity' => 10],
                ['catalog_id' => $catalog2->id, 'quantity' => 7],
            ],
            'remarks' => 'Bulk batch dispatch',
        ])
        ->assertSuccessful()
        ->assertJsonPath('status', true)
        ->assertJsonPath('message', 'Catalog dispatched successfully.');

    $dispatchIds = $response->json('result.dispatch_ids');
    expect($dispatchIds)->toHaveCount(2);

    $alloc1->refresh();
    $alloc2->refresh();

    expect($alloc1->consumed_quantity)->toBe(15)
        ->and($alloc2->consumed_quantity)->toBe(10);

    expect(CatalogDispatch::query()->count())->toBe(2)
        ->and(StockMovement::query()->count())->toBe(2);
});

test('dispatching multiple catalogs fails if any catalog has insufficient stock', function () {
    [
        'user' => $user,
        'salesman' => $salesman,
        'customer' => $customer,
        'visit' => $visit,
        'catalog' => $catalog1,
        'batch' => $batch1,
    ] = createDispatchContext();

    $catalog2 = Catalog::factory()->create(['name' => 'Summer Special']);
    $batch2 = CatalogBatch::factory()->create([
        'catalog_id' => $catalog2->id,
        'batch_number' => 'B-2026-05-003',
    ]);

    CatalogAllocation::factory()->create([
        'catalog_id' => $catalog1->id,
        'catalog_batch_id' => $batch1->id,
        'salesman_id' => $salesman->id,
        'quantity' => 20,
        'consumed_quantity' => 5,
        'status' => 'active',
    ]);

    CatalogAllocation::factory()->create([
        'catalog_id' => $catalog2->id,
        'catalog_batch_id' => $batch2->id,
        'salesman_id' => $salesman->id,
        'quantity' => 5,
        'consumed_quantity' => 3,
        'status' => 'active',
    ]);

    $this->actingAs($user, 'api')
        ->postJson('/api/catalog-dispatch', [
            'customer_id' => $customer->id,
            'items' => [
                ['catalog_id' => $catalog1->id, 'quantity' => 10],
                ['catalog_id' => $catalog2->id, 'quantity' => 10],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['quantity']);

    expect(CatalogDispatch::query()->count())->toBe(0)
        ->and(StockMovement::query()->count())->toBe(0);
});

test('dispatch uses the oldest remaining catalog batch when quantity fits that batch', function () {
    [
        'user' => $user,
        'salesman' => $salesman,
        'customer' => $customer,
        'catalog' => $catalog,
        'batch' => $olderBatch,
    ] = createDispatchContext();

    $olderBatch->update([
        'batch_number' => 'B-2026-04-001',
        'distribution_date' => now()->subDays(10),
        'available_stock' => 200,
    ]);

    $newerBatch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'batch_number' => 'B-2026-05-010',
        'distribution_date' => now()->subDay(),
        'available_stock' => 200,
    ]);

    CatalogAllocation::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $olderBatch->id,
        'salesman_id' => $salesman->id,
        'quantity' => 10,
        'consumed_quantity' => 0,
        'status' => 'active',
        'allocated_at' => now()->subDays(10),
    ]);
    CatalogAllocation::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $newerBatch->id,
        'salesman_id' => $salesman->id,
        'quantity' => 10,
        'consumed_quantity' => 0,
        'status' => 'active',
        'allocated_at' => now()->subDay(),
    ]);

    $this->actingAs($user, 'api')
        ->postJson('/api/catalog-dispatch', [
            'customer_id' => $customer->id,
            'items' => [
                ['catalog_id' => $catalog->id, 'quantity' => 8],
            ],
        ])
        ->assertSuccessful();

    expect(CatalogDispatch::query()->count())->toBe(1)
        ->and(CatalogDispatch::query()->value('catalog_batch_id'))->toBe($olderBatch->id)
        ->and(CatalogDispatch::query()->value('quantity'))->toBe(8)
        ->and(StockMovement::query()->count())->toBe(1)
        ->and(StockMovement::query()->value('catalog_batch_id'))->toBe($olderBatch->id);
});

test('dispatch consumes oldest catalog batches first when quantity spans batches', function () {
    [
        'user' => $user,
        'salesman' => $salesman,
        'customer' => $customer,
        'catalog' => $catalog,
        'batch' => $olderBatch,
    ] = createDispatchContext();

    $olderBatch->update([
        'batch_number' => 'B-2026-04-001',
        'distribution_date' => now()->subDays(10),
        'available_stock' => 200,
    ]);

    $newerBatch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'batch_number' => 'B-2026-05-010',
        'distribution_date' => now()->subDay(),
        'available_stock' => 200,
    ]);

    $olderAllocation = CatalogAllocation::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $olderBatch->id,
        'salesman_id' => $salesman->id,
        'quantity' => 5,
        'consumed_quantity' => 0,
        'status' => 'active',
        'allocated_at' => now()->subDays(10),
    ]);
    $newerAllocation = CatalogAllocation::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $newerBatch->id,
        'salesman_id' => $salesman->id,
        'quantity' => 10,
        'consumed_quantity' => 0,
        'status' => 'active',
        'allocated_at' => now()->subDay(),
    ]);

    $this->actingAs($user, 'api')
        ->postJson('/api/catalog-dispatch', [
            'customer_id' => $customer->id,
            'items' => [
                ['catalog_id' => $catalog->id, 'quantity' => 8],
            ],
        ])
        ->assertSuccessful();

    $olderAllocation->refresh();
    $newerAllocation->refresh();

    expect($olderAllocation->consumed_quantity)->toBe(5)
        ->and($newerAllocation->consumed_quantity)->toBe(3)
        ->and(CatalogDispatch::query()->count())->toBe(2)
        ->and(CatalogDispatch::query()->sum('quantity'))->toBe(8)
        ->and(StockMovement::query()->count())->toBe(2);

    $dispatches = CatalogDispatch::query()->orderBy('id')->get();

    expect($dispatches[0]->catalog_batch_id)->toBe($olderBatch->id)
        ->and($dispatches[0]->quantity)->toBe(5)
        ->and($dispatches[1]->catalog_batch_id)->toBe($newerBatch->id)
        ->and($dispatches[1]->quantity)->toBe(3);
});
