<?php

use App\Models\Branch;
use App\Models\Catalog;
use App\Models\CatalogAllocation;
use App\Models\CatalogBatch;
use App\Models\CatalogCategory;
use App\Models\CatalogDispatch;
use App\Models\Customer;
use App\Models\CustomerCatalogDamage;
use App\Models\CustomerCatalogReturn;
use App\Models\CustomerGroup;
use App\Models\OpeningStock;
use App\Models\Salesman;
use App\Models\SalesmanCatalogReturn;
use App\Models\User;
use App\Models\Visit;
use App\Services\CatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected from the catalog show page', function () {
    $catalog = Catalog::factory()->create();

    $this->get(route('catalogs.show', $catalog))
        ->assertRedirect(route('login'));
});

test('authenticated users can view the catalog detail page with stock metrics', function () {
    $user = User::factory()->superAdmin()->create([
        'is_active' => true,
    ]);

    $category = CatalogCategory::factory()->create(['name' => 'Premium Glass']);
    $branch = Branch::factory()->create(['name' => 'Dubai Central']);

    $catalog = Catalog::factory()->create([
        'catalog_category_id' => $category->id,
        'name' => 'Luxury Brochure 2026',
        'code' => 'CAT-SHOW-01',
        'description' => 'Flagship product catalog for UAE market.',
        'version' => '2.1',
        'status' => 'active',
    ]);

    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'batch_number' => 'BATCH-SHOW-01',
        'available_stock' => 100,
        'allocated_stock' => 40,
        'distribution_date' => now()->subDays(3),
    ]);

    $salesmanUser = User::factory()->create([
        'name' => 'Omar Al Farsi',
        'is_active' => true,
    ]);

    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'employee_code' => 'EMP-CAT-01',
        'branch_id' => $branch->id,
        'is_active' => true,
        'hire_date' => now()->subYear(),
    ]);

    CatalogAllocation::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
        'quantity' => 40,
        'consumed_quantity' => 15,
        'returned_quantity' => 5,
        'status' => 'active',
        'allocated_by' => $user->id,
    ]);

    $customer = Customer::factory()->create([
        'customer_group_id' => CustomerGroup::factory(),
        'salesman_id' => $salesman->id,
        'branch_id' => $branch->id,
    ]);

    $visit = Visit::factory()->create([
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
    ]);

    $dispatch = CatalogDispatch::factory()->create([
        'visit_id' => $visit->id,
        'customer_id' => $customer->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
        'quantity' => 15,
    ]);

    $this->actingAs($user)
        ->get(route('catalogs.show', $catalog))
        ->assertSuccessful()
        ->assertSee('catalog-show-app', false)
        ->assertSee('Luxury Brochure 2026', false)
        ->assertSee('CAT-SHOW-01', false)
        ->assertSee('Premium Glass', false)
        ->assertSee('Flagship product catalog for UAE market.', false)
        ->assertSee('Stock allocation pipeline', false)
        ->assertSee('Salesman stock holdings', false)
        ->assertSee('Unallocated by batch', false)
        ->assertSee('Catalog allocations', false)
        ->assertSee('Omar Al Farsi', false)
        ->assertSee('EMP-CAT-01', false)
        ->assertSee('BATCH-SHOW-01', false)
        ->assertSee('Dubai Central', false)
        ->assertSee('Remaining = allocated', false)
        ->assertSee('data-salesmen', false)
        ->assertSee('data-batches', false)
        ->assertSee('data-allocations', false)
        ->assertSee('Dispatch History', false)
        ->assertSee(route('catalogs.index'), false)
        ->assertDontSee('<?php', false);

    expect(app(CatalogService::class)->detail($catalog)['dispatchHistory'][0]['dispatched_at_iso'])
        ->toBe($dispatch->fresh()->dispatched_at->toJSON());
});

test('catalog detail aggregates unallocated batch stock and remaining salesman stock', function () {
    $user = User::factory()->superAdmin()->create([
        'is_active' => true,
    ]);

    $branch = Branch::factory()->create();
    $catalog = Catalog::factory()->create([
        'name' => 'Stock Math Catalog',
        'code' => 'CAT-MATH-01',
    ]);

    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'available_stock' => 200,
        'allocated_stock' => 70,
    ]);

    $firstUser = User::factory()->create(['name' => 'First Holder', 'is_active' => true]);
    $secondUser = User::factory()->create(['name' => 'Second Holder', 'is_active' => true]);

    $first = Salesman::factory()->create([
        'user_id' => $firstUser->id,
        'branch_id' => $branch->id,
        'hire_date' => now()->subMonths(8),
        'is_active' => true,
    ]);

    $second = Salesman::factory()->create([
        'user_id' => $secondUser->id,
        'branch_id' => $branch->id,
        'hire_date' => now()->subMonths(4),
        'is_active' => true,
    ]);

    CatalogAllocation::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $first->id,
        'quantity' => 50,
        'consumed_quantity' => 20,
        'returned_quantity' => 0,
        'allocated_by' => $user->id,
    ]);

    CatalogAllocation::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $second->id,
        'quantity' => 20,
        'consumed_quantity' => 20,
        'returned_quantity' => 0,
        'allocated_by' => $user->id,
    ]);

    $this->actingAs($user);

    $detail = app(CatalogService::class)->detail($catalog);

    // Unallocated warehouse stock: 200 - 70 = 130
    expect($detail['stats']['total_stock'])->toBe(200)
        ->and($detail['stats']['allocated'])->toBe(70)
        ->and($detail['stats']['unallocated'])->toBe(130)
        // Salesman remaining total: 30 + 0 = 30
        ->and($detail['stats']['salesmen_remaining_total'])->toBe(30)
        ->and($detail['stats']['salesmen_count'])->toBe(2)
        ->and($detail['stats']['salesmen_with_remaining'])->toBe(1);

    $byName = collect($detail['salesmen'])->keyBy('name');

    expect($byName['First Holder']['remaining'])->toBe(30)
        ->and($byName['First Holder']['allocated'])->toBe(50)
        ->and($byName['First Holder']['consumed'])->toBe(20)
        ->and($byName['Second Holder']['remaining'])->toBe(0)
        ->and($byName['Second Holder']['allocated'])->toBe(20);

    expect($detail['batches'][0]['unallocated'])->toBe(130)
        ->and($detail['batches'][0]['available_stock'])->toBe(200)
        ->and($detail['batches'][0]['allocated_stock'])->toBe(70);

    expect($detail['allocations'])->toHaveCount(2)
        ->and($detail['stats']['allocations_count'])->toBe(2)
        ->and($detail['stats']['allocations_quantity_total'])->toBe(70);

    $allocationBySalesman = collect($detail['allocations'])->keyBy('salesman');

    expect($allocationBySalesman['First Holder']['quantity'])->toBe(50)
        ->and($allocationBySalesman['First Holder']['remaining'])->toBe(30)
        ->and($allocationBySalesman['First Holder']['consumed_quantity'])->toBe(20)
        ->and($allocationBySalesman['Second Holder']['quantity'])->toBe(20)
        ->and($allocationBySalesman['Second Holder']['remaining'])->toBe(0);

    $this->get(route('catalogs.show', $catalog))
        ->assertSuccessful()
        ->assertSee('First Holder', false)
        ->assertSee('Second Holder', false)
        ->assertSee('Catalog allocations', false)
        ->assertSee('130', false);
});

test('catalog customer summary includes opening stock with dispatch quantity', function () {
    $user = User::factory()->superAdmin()->create(['is_active' => true]);
    $branch = Branch::factory()->create();
    $catalog = Catalog::factory()->create();
    $customer = Customer::factory()->create([
        'branch_id' => $branch->id,
        'customer_group_id' => CustomerGroup::factory(),
    ]);

    OpeningStock::query()->create([
        'code' => 'OS-TEST-01',
        'catalog_id' => $catalog->id,
        'customer_id' => $customer->id,
        'quantity' => 5,
        'added_by' => $user->id,
        'added_at' => now(),
    ]);

    $visit = Visit::factory()->create(['customer_id' => $customer->id]);
    CatalogDispatch::factory()->create([
        'visit_id' => $visit->id,
        'customer_id' => $customer->id,
        'catalog_id' => $catalog->id,
        'quantity' => 5,
    ]);

    CustomerCatalogReturn::query()->create([
        'code' => 'CRET-OPENING-01',
        'customer_id' => $customer->id,
        'salesman_id' => Salesman::factory()->create()->id,
        'catalog_id' => $catalog->id,
        'quantity' => 6,
        'returned_at' => now(),
    ]);

    $detail = app(CatalogService::class)->detail($catalog);
    $summary = collect($detail['customerCatalogSummary'])->firstWhere('customer_id', $customer->id);

    expect($summary['dispatch_quantity'])->toBe(10)
        ->and($summary['opening_stock_quantity'])->toBe(5)
        ->and($summary['count'])->toBe(4);
});

test('catalog show page displays damage and return metrics in stat cards', function () {
    $user = User::factory()->superAdmin()->create(['is_active' => true]);
    $branch = Branch::factory()->create();
    $catalog = Catalog::factory()->create(['code' => 'CAT-TEST-RET-DMG']);

    $salesman = Salesman::factory()->create(['branch_id' => $branch->id]);
    $customer = Customer::factory()->create(['branch_id' => $branch->id, 'customer_group_id' => CustomerGroup::factory()]);

    CustomerCatalogReturn::query()->create([
        'code' => 'CRET-00001',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'quantity' => 7,
        'returned_at' => now(),
    ]);

    SalesmanCatalogReturn::query()->create([
        'code' => 'SRET-00001',
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'quantity' => 3,
        'returned_at' => now(),
    ]);

    CustomerCatalogDamage::query()->create([
        'code' => 'CDMG-00001',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'type' => 'damaged',
        'quantity' => 4,
        'status' => 'reported',
        'reported_at' => now(),
    ]);

    CustomerCatalogDamage::query()->create([
        'code' => 'CDMG-00002',
        'customer_id' => null,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'type' => 'lost',
        'quantity' => 2,
        'status' => 'reported',
        'reported_at' => now(),
    ]);

    $detail = app(CatalogService::class)->detail($catalog);

    expect($detail['stats']['returned'])->toBe(10)
        ->and($detail['stats']['customer_returned'])->toBe(7)
        ->and($detail['stats']['salesman_returned'])->toBe(3)
        ->and($detail['stats']['damaged'])->toBe(6)
        ->and($detail['stats']['damaged_only'])->toBe(4)
        ->and($detail['stats']['lost_only'])->toBe(2);

    $this->actingAs($user)
        ->get(route('catalogs.show', $catalog))
        ->assertSuccessful()
        ->assertSee('Returned', false)
        ->assertSee('Damage / Loss', false)
        ->assertSee('10', false)
        ->assertSee('6', false)
        ->assertSee('Damage, Loss & Return History', false)
        ->assertSee('CRET-00001', false)
        ->assertSee('SRET-00001', false)
        ->assertSee('CDMG-00001', false)
        ->assertSee('CDMG-00002', false)
        ->assertSee('Customer Return', false)
        ->assertSee('Godown Return', false)
        ->assertSee('Damaged', false)
        ->assertSee('Lost', false)
        ->assertSee(route('report-customer-catalog-returns'), false)
        ->assertSee(route('report-customer-catalog-damage'), false);
});

test('catalog show page renders customer catalog summary with search and pagination data', function () {
    $user = User::factory()->superAdmin()->create(['is_active' => true]);
    $branch = Branch::factory()->create();
    $catalog = Catalog::factory()->create(['code' => 'CAT-TEST-SUMMARY']);

    $salesman = Salesman::factory()->create(['branch_id' => $branch->id]);

    for ($i = 1; $i <= 7; $i++) {
        $customer = Customer::factory()->create([
            'branch_id' => $branch->id,
            'shop_name' => "Shop Alpha {$i}",
            'code' => "CUST-{$i}",
            'customer_group_id' => CustomerGroup::factory(),
        ]);

        OpeningStock::query()->create([
            'code' => "OS-TEST-{$i}",
            'catalog_id' => $catalog->id,
            'customer_id' => $customer->id,
            'quantity' => $i * 2,
            'added_by' => $user->id,
            'added_at' => now(),
        ]);
    }

    $response = $this->actingAs($user)
        ->get(route('catalogs.show', $catalog))
        ->assertSuccessful()
        ->assertSee('Customer Catalog Summary', false)
        ->assertSee('data-customer-catalog-summary', false)
        ->assertSee('Search customer by shop name, code or salesman…', false)
        ->assertSee('Shop Alpha 1', false)
        ->assertSee('Shop Alpha 7', false);

    $detail = app(CatalogService::class)->detail($catalog);
    expect($detail['customerCatalogSummary'])->toHaveCount(7)
        ->and($detail['customerCatalogSummary'][0]['customer_code'])->not->toBeNull()
        ->and(array_key_exists('salesman_name', $detail['customerCatalogSummary'][0]))->toBeTrue();
});

test('catalog show page renders customers without this catalog list correctly', function () {
    $user = User::factory()->superAdmin()->create(['is_active' => true]);
    $branch = Branch::factory()->create();
    $catalog = Catalog::factory()->create(['code' => 'CAT-NO-HOLD-TEST']);

    $salesmanUser = User::factory()->create(['name' => 'John Representative']);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'branch_id' => $branch->id,
    ]);

    // Customer 1: Has catalog opening stock
    $customerWithCatalog = Customer::factory()->create([
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'shop_name' => 'Has Catalog Shop',
        'code' => 'CUST-HOLD-1',
        'status' => 'active',
        'customer_group_id' => CustomerGroup::factory(),
    ]);

    OpeningStock::query()->create([
        'code' => 'OS-HOLD-1',
        'catalog_id' => $catalog->id,
        'customer_id' => $customerWithCatalog->id,
        'quantity' => 5,
        'added_by' => $user->id,
        'added_at' => now(),
    ]);

    // Customer 2: Does not have catalog
    $customerWithoutCatalog = Customer::factory()->create([
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'shop_name' => 'No Catalog Shop',
        'code' => 'CUST-NOHOLD-2',
        'status' => 'active',
        'customer_group_id' => CustomerGroup::factory(),
    ]);

    // Customer 3: Inactive customer (should NOT be in list)
    Customer::factory()->create([
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'shop_name' => 'Inactive Shop',
        'code' => 'CUST-INACTIVE-3',
        'status' => 'inactive',
        'customer_group_id' => CustomerGroup::factory(),
    ]);

    $detail = app(CatalogService::class)->detail($catalog);
    expect(collect($detail['customersWithoutCatalog'])->pluck('customer_id')->all())
        ->toContain($customerWithoutCatalog->id)
        ->not->toContain($customerWithCatalog->id);

    $this->actingAs($user)
        ->get(route('catalogs.show', $catalog))
        ->assertSuccessful()
        ->assertSee('Customers Without This Catalog', false)
        ->assertSee('data-customers-without-catalog', false)
        ->assertSee('Search customer by shop name, code or salesman…', false)
        ->assertSee('No Catalog Shop', false)
        ->assertSee('John Representative', false)
        ->assertDontSee('Inactive Shop', false);
});

test('catalog show page renders dispatch and damage return history with user timezone', function () {
    $branch = Branch::factory()->create();
    $branch->country()->update(['settings' => ['timezone' => 'Asia/Dubai']]);

    $user = User::factory()->superAdmin()->create([
        'branch_id' => $branch->id,
        'country_id' => $branch->country_id,
        'is_active' => true,
    ]);

    $catalog = Catalog::factory()->create();
    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
    ]);
    $salesman = Salesman::factory()->create(['branch_id' => $branch->id]);
    $customer = Customer::factory()->create([
        'branch_id' => $branch->id,
        'customer_group_id' => CustomerGroup::factory(),
    ]);

    $dispatchedAtUtc = now()->setTimezone('UTC')->startOfHour();
    CatalogDispatch::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'quantity' => 2,
        'dispatched_at' => $dispatchedAtUtc,
    ]);

    $returnedAtUtc = now()->setTimezone('UTC')->startOfHour();
    CustomerCatalogReturn::query()->create([
        'code' => 'CRET-TZ-01',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'quantity' => 1,
        'returned_at' => $returnedAtUtc,
    ]);

    $expectedDispatchTime = $dispatchedAtUtc->copy()->timezone('Asia/Dubai')->format('d M Y, h:i A');
    $expectedReturnTime = $returnedAtUtc->copy()->timezone('Asia/Dubai')->format('d M Y, h:i A');

    $this->actingAs($user)
        ->get(route('catalogs.show', $catalog))
        ->assertSuccessful()
        ->assertSee('data-dispatch-history', false)
        ->assertSee('data-damage-return-history', false)
        ->assertSee($expectedDispatchTime, false)
        ->assertSee($expectedReturnTime, false);

    $detail = app(CatalogService::class)->detail($catalog);
    expect($detail['dispatchHistory'][0]['dispatched_at'])->toBe($expectedDispatchTime)
        ->and($detail['damageReturnHistory'][0]['date'])->toBe($expectedReturnTime);
});

test('catalog detail page can be filtered by branch', function () {
    $user = User::factory()->superAdmin()->create(['is_active' => true]);
    $branchA = Branch::factory()->create(['name' => 'Branch Alpha', 'is_active' => true]);
    $branchB = Branch::factory()->create(['name' => 'Branch Beta', 'is_active' => true]);

    $catalog = Catalog::factory()->create(['name' => 'Multi Branch Catalog']);

    // Batch in Branch A with 100 stock
    CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branchA->id,
        'available_stock' => 100,
        'allocated_stock' => 20,
    ]);

    // Batch in Branch B with 50 stock
    CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branchB->id,
        'available_stock' => 50,
        'allocated_stock' => 10,
    ]);

    // Check show page without filter has both branches
    $this->actingAs($user)
        ->get(route('catalogs.show', $catalog))
        ->assertSuccessful()
        ->assertSee('id="catalogBranchFilter"', false)
        ->assertSee('Branch Alpha')
        ->assertSee('Branch Beta')
        ->assertViewHas('stats', fn ($stats) => $stats['total_stock'] === 150);

    // Filter by Branch A
    $this->actingAs($user)
        ->get(route('catalogs.show', ['catalog' => $catalog, 'branch_id' => $branchA->id]))
        ->assertSuccessful()
        ->assertViewHas('stats', fn ($stats) => $stats['total_stock'] === 100)
        ->assertViewHas('batches', fn ($batches) => count($batches) === 1 && $batches[0]['branch'] === 'Branch Alpha');

    // Filter by Branch B
    $this->actingAs($user)
        ->get(route('catalogs.show', ['catalog' => $catalog, 'branch_id' => $branchB->id]))
        ->assertSuccessful()
        ->assertViewHas('stats', fn ($stats) => $stats['total_stock'] === 50)
        ->assertViewHas('batches', fn ($batches) => count($batches) === 1 && $batches[0]['branch'] === 'Branch Beta');
});

test('catalog show page allows exporting customer catalog summary and customers without catalog to excel', function () {
    $user = User::factory()->superAdmin()->create(['is_active' => true]);
    $branch = Branch::factory()->create();
    $catalog = Catalog::factory()->create(['code' => 'CAT-EXP-TEST', 'name' => 'Export Catalog']);

    $salesmanUser = User::factory()->create(['name' => 'Tariq Salesman']);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'branch_id' => $branch->id,
    ]);

    $customerWith = Customer::factory()->create([
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'shop_name' => 'Tariq Holding Shop',
        'code' => 'CUST-EXP-HOLD',
        'status' => 'active',
        'customer_group_id' => CustomerGroup::factory(),
    ]);

    OpeningStock::query()->create([
        'code' => 'OS-EXP-1',
        'catalog_id' => $catalog->id,
        'customer_id' => $customerWith->id,
        'quantity' => 10,
        'added_by' => $user->id,
        'added_at' => now(),
    ]);

    $customerWithout = Customer::factory()->create([
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'shop_name' => 'Tariq Empty Shop',
        'code' => 'CUST-EXP-EMPTY',
        'phone' => '9876543210',
        'status' => 'active',
        'customer_group_id' => CustomerGroup::factory(),
    ]);

    // Test Customer Catalog Summary Excel export
    $summaryResponse = $this->actingAs($user)
        ->get(route('catalogs.export-customer-summary', $catalog));

    $summaryResponse->assertSuccessful()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

    $summaryCsv = $summaryResponse->streamedContent();
    expect($summaryCsv)->toContain('Customer Code')
        ->and($summaryCsv)->toContain('Shop Name')
        ->and($summaryCsv)->toContain('Salesman')
        ->and($summaryCsv)->toContain('Dispatched Quantity')
        ->and($summaryCsv)->toContain('CUST-EXP-HOLD')
        ->and($summaryCsv)->toContain('Tariq Holding Shop')
        ->and($summaryCsv)->toContain('Tariq Salesman');

    // Test Customers Without Catalog Excel export
    $withoutResponse = $this->actingAs($user)
        ->get(route('catalogs.export-customers-without-catalog', $catalog));

    $withoutResponse->assertSuccessful()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

    $withoutCsv = $withoutResponse->streamedContent();
    expect($withoutCsv)->toContain('Customer Code')
        ->and($withoutCsv)->toContain('Shop Name')
        ->and($withoutCsv)->toContain('Assigned Salesman')
        ->and($withoutCsv)->toContain('CUST-EXP-EMPTY')
        ->and($withoutCsv)->toContain('Tariq Empty Shop')
        ->and($withoutCsv)->toContain('9876543210')
        ->and($withoutCsv)->toContain('Tariq Salesman');
});
