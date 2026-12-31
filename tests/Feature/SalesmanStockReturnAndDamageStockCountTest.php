<?php

use App\Models\Branch;
use App\Models\Catalog;
use App\Models\CatalogAllocation;
use App\Models\CatalogBatch;
use App\Models\CatalogDispatch;
use App\Models\CatalogStock;
use App\Models\Customer;
use App\Models\CustomerCatalogDamage;
use App\Models\CustomerGroup;
use App\Models\Salesman;
use App\Models\SalesmanCatalogReturn;
use App\Models\StockMovement;
use App\Models\User;
use App\Repositories\CatalogAllocationRepository;
use App\Repositories\CatalogPerformanceReportRepository;
use App\Repositories\CatalogRepository;
use App\Repositories\CatalogStockReportRepository;
use App\Services\BranchService;
use App\Services\DirectorStockService;
use App\Support\RolesBootstrap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;

uses(RefreshDatabase::class);

beforeEach(function () {
    RolesBootstrap::ensureSeeded();
});

test('when salesman reports damage or loss, current stock decreases, godown stock remains unchanged, and batch totals decrease while remaining stock remains unchanged', function () {
    $branch = Branch::factory()->create(['is_active' => true]);
    $admin = User::factory()->create(['is_active' => true, 'branch_id' => $branch->id]);
    $admin->branches()->sync([$branch->id]);

    $salesmanUser = User::factory()->create(['is_active' => true, 'branch_id' => $branch->id]);
    $salesmanUser->branches()->sync([$branch->id]);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'branch_id' => $branch->id,
        'is_active' => true,
    ]);

    $catalog = Catalog::factory()->create();
    $catalogStock = CatalogStock::factory()->create([
        'branch_id' => $branch->id,
        'created_by' => $admin->id,
    ]);

    // 1. Create a batch with available_stock = 100, allocated_stock = 50
    $batch = CatalogBatch::factory()->create([
        'catalog_stock_id' => $catalogStock->id,
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'distribution_date' => now()->toDateString(),
        'available_stock' => 100,
        'allocated_stock' => 50,
    ]);
    StockMovement::query()->create([
        'catalog_batch_id' => $batch->id,
        'catalog_id' => $catalog->id,
        'movement_type' => 'incoming',
        'quantity' => 100,
        'reference_type' => CatalogStock::class,
        'reference_id' => $catalogStock->id,
        'performed_by' => $admin->id,
    ]);

    // Create allocation for salesman of 50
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

    $catalogRepo = app(CatalogRepository::class);
    $allocRepo = app(CatalogAllocationRepository::class);

    // Initial check:
    // Godown Stock = 100 - 50 = 50
    // Current Stock = 100
    // Salesman Stock = 50
    $initialDetail = $catalogRepo->detail($catalog);
    expect($initialDetail['stats']['godown_stock'])->toBe(50)
        ->and($initialDetail['stats']['current_stock'])->toBe(100)
        ->and($initialDetail['stats']['salesmen_remaining_total'])->toBe(50);

    $initialBatch = $allocRepo->findBatch($batch);
    expect($initialBatch['available_stock'])->toBe(100)
        ->and($initialBatch['allocated_stock'])->toBe(50)
        ->and($initialBatch['remaining_stock'])->toBe(50);

    // 2. Salesman reports one item damaged and one lost from allocated stock.
    $this->actingAs($salesmanUser, 'api')
        ->postJson('/api/return-damage-store', [
            'source' => 'my_stock',
            'damage' => [[
                'catalog_id' => $catalog->id,
                'quantity' => 1,
                'type' => 'damaged',
            ]],
        ])
        ->assertCreated();

    $this->actingAs($salesmanUser, 'api')
        ->postJson('/api/return-damage-store', [
            'source' => 'my_stock',
            'loss' => [[
                'catalog_id' => $catalog->id,
                'quantity' => 1,
            ]],
        ])
        ->assertCreated();

    expect(CustomerCatalogDamage::query()->where('catalog_id', $catalog->id)->where('type', 'damaged')->sum('quantity'))->toBe(1)
        ->and(CustomerCatalogDamage::query()->where('catalog_id', $catalog->id)->where('type', 'lost')->sum('quantity'))->toBe(1)
        ->and(StockMovement::query()->where('catalog_batch_id', $batch->id)->where('movement_type', 'damage')->sum('quantity'))->toBe(2);

    // Verification 1 & 2:
    // Two damaged/lost items reduce usable stock to 98, with Godown Stock unchanged.
    $afterDamageDetail = $catalogRepo->detail($catalog);
    expect($afterDamageDetail['stats']['godown_stock'])->toBe(50)
        ->and($afterDamageDetail['stats']['current_stock'])->toBe(98)
        ->and($afterDamageDetail['stats']['salesmen_remaining_total'])->toBe(48)
        ->and($afterDamageDetail['salesmen'][0]['damaged'])->toBe(2);

    // Total Stock and Allocated Stock decrease by 2, Remaining Stock remains unchanged (50).
    $afterDamageBatch = $allocRepo->findBatch($batch->fresh());
    expect($afterDamageBatch['available_stock'])->toBe(98)
        ->and($afterDamageBatch['allocated_stock'])->toBe(48)
        ->and($afterDamageBatch['remaining_stock'])->toBe(50);

    $allocationPageBatch = $allocRepo->paginateBatches([
        'catalog_id' => $catalog->id,
    ])->items()[0];
    expect($allocationPageBatch['available_stock'])->toBe(98)
        ->and($allocationPageBatch['allocated_stock'])->toBe(48)
        ->and($allocationPageBatch['remaining_stock'])->toBe(50);

    expect($allocRepo->stats())
        ->toMatchArray([
            'total_available' => 98,
            'total_allocated' => 48,
            'total_remaining' => 50,
        ]);
});

test('when salesman returns catalogs to godown, godown stock and current stock increment, and salesman stock decrements', function () {
    $branch = Branch::factory()->create(['is_active' => true]);
    $admin = User::factory()->create(['is_active' => true, 'branch_id' => $branch->id]);
    $admin->branches()->sync([$branch->id]);

    $salesmanUser = User::factory()->create(['is_active' => true, 'branch_id' => $branch->id]);
    $salesmanUser->branches()->sync([$branch->id]);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'branch_id' => $branch->id,
        'is_active' => true,
    ]);

    $catalog = Catalog::factory()->create();

    // Create a batch with available_stock = 100, allocated_stock = 50
    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'distribution_date' => now()->toDateString(),
        'available_stock' => 100,
        'allocated_stock' => 50,
    ]);

    // Create allocation for salesman of 50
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

    $catalogRepo = app(CatalogRepository::class);
    $beforeReturn = $catalogRepo->detail($catalog);
    expect($beforeReturn['stats']['godown_stock'])->toBe(50)
        ->and($beforeReturn['stats']['current_stock'])->toBe(100)
        ->and($beforeReturn['stats']['salesmen_remaining_total'])->toBe(50);

    // Salesman returns 10 units to Godown
    $this->actingAs($salesmanUser, 'api')
        ->postJson('/api/return-damage-store', [
            'source' => 'my_stock',
            'return' => [[
                'catalog_id' => $catalog->id,
                'quantity' => 10,
            ]],
        ])
        ->assertCreated();

    // Verify SalesmanCatalogReturn created
    expect(SalesmanCatalogReturn::query()->where('catalog_id', $catalog->id)->sum('quantity'))->toBe(10);

    // Point 3 Verification:
    // Godown Stock should increase by returned quantity (50 -> 60).
    // Current Stock remains constant because the return only moves stock from
    // the salesman allocation back to the godown.
    // Salesman Stock should decrease by returned quantity (50 -> 40).
    $afterReturn = $catalogRepo->detail($catalog);
    expect($afterReturn['stats']['godown_stock'])->toBe(60)
        ->and($afterReturn['stats']['current_stock'])->toBe(100)
        ->and($afterReturn['stats']['unallocated'])->toBe(60)
        ->and($afterReturn['stats']['salesmen_remaining_total'])->toBe(40);

    $performanceFilters = [
        'branch_id' => $branch->id,
        'date_from' => now()->subDay()->toDateString(),
        'date_to' => now()->addDay()->toDateString(),
        'page' => 1,
        'per_page' => 10,
    ];
    $performanceReport = app(CatalogPerformanceReportRepository::class);
    $performanceSummary = $performanceReport->summary($performanceFilters);
    $performanceDetails = $performanceReport->details($performanceFilters);

    expect($performanceSummary['kpis']['current_stock']['value'])->toBe(110.0)
        ->and($performanceSummary['branches'][0]['available_stock'])->toBe(110)
        ->and($performanceDetails->items()[0]['available_stock'])->toBe(110);

    // Verify across BranchService
    $branchService = app(BranchService::class);
    $branchStock = $branchService->branchStockDetail($branch->id)['result']['branch'];
    expect($branchStock['godown_stock'])->toBe(60)
        ->and($branchStock['current_stock'])->toBe($afterReturn['stats']['current_stock'])
        ->and($branchStock['salesman_remaining'])->toBe(40);

    // Verify DirectorStockService
    $directorService = app(DirectorStockService::class);
    $request = Request::create('/api/director/current-stock', 'GET', ['branch_id' => $branch->id]);
    $directorStock = $directorService->currentStock($request);
    expect($directorStock['result']['items'][0]['current_stock'])->toBe($afterReturn['stats']['current_stock']);
});

test('customer return does not increase returned qty in stock allocation or catalog stock report, while salesman return to godown increases it without double counting', function () {
    $branch = Branch::factory()->create(['is_active' => true]);
    $salesmanUser = User::factory()->create(['is_active' => true, 'branch_id' => $branch->id]);
    $salesmanUser->branches()->sync([$branch->id]);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'branch_id' => $branch->id,
        'is_active' => true,
    ]);

    $group = CustomerGroup::factory()->create();
    $customer = Customer::factory()->create(['branch_id' => $branch->id, 'salesman_id' => $salesman->id, 'customer_group_id' => $group->id]);

    $catalog = Catalog::factory()->create();

    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'distribution_date' => now()->toDateString(),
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

    $allocRepo = app(CatalogAllocationRepository::class);
    $stockReportRepo = app(CatalogStockReportRepository::class);

    // Initial state:
    // Batch in Stock Allocation:
    $batchData = $allocRepo->findBatch($batch->fresh());
    expect($batchData['allocated_stock'])->toBe(50)
        ->and($batchData['available_stock'])->toBe(100)
        ->and($batchData['remaining_stock'])->toBe(50);

    $batchAllocations = $allocRepo->allocationsForBatch($batch);
    expect($batchAllocations[0]['returned_quantity'])->toBe(0);

    $filters = [
        'branch_id' => $branch->id,
        'catalog_id' => $catalog->id,
        'date_from' => now()->subDays(7)->toDateString(),
        'date_to' => now()->toDateString(),
    ];
    $reportData = $stockReportRepo->summary($filters);
    expect($reportData['kpis']['returned']['value'])->toBe(0);

    // Two salesman-held catalogs are damaged before the customer return.
    $this->actingAs($salesmanUser, 'api')
        ->postJson('/api/return-damage-store', [
            'source' => 'my_stock',
            'damage' => [[
                'catalog_id' => $catalog->id,
                'quantity' => 2,
                'type' => 'damaged',
            ]],
        ])
        ->assertCreated();

    $afterDamageBatch = $allocRepo->findBatch($batch->fresh());
    expect($afterDamageBatch['available_stock'])->toBe(98)
        ->and($afterDamageBatch['allocated_stock'])->toBe(48)
        ->and($afterDamageBatch['remaining_stock'])->toBe(50);

    CatalogDispatch::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'catalog_allocation_id' => $allocation->id,
        'salesman_id' => $salesman->id,
        'customer_id' => $customer->id,
        'quantity' => 5,
    ]);
    $allocation->update(['consumed_quantity' => 5]);

    $catalogRepo = app(CatalogRepository::class);
    expect($catalogRepo->detail($catalog)['stats']['current_stock'])->toBe(93);

    // 1. Customer returns 1 catalog to the salesman.
    $this->actingAs($salesmanUser, 'api')
        ->postJson('/api/return-damage-store', [
            'source' => 'customer',
            'customer_id' => $customer->id,
            'return' => [[
                'catalog_id' => $catalog->id,
                'quantity' => 1,
            ]],
        ])
        ->assertCreated();

    // Verify:
    // Allocation consumed_quantity decreased from 5 to 4.
    $allocation->refresh();
    expect($allocation->consumed_quantity)->toBe(4);

    // Salesman holdings has the returned units, less damaged stock:
    // 50 - 4 - 2 = 44 remaining with salesman.
    $detail = $catalogRepo->detail($catalog);
    expect($detail['salesmen'][0]['remaining'])->toBe(44);

    // The customer return lowers the displayed dispatched count, and
    // increases current stock (returned back to salesman stock).
    expect($detail['stats']['current_stock'])->toBe(94)
        ->and($detail['stats']['dispatched'])->toBe(4);

    $performanceFilters = [
        'branch_id' => $branch->id,
        'catalog_id' => $catalog->id,
        'date_from' => now()->subDay()->toDateString(),
        'date_to' => now()->addDay()->toDateString(),
        'page' => 1,
        'per_page' => 10,
    ];
    $performanceReport = app(CatalogPerformanceReportRepository::class);
    $performanceSummary = $performanceReport->summary($performanceFilters);
    $performanceDetails = $performanceReport->details($performanceFilters);

    expect($performanceSummary['kpis']['current_stock']['value'])->toBe(93.0)
        ->and($performanceSummary['kpis']['dispatched_quantity']['value'])->toBe(4.0)
        ->and($performanceSummary['branches'][0]['available_stock'])->toBe(93)
        ->and($performanceDetails->items()[0]['available_stock'])->toBe(93)
        ->and($performanceDetails->items()[0]['dispatched_quantity'])->toBe(4);

    // The Returned Qty in Stock Allocation should remain UNCHANGED (0)
    $afterCustomerReturnBatch = $allocRepo->findBatch($batch->fresh());
    expect($afterCustomerReturnBatch['allocated_stock'])->toBe(48)
        ->and($afterCustomerReturnBatch['remaining_stock'])->toBe(50);

    $batchAllocations = $allocRepo->allocationsForBatch($batch);
    expect($batchAllocations[0]['returned_quantity'])->toBe(0);

    // In Catalog Stock Report, Returned KPI remains 0 (customer return is recorded in customer_returned)
    $reportAfterCustomerReturn = $stockReportRepo->summary($filters);
    expect($reportAfterCustomerReturn['kpis']['returned']['value'])->toBe(0)
        ->and($reportAfterCustomerReturn['kpis']['customer_returned']['value'])->toBe(1);

    // 2. Salesman now returns 2 catalogs to the godown
    $this->actingAs($salesmanUser, 'api')
        ->postJson('/api/return-damage-store', [
            'source' => 'my_stock',
            'return' => [[
                'catalog_id' => $catalog->id,
                'quantity' => 2,
            ]],
        ])
        ->assertCreated();

    // Verify:
    // In Stock Allocation:
    // Returned Qty increases to 2
    // Allocated Qty decreases from 48 to 46
    // Remaining Qty increases from 50 to 52
    $afterSalesmanReturnBatch = $allocRepo->findBatch($batch->fresh());
    expect($afterSalesmanReturnBatch['allocated_stock'])->toBe(46)
        ->and($afterSalesmanReturnBatch['remaining_stock'])->toBe(52);

    $batchAllocations = $allocRepo->allocationsForBatch($batch);
    expect($batchAllocations[0]['returned_quantity'])->toBe(2);

    // In Catalog Stock Report:
    // Returned KPI is 2 (salesman returned to godown), NOT 4 (no double counting)
    $reportAfterSalesmanReturn = $stockReportRepo->summary($filters);
    expect($reportAfterSalesmanReturn['kpis']['returned']['value'])->toBe(2)
        ->and($reportAfterSalesmanReturn['kpis']['salesman_returned']['value'])->toBe(2)
        ->and($reportAfterSalesmanReturn['kpis']['customer_returned']['value'])->toBe(1);

    $detailAfterSalesmanReturn = app(CatalogRepository::class)->detail($catalog);
    expect($detailAfterSalesmanReturn['stats']['current_stock'])->toBe(94)
        ->and($detailAfterSalesmanReturn['stats']['unallocated'])->toBe(52);
});

test('cancelling or deallocating reduces allocated stock and increases remaining stock in stock allocation', function () {
    $branch = Branch::factory()->create(['is_active' => true]);
    $salesmanUser = User::factory()->create(['is_active' => true, 'branch_id' => $branch->id]);
    $salesmanUser->branches()->sync([$branch->id]);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'branch_id' => $branch->id,
        'is_active' => true,
    ]);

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

    $allocRepo = app(CatalogAllocationRepository::class);
    $batchBefore = $allocRepo->findBatch($batch->fresh());
    expect($batchBefore['allocated_stock'])->toBe(40)
        ->and($batchBefore['remaining_stock'])->toBe(60);

    // Cancel allocation
    $allocRepo->cancel($allocation);

    $batchAfter = $allocRepo->findBatch($batch->fresh());
    expect($batchAfter['allocated_stock'])->toBe(0)
        ->and($batchAfter['remaining_stock'])->toBe(100);
});
