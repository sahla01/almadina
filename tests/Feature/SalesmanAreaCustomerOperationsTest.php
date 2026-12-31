<?php

use App\Models\Area;
use App\Models\Catalog;
use App\Models\CatalogAllocation;
use App\Models\CatalogBatch;
use App\Models\CatalogDispatch;
use App\Models\Customer;
use App\Models\CustomerCatalogReturn;
use App\Models\CustomerGroup;
use App\Models\Salesman;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('salesman can view details and update customer located in assigned area even if owned by another salesman', function () {
    $user = User::factory()->create(['role' => 'SalesMen']);
    $salesman = Salesman::factory()->create(['user_id' => $user->id]);
    $otherSalesman = Salesman::factory()->create();

    $assignedArea = Area::factory()->create(['name' => 'DEIRA']);
    $unassignedArea = Area::factory()->create(['name' => 'JUMEIRAH']);

    $salesman->areas()->attach($assignedArea->id);

    $customerGroup = CustomerGroup::factory()->create();

    $customerInArea = Customer::factory()->create([
        'salesman_id' => $otherSalesman->id,
        'area_id' => $assignedArea->id,
        'customer_group_id' => $customerGroup->id,
        'name' => 'Customer in Area',
    ]);

    $customerOutsideArea = Customer::factory()->create([
        'salesman_id' => $otherSalesman->id,
        'area_id' => $unassignedArea->id,
        'customer_group_id' => $customerGroup->id,
        'name' => 'Customer Outside Area',
    ]);

    // 1. Details access
    $this->actingAs($user, 'api')
        ->getJson('/api/salesman/customers/'.$customerInArea->id)
        ->assertSuccessful()
        ->assertJsonPath('status', true)
        ->assertJsonPath('result.customer_id', $customerInArea->id);

    $this->actingAs($user, 'api')
        ->getJson('/api/salesman/customers/'.$customerOutsideArea->id)
        ->assertJsonPath('status', false)
        ->assertJsonPath('message', 'Customer not found.');

    // 2. Update access
    $this->actingAs($user, 'api')
        ->putJson('/api/customers/'.$customerInArea->id, [
            'name' => 'Updated Customer In Area',
        ])
        ->assertSuccessful()
        ->assertJsonPath('status', true);

    expect($customerInArea->fresh()->name)->toBe('UPDATED CUSTOMER IN AREA');

    $this->actingAs($user, 'api')
        ->putJson('/api/customers/'.$customerOutsideArea->id, [
            'name' => 'Should Not Update',
        ])
        ->assertStatus(403);
});

test('salesman can record visit for customer located in assigned area', function () {
    $user = User::factory()->create(['role' => 'SalesMen']);
    $salesman = Salesman::factory()->create(['user_id' => $user->id]);
    $otherSalesman = Salesman::factory()->create();

    $assignedArea = Area::factory()->create(['name' => 'AL QUOZ']);
    $salesman->areas()->attach($assignedArea->id);

    $customerGroup = CustomerGroup::factory()->create();

    $customerInArea = Customer::factory()->create([
        'salesman_id' => $otherSalesman->id,
        'area_id' => $assignedArea->id,
        'customer_group_id' => $customerGroup->id,
        'customer_type' => 'individual',
    ]);

    $this->actingAs($user, 'api')
        ->postJson('/api/salesman/visits', [
            'customer_id' => $customerInArea->id,
            'latitude' => 25.1234,
            'longitude' => 55.4321,
            'notes' => 'Visited customer in assigned area',
        ])
        ->assertSuccessful()
        ->assertJsonPath('status', true);

    expect(Visit::query()->where('customer_id', $customerInArea->id)->where('salesman_id', $salesman->id)->exists())->toBeTrue();
});

test('salesman can manage opening stock for customer located in assigned area', function () {
    $user = User::factory()->create(['role' => 'SalesMen']);
    $salesman = Salesman::factory()->create(['user_id' => $user->id]);
    $otherSalesman = Salesman::factory()->create();

    $assignedArea = Area::factory()->create(['name' => 'BUR DUBAI']);
    $salesman->areas()->attach($assignedArea->id);

    $customerGroup = CustomerGroup::factory()->create();
    $customer = Customer::factory()->create([
        'salesman_id' => $otherSalesman->id,
        'area_id' => $assignedArea->id,
        'customer_group_id' => $customerGroup->id,
    ]);

    $catalog = Catalog::factory()->create();

    // Store opening stock
    $this->actingAs($user, 'api')
        ->postJson('/api/opening-stock', [
            'customer_id' => $customer->id,
            'items' => [
                [
                    'catalog_id' => $catalog->id,
                    'quantity' => 10,
                ],
            ],
        ])
        ->assertSuccessful()
        ->assertJsonPath('success', true);

    // Update opening stock
    $this->actingAs($user, 'api')
        ->putJson('/api/opening-stock', [
            'customer_id' => $customer->id,
            'items' => [
                [
                    'catalog_id' => $catalog->id,
                    'quantity' => 15,
                ],
            ],
        ])
        ->assertSuccessful()
        ->assertJsonPath('success', true);
});

test('salesman can view customer catalogs and record return/damage for customer in assigned area', function () {
    $user = User::factory()->create(['role' => 'SalesMen']);
    $salesman = Salesman::factory()->create(['user_id' => $user->id]);
    $otherSalesman = Salesman::factory()->create();

    $assignedArea = Area::factory()->create(['name' => 'KARAMA']);
    $salesman->areas()->attach($assignedArea->id);

    $customerGroup = CustomerGroup::factory()->create();
    $customer = Customer::factory()->create([
        'salesman_id' => $otherSalesman->id,
        'area_id' => $assignedArea->id,
        'customer_group_id' => $customerGroup->id,
    ]);

    $catalog = Catalog::factory()->create();
    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'available_stock' => 100,
        'allocated_stock' => 100,
    ]);
    $allocation = CatalogAllocation::factory()->create([
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'quantity' => 50,
        'consumed_quantity' => 10,
    ]);

    CatalogDispatch::query()->create([
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'catalog_allocation_id' => $allocation->id,
        'quantity' => 10,
        'dispatched_at' => now(),
    ]);

    // Check customer catalogs API
    $this->actingAs($user, 'api')
        ->getJson('/api/customer/'.$customer->id.'/catalogs')
        ->assertSuccessful()
        ->assertJsonPath('customer_id', $customer->id);

    // Check return/damage store API
    $this->actingAs($user, 'api')
        ->postJson('/api/return-damage-store', [
            'source' => 'customer',
            'customer_id' => $customer->id,
            'return' => [
                [
                    'catalog_id' => $catalog->id,
                    'catalog_allocation_id' => $allocation->id,
                    'quantity' => 2,
                    'notes' => 'Returned copy',
                ],
            ],
        ])
        ->assertStatus(201)
        ->assertJsonPath('status', true);
});

test('salesman can dispatch catalog, return, damage and view dispatch report for customer in assigned area', function () {
    $user = User::factory()->create(['role' => 'SalesMen']);
    $salesman = Salesman::factory()->create(['user_id' => $user->id]);
    $otherSalesman = Salesman::factory()->create();

    $assignedArea = Area::factory()->create(['name' => 'SATWA']);
    $salesman->areas()->attach($assignedArea->id);

    $customerGroup = CustomerGroup::factory()->create();
    $customer = Customer::factory()->create([
        'salesman_id' => $otherSalesman->id,
        'area_id' => $assignedArea->id,
        'customer_group_id' => $customerGroup->id,
        'customer_type' => 'individual',
    ]);

    $catalog = Catalog::factory()->create();
    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'available_stock' => 100,
        'allocated_stock' => 100,
    ]);
    $allocation = CatalogAllocation::factory()->create([
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'quantity' => 50,
        'consumed_quantity' => 0,
        'returned_quantity' => 0,
        'damaged_quantity' => 0,
        'status' => 'active',
    ]);

    // 1. Dispatch Catalog
    $this->actingAs($user, 'api')
        ->postJson('/api/catalog-dispatch', [
            'customer_id' => $customer->id,
            'items' => [
                [
                    'catalog_id' => $catalog->id,
                    'quantity' => 5,
                ],
            ],
            'remarks' => 'Dispatch to customer in assigned area',
        ])
        ->assertSuccessful();

    expect(CatalogDispatch::query()->where('customer_id', $customer->id)->where('salesman_id', $salesman->id)->exists())->toBeTrue();

    // 2. Customer Catalog Return
    $this->actingAs($user, 'api')
        ->postJson('/api/customer/catalog-return', [
            'customer_id' => $customer->id,
            'catalog_id' => $catalog->id,
            'catalog_allocation_id' => $allocation->id,
            'quantity' => 1,
            'notes' => 'Return 1 catalog',
        ])
        ->assertStatus(201)
        ->assertJsonPath('status', true);

    // 3. Customer Catalog Damage
    $this->actingAs($user, 'api')
        ->postJson('/api/customer/catalog-damage', [
            'customer_id' => $customer->id,
            'catalog_id' => $catalog->id,
            'catalog_allocation_id' => $allocation->id,
            'quantity' => 1,
            'type' => 'damaged',
            'notes' => 'Damaged 1 catalog',
        ])
        ->assertStatus(201)
        ->assertJsonPath('status', true);

    // 4. Salesman Customer Dispatch Report
    $this->actingAs($user, 'api')
        ->getJson('/api/salesman/dispatch-report/'.$customer->id)
        ->assertSuccessful()
        ->assertJsonPath('status', true)
        ->assertJsonPath('result.customer.customer_id', $customer->id);
});

test('when salesman A collects return of catalog originally dispatched by salesman B, stock is added to salesman A van and B van stock is not increased', function () {
    $userA = User::factory()->create(['role' => 'SalesMen']);
    $salesmanA = Salesman::factory()->create(['user_id' => $userA->id]);

    $userB = User::factory()->create(['role' => 'SalesMen']);
    $salesmanB = Salesman::factory()->create(['user_id' => $userB->id]);

    $area = Area::factory()->create(['name' => 'BARSHA SOUTH']);
    $salesmanA->areas()->attach($area->id);
    $salesmanB->areas()->attach($area->id);

    $customerGroup = CustomerGroup::factory()->create();
    $customer = Customer::factory()->create([
        'salesman_id' => $salesmanB->id,
        'area_id' => $area->id,
        'customer_group_id' => $customerGroup->id,
        'customer_type' => 'individual',
    ]);

    $catalog = Catalog::factory()->create();
    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'available_stock' => 100,
        'allocated_stock' => 10,
    ]);

    // Salesman B was originally allocated 10 copies, and dispatched all 10 to Customer
    $allocationB = CatalogAllocation::factory()->create([
        'salesman_id' => $salesmanB->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'quantity' => 10,
        'consumed_quantity' => 10,
        'returned_quantity' => 0,
        'damaged_quantity' => 0,
        'status' => 'active',
        'source_type' => 'godown',
    ]);

    CatalogDispatch::query()->create([
        'customer_id' => $customer->id,
        'salesman_id' => $salesmanB->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'catalog_allocation_id' => $allocationB->id,
        'quantity' => 10,
        'dispatched_at' => now(),
    ]);

    // Before return: Salesman A has 0 allocations for this catalog
    expect(CatalogAllocation::query()->where('salesman_id', $salesmanA->id)->where('catalog_id', $catalog->id)->exists())->toBeFalse();

    // Salesman A collects a return of 2 catalogs from this customer
    $this->actingAs($userA, 'api')
        ->postJson('/api/customer/catalog-return', [
            'customer_id' => $customer->id,
            'catalog_id' => $catalog->id,
            'catalog_allocation_id' => $allocationB->id,
            'quantity' => 2,
            'notes' => 'Salesman A collecting return',
        ])
        ->assertStatus(201)
        ->assertJsonPath('status', true);

    // 1. Salesman B's allocation was adjusted: quantity reduced to 8, consumed reduced to 8
    $allocationB->refresh();
    expect($allocationB->quantity)->toBe(8);
    expect($allocationB->consumed_quantity)->toBe(8);
    // B's available van stock is still 0 (8 - 8 = 0), not falsely inflated!
    $bAvailable = $allocationB->quantity - $allocationB->consumed_quantity - $allocationB->returned_quantity - $allocationB->damaged_quantity;
    expect($bAvailable)->toBe(0);

    // 2. Salesman A now has a new allocation for 2 copies in his van
    $allocationA = CatalogAllocation::query()
        ->where('salesman_id', $salesmanA->id)
        ->where('catalog_id', $catalog->id)
        ->where('source_type', 'customer_return')
        ->first();

    expect($allocationA)->not->toBeNull();
    expect($allocationA->quantity)->toBe(2);
    expect($allocationA->consumed_quantity)->toBe(0);
    // A's available van stock is 2
    $aAvailable = $allocationA->quantity - $allocationA->consumed_quantity - $allocationA->returned_quantity - $allocationA->damaged_quantity;
    expect($aAvailable)->toBe(2);

    // 3. Salesman A can now dispatch from this newly added allocation to another customer
    $otherCustomer = Customer::factory()->create([
        'salesman_id' => $salesmanA->id,
        'area_id' => $area->id,
        'customer_group_id' => $customerGroup->id,
        'customer_type' => 'individual',
    ]);

    $this->actingAs($userA, 'api')
        ->postJson('/api/catalog-dispatch', [
            'customer_id' => $otherCustomer->id,
            'items' => [
                [
                    'catalog_id' => $catalog->id,
                    'quantity' => 2,
                ],
            ],
            'remarks' => 'Salesman A re-dispatching returned catalog',
        ])
        ->assertSuccessful();

    // Allocation A is now consumed
    expect($allocationA->fresh()->consumed_quantity)->toBe(2);

    // 4. Return record has salesman_id = Salesman B (the dispatching salesman), and created_by = User A (collecting salesman)
    $returnRecord = CustomerCatalogReturn::query()->where('customer_id', $customer->id)->firstOrFail();
    expect($returnRecord->salesman_id)->toBe($salesmanB->id);
    expect($returnRecord->created_by)->toBe($userA->id);

    // Salesman B dispatch report reflects net holding = 8 (10 dispatched - 2 returned)
    $reportB = $this->actingAs($userB, 'api')->getJson('/api/salesman/dispatch-report');
    $reportB->assertSuccessful();
    $custEntry = collect($reportB->json('result.data'))->firstWhere('customer_id', $customer->id);
    expect($custEntry['total_catalogs_count'])->toBe(8);
});

test('when salesman B records opening stock for customer created by salesman A, only salesman B receives the opening stock credit', function () {
    $userA = User::factory()->create(['role' => 'SalesMen']);
    $salesmanA = Salesman::factory()->create(['user_id' => $userA->id]);

    $userB = User::factory()->create(['role' => 'SalesMen']);
    $salesmanB = Salesman::factory()->create(['user_id' => $userB->id]);

    $area = Area::factory()->create(['name' => 'DEIRA CENTRAL']);
    $salesmanA->areas()->attach($area->id);
    $salesmanB->areas()->attach($area->id);

    $customerGroup = CustomerGroup::factory()->create();
    $customer = Customer::factory()->create([
        'salesman_id' => $salesmanA->id,
        'area_id' => $area->id,
        'customer_group_id' => $customerGroup->id,
        'customer_type' => 'individual',
    ]);

    $catalog = Catalog::factory()->create();

    // Salesman B records opening stock of 10 catalogs for Customer
    $this->actingAs($userB, 'api')
        ->postJson('/api/opening-stock', [
            'customer_id' => $customer->id,
            'items' => [
                [
                    'catalog_id' => $catalog->id,
                    'quantity' => 10,
                ],
            ],
        ])
        ->assertSuccessful();

    // Check Salesman B dashboard: today's dispatch includes opening stock = 10
    $responseB = $this->actingAs($userB, 'api')->getJson('/api/salesman/dashboard');
    $responseB->assertSuccessful();
    expect((int) $responseB->json('result.today_overview.catalog_dispatch'))->toBe(10);

    // Check Salesman A dashboard: today's dispatch must be 0!
    $responseA = $this->actingAs($userA, 'api')->getJson('/api/salesman/dashboard');
    $responseA->assertSuccessful();
    expect((int) $responseA->json('result.today_overview.catalog_dispatch'))->toBe(0);
});
