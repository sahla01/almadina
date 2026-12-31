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
use App\Models\User;
use App\Models\Visit;
use App\Support\RolesBootstrap;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('branch catalog stock detail api returns catalog stock summary and salesmen breakdown', function () {
    RolesBootstrap::ensureSeeded();

    $branch = Branch::factory()->create(['is_active' => true]);
    $director = User::factory()->director()->create([
        'is_active' => true,
        'branch_id' => $branch->id,
    ]);
    $director->branches()->sync([$branch->id]);

    $salesmanUser1 = User::factory()->create([
        'name' => 'SHANA',
        'is_active' => true,
        'branch_id' => $branch->id,
    ]);
    $salesman1 = Salesman::factory()->create([
        'user_id' => $salesmanUser1->id,
        'employee_code' => 'EMP00020',
        'branch_id' => $branch->id,
    ]);

    $salesmanUser2 = User::factory()->create([
        'name' => 'RAHUL',
        'is_active' => true,
        'branch_id' => $branch->id,
    ]);
    $salesman2 = Salesman::factory()->create([
        'user_id' => $salesmanUser2->id,
        'employee_code' => 'EMP00021',
        'branch_id' => $branch->id,
    ]);

    $customerGroup = CustomerGroup::factory()->create();
    $customer1 = Customer::factory()->create([
        'branch_id' => $branch->id,
        'salesman_id' => $salesman1->id,
        'customer_group_id' => $customerGroup->id,
    ]);

    $catalog = Catalog::factory()->create([
        'name' => 'new curtain',
        'code' => 'CAT00036',
    ]);

    // Batch for catalog: Available = 100, Allocated = 30
    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'available_stock' => 100,
        'allocated_stock' => 30,
    ]);

    // Allocation to Salesman 1: 20, consumed: 5
    CatalogAllocation::query()->create([
        'code' => 'ALC-001',
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman1->id,
        'quantity' => 20,
        'consumed_quantity' => 5,
        'returned_quantity' => 0,
        'damaged_quantity' => 0,
        'status' => 'active',
        'allocated_by' => $director->id,
        'allocated_at' => now(),
    ]);

    // Allocation to Salesman 2: 10, consumed: 0
    CatalogAllocation::query()->create([
        'code' => 'ALC-002',
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman2->id,
        'quantity' => 10,
        'consumed_quantity' => 0,
        'returned_quantity' => 0,
        'damaged_quantity' => 0,
        'status' => 'active',
        'allocated_by' => $director->id,
        'allocated_at' => now(),
    ]);

    // Salesman 1 dispatches: 5
    $visit = Visit::factory()->create([
        'salesman_id' => $salesman1->id,
        'customer_id' => $customer1->id,
        'visit_date' => now()->subDays(2),
        'visit_type' => 'distribution',
    ]);
    CatalogDispatch::factory()->create([
        'visit_id' => $visit->id,
        'salesman_id' => $salesman1->id,
        'customer_id' => $customer1->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'quantity' => 5,
        'dispatched_at' => now()->subDays(2),
    ]);

    // Salesman 1 opening stock: 2
    OpeningStock::query()->create([
        'code' => 'OS-SHANA1',
        'catalog_id' => $catalog->id,
        'customer_id' => $customer1->id,
        'quantity' => 2,
        'added_by' => $salesmanUser1->id,
        'added_at' => now()->subDays(2),
    ]);

    // Customer return for Salesman 1: 1
    CustomerCatalogReturn::query()->create([
        'code' => 'RET-SHANA1',
        'customer_id' => $customer1->id,
        'salesman_id' => $salesman1->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'quantity' => 1,
        'returned_at' => now()->subDays(1),
        'created_by' => $salesmanUser1->id,
    ]);

    // Customer damage for Salesman 1: 1
    CustomerCatalogDamage::query()->create([
        'code' => 'DMG-SHANA1',
        'customer_id' => $customer1->id,
        'salesman_id' => $salesman1->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'type' => 'damage',
        'quantity' => 1,
        'status' => 'approved',
        'reported_at' => now()->subDays(1),
        'created_by' => $salesmanUser1->id,
    ]);

    // Expected for Salesman 1:
    // Allocated: 20
    // Remaining: 20 - 5 = 15
    // Dispatched: 5 (dispatch) + 2 (opening) - 1 (return) - 1 (damage) = 5

    // Expected for Salesman 2:
    // Allocated: 10
    // Remaining: 10
    // Dispatched: 0

    // Expected Catalog total in branch:
    // total_stock: 100
    // allocated_stock: 30
    // godown_stock: 100 - 30 = 70
    // salesman_remaining: 15 + 10 = 25
    // current_stock: 70 + 25 = 95
    // dispatched_stock: 5

    // Test URL variation 1: /api/branch-stock-detail/{branch}/catalog/{catalog}
    $response = $this->actingAs($director, 'api')
        ->getJson("/api/branch-stock-detail/{$branch->id}/catalog/{$catalog->id}")
        ->assertSuccessful()
        ->assertJsonPath('status', true);

    $result = $response->json('result');

    expect($result['branch']['id'])->toBe($branch->id)
        ->and($result['catalog']['id'])->toBe($catalog->id)
        ->and($result['catalog']['catalog_name'])->toBe('new curtain')
        ->and($result['catalog']['total_stock'])->toBe(100)
        ->and($result['catalog']['allocated_stock'])->toBe(30)
        ->and($result['catalog']['godown_stock'])->toBe(70)
        ->and($result['catalog']['salesman_remaining'])->toBe(25)
        ->and($result['catalog']['current_stock'])->toBe(95)
        ->and($result['catalog']['dispatched_stock'])->toBe(7);

    $salesmen = collect($result['salesmen']);
    $s1 = $salesmen->firstWhere('id', $salesman1->id);
    $s2 = $salesmen->firstWhere('id', $salesman2->id);

    expect($s1['name'])->toBe('SHANA')
        ->and($s1['allocated_stock'])->toBe(20)
        ->and($s1['salesman_remaining'])->toBe(15)
        ->and($s1['dispatched_stock'])->toBe(7)
        ->and($s2['name'])->toBe('RAHUL')
        ->and($s2['allocated_stock'])->toBe(10)
        ->and($s2['salesman_remaining'])->toBe(10)
        ->and($s2['dispatched_stock'])->toBe(0);

    // Verify Salesman Remaining breakdown:
    expect($result['salesman_remaining']['total'])->toBe(25);
    $remainingSalesmen = collect($result['salesman_remaining']['salesmen']);
    expect($remainingSalesmen)->toHaveCount(2)
        ->and($remainingSalesmen->firstWhere('id', $salesman1->id)['quantity'])->toBe(15)
        ->and($remainingSalesmen->firstWhere('id', $salesman2->id)['quantity'])->toBe(10);

    // Verify Allocated breakdown:
    expect($result['allocated']['total'])->toBe(30);
    $allocatedSalesmen = collect($result['allocated']['salesmen']);
    expect($allocatedSalesmen)->toHaveCount(2)
        ->and($allocatedSalesmen->firstWhere('id', $salesman1->id)['quantity'])->toBe(20)
        ->and($allocatedSalesmen->firstWhere('id', $salesman2->id)['quantity'])->toBe(10);

    // Verify Dispatched breakdown:
    expect($result['dispatched']['total'])->toBe(7);
    $dispatchedSalesmen = collect($result['dispatched']['salesmen']);
    expect($dispatchedSalesmen)->toHaveCount(1)
        ->and($dispatchedSalesmen->firstWhere('id', $salesman1->id)['quantity'])->toBe(7);

    // Verify breakdown wrapper:
    expect($result['breakdown']['salesman_remaining'])->toHaveCount(2)
        ->and($result['breakdown']['allocated'])->toHaveCount(2)
        ->and($result['breakdown']['dispatched'])->toHaveCount(1);

    // Test URL variation 2: /api/branch-stock-detail/{branch}/catalogs/{catalog}
    $this->actingAs($director, 'api')
        ->getJson("/api/branch-stock-detail/{$branch->id}/catalogs/{$catalog->id}")
        ->assertSuccessful()
        ->assertJsonPath('result.catalog.id', $catalog->id);

    // Test URL variation 3: /api/branch-stock-detail/{branch}/catalog?catalog_id={catalog}
    $this->actingAs($director, 'api')
        ->getJson("/api/branch-stock-detail/{$branch->id}/catalog?catalog_id={$catalog->id}")
        ->assertSuccessful()
        ->assertJsonPath('result.catalog.id', $catalog->id);

    // Test URL variation 4: /api/branch-stock-detail/{branch}/category/{catalog}
    $this->actingAs($director, 'api')
        ->getJson("/api/branch-stock-detail/{$branch->id}/category/{$catalog->id}")
        ->assertSuccessful()
        ->assertJsonPath('result.catalog.id', $catalog->id);

    // Test URL variation 5: /api/branch-stock-detail/{branch}/view-all?catalog_id={catalog}
    $this->actingAs($director, 'api')
        ->getJson("/api/branch-stock-detail/{$branch->id}/view-all?catalog_id={$catalog->id}")
        ->assertSuccessful()
        ->assertJsonPath('result.catalog.id', $catalog->id)
        ->assertJsonPath('result.salesman_remaining.total', 25);

    // Test filtering by type query parameter: ?type=salesman_remaining
    $this->actingAs($director, 'api')
        ->getJson("/api/branch-stock-detail/{$branch->id}/catalog/{$catalog->id}?type=salesman_remaining")
        ->assertSuccessful()
        ->assertJsonPath('result.type', 'salesman_remaining')
        ->assertJsonCount(2, 'result.data');
});

test('branch stock salesman customer list retains opening stock and does not reduce on return or damage', function () {
    RolesBootstrap::ensureSeeded();

    $branch = Branch::factory()->create([
        'is_active' => true,
    ]);

    $directorUser = User::factory()->director()->create([
        'is_active' => true,
        'branch_id' => $branch->id,
    ]);
    $directorUser->branches()->sync([$branch->id]);

    $salesmanUser = User::factory()->create([
        'is_active' => true,
        'country_id' => $branch->country_id,
        'branch_id' => $branch->id,
    ]);
    $salesmanUser->branches()->sync([$branch->id]);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'branch_id' => $branch->id,
        'is_active' => true,
    ]);

    $catalog = Catalog::factory()->create();

    // Customer A has ONLY Opening Stock = 10, then returns 2 and damages 1
    $customerA = Customer::factory()->create([
        'salesman_id' => $salesman->id,
        'branch_id' => $branch->id,
        'name' => 'Shop A',
        'shop_name' => 'Shop A',
        'code' => 'CUST-A',
    ]);
    OpeningStock::query()->create([
        'code' => 'OS-CUST-A',
        'catalog_id' => $catalog->id,
        'customer_id' => $customerA->id,
        'quantity' => 10,
        'added_by' => $salesmanUser->id,
        'added_at' => now()->subDays(3),
    ]);
    CustomerCatalogReturn::query()->create([
        'code' => 'RET-CUST-A',
        'customer_id' => $customerA->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'quantity' => 2,
        'returned_at' => now()->subDays(2),
        'created_by' => $salesmanUser->id,
    ]);
    CustomerCatalogDamage::query()->create([
        'code' => 'DMG-CUST-A',
        'customer_id' => $customerA->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'type' => 'damage',
        'quantity' => 1,
        'status' => 'handed_over',
        'reported_at' => now()->subDay(),
        'created_by' => $salesmanUser->id,
    ]);

    // Customer B has ONLY Opening Stock = 5, but returns all 5 -> current stock 0 (should not appear in list)
    $customerB = Customer::factory()->create([
        'salesman_id' => $salesman->id,
        'branch_id' => $branch->id,
        'name' => 'Shop B',
        'shop_name' => 'Shop B',
        'code' => 'CUST-B',
    ]);
    OpeningStock::query()->create([
        'code' => 'OS-CUST-B',
        'catalog_id' => $catalog->id,
        'customer_id' => $customerB->id,
        'quantity' => 5,
        'added_by' => $salesmanUser->id,
        'added_at' => now()->subDays(3),
    ]);
    CustomerCatalogReturn::query()->create([
        'code' => 'RET-CUST-B',
        'customer_id' => $customerB->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'quantity' => 5,
        'returned_at' => now()->subDay(),
        'created_by' => $salesmanUser->id,
    ]);

    // Customer C has BOTH Opening Stock = 10 AND Dispatched = 5
    // Returns 2 from opening stock, 1 from dispatched stock
    $batch = CatalogBatch::factory()->create([
        'branch_id' => $branch->id,
        'catalog_id' => $catalog->id,
        'available_stock' => 50,
        'allocated_stock' => 20,
    ]);
    $allocation = CatalogAllocation::query()->create([
        'code' => 'ALLOC-TEST-C',
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
        'quantity' => 20,
        'returned_quantity' => 0,
        'consumed_quantity' => 5,
        'damaged_quantity' => 0,
        'status' => 'active',
        'allocated_by' => $salesmanUser->id,
        'allocated_at' => now(),
    ]);
    $customerC = Customer::factory()->create([
        'salesman_id' => $salesman->id,
        'branch_id' => $branch->id,
        'name' => 'Shop C',
        'shop_name' => 'Shop C',
        'code' => 'CUST-C',
    ]);
    OpeningStock::query()->create([
        'code' => 'OS-CUST-C',
        'catalog_id' => $catalog->id,
        'customer_id' => $customerC->id,
        'quantity' => 10,
        'added_by' => $salesmanUser->id,
        'added_at' => now()->subDays(3),
    ]);
    CatalogDispatch::factory()->create([
        'salesman_id' => $salesman->id,
        'customer_id' => $customerC->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'catalog_allocation_id' => $allocation->id,
        'quantity' => 5,
        'dispatched_at' => now()->subDays(2),
    ]);
    // Opening return: 2 (no allocation id or opening_return)
    CustomerCatalogReturn::query()->create([
        'code' => 'RET-CUST-C-OPEN',
        'customer_id' => $customerC->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'quantity' => 2,
        'returned_at' => now()->subDays(1),
        'created_by' => $salesmanUser->id,
    ]);
    // Dispatch return: 1 (linked to allocation)
    CustomerCatalogReturn::query()->create([
        'code' => 'RET-CUST-C-DISP',
        'customer_id' => $customerC->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'catalog_allocation_id' => $allocation->id,
        'quantity' => 1,
        'returned_at' => now()->subDays(1),
        'created_by' => $salesmanUser->id,
    ]);

    $response = $this->actingAs($directorUser, 'api')
        ->getJson("/api/branch-stock-detail/{$branch->id}/catalog/{$catalog->id}/salesman/{$salesman->id}/customers")
        ->assertSuccessful()
        ->assertJsonPath('status', true)
        ->assertJsonPath('result.total_customers', 2)
        ->assertJsonPath('result.total_customer_stock', 19);

    $customerAItem = collect($response->json('result.customers'))->firstWhere('customer_id', $customerA->id);
    expect($customerAItem['customer_id'])->toBe($customerA->id)
        ->and($customerAItem['dispatched_quantity'])->toBe(0)
        ->and($customerAItem['opening_stock'])->toBe(10) // opening stock not reduced by return or damage
        ->and($customerAItem['opening_stock_remaining'])->toBe(7) // 10 - 2 return - 1 damage = 7
        ->and($customerAItem['initial_opening_stock'])->toBe(10)
        ->and($customerAItem['returned_quantity'])->toBe(2)
        ->and($customerAItem['damaged_quantity'])->toBe(1)
        ->and($customerAItem['current_stock'])->toBe(7);

    $customerCItem = collect($response->json('result.customers'))->firstWhere('customer_id', $customerC->id);
    expect($customerCItem['customer_id'])->toBe($customerC->id)
        ->and($customerCItem['dispatched_quantity'])->toBe(5) // gross dispatched = 5
        ->and($customerCItem['opening_stock'])->toBe(10) // opening stock not reduced by return or damage
        ->and($customerCItem['opening_stock_remaining'])->toBe(8) // 10 - 2 opening return = 8
        ->and($customerCItem['returned_quantity'])->toBe(3)
        ->and($customerCItem['current_stock'])->toBe(12);
});

test('branch stock catalog detail deducts returns and damages from salesman allocated stock', function () {
    RolesBootstrap::ensureSeeded();

    $branch = Branch::factory()->create([
        'is_active' => true,
    ]);

    $directorUser = User::factory()->director()->create([
        'is_active' => true,
        'branch_id' => $branch->id,
    ]);
    $directorUser->branches()->sync([$branch->id]);

    $salesmanUser = User::factory()->create([
        'is_active' => true,
        'country_id' => $branch->country_id,
        'branch_id' => $branch->id,
    ]);
    $salesmanUser->branches()->sync([$branch->id]);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'branch_id' => $branch->id,
        'is_active' => true,
    ]);

    $catalog = Catalog::factory()->create();
    $batch = CatalogBatch::factory()->create([
        'branch_id' => $branch->id,
        'catalog_id' => $catalog->id,
        'available_stock' => 100,
        'allocated_stock' => 40,
    ]);

    // Allocation of 40, returned 1, damaged 2 => net active allocated 37
    CatalogAllocation::query()->create([
        'code' => 'ALLOC-NET-37',
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
        'quantity' => 40,
        'consumed_quantity' => 0,
        'returned_quantity' => 1,
        'damaged_quantity' => 2,
        'status' => 'active',
        'allocated_by' => $directorUser->id,
        'allocated_at' => now(),
    ]);

    $response = $this->actingAs($directorUser, 'api')
        ->getJson("/api/branch-stock-detail/{$branch->id}/catalog/{$catalog->id}")
        ->assertSuccessful()
        ->assertJsonPath('status', true);

    $result = $response->json('result');

    // Total allocated in catalog summary and allocated.total
    expect($result['catalog']['allocated_stock'])->toBe(37)
        ->and($result['allocated']['total'])->toBe(37);

    // Salesman breakdown in salesmen list and allocated breakdown
    $salesmanRow = collect($result['salesmen'])->firstWhere('id', $salesman->id);
    expect($salesmanRow['allocated'])->toBe(37)
        ->and($salesmanRow['allocated_stock'])->toBe(37);

    $allocatedSalesmanRow = collect($result['allocated']['salesmen'])->firstWhere('id', $salesman->id);
    expect($allocatedSalesmanRow['quantity'])->toBe(37)
        ->and($allocatedSalesmanRow['allocated'])->toBe(37);
});
