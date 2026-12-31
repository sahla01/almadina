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
use App\Models\Salesman;
use App\Models\User;
use App\Repositories\CatalogPerformanceReportRepository;
use App\Repositories\CatalogRepository;
use App\Repositories\CustomerPerformanceReportRepository;
use App\Repositories\SalesmanPerformanceReportRepository;
use App\Services\BranchService;
use App\Services\DirectorService;
use App\Services\DirectorStockService;
use App\Support\RolesBootstrap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;

uses(RefreshDatabase::class);

beforeEach(function () {
    RolesBootstrap::ensureSeeded();
});

test('dispatched catalog count is reduced when catalogs are returned or marked as damaged or lost', function () {
    $branch = Branch::factory()->create(['is_active' => true]);
    $admin = User::factory()->create([
        'is_active' => true,
        'branch_id' => $branch->id,
    ]);
    $admin->branches()->sync([$branch->id]);

    $salesmanUser = User::factory()->create([
        'is_active' => true,
        'branch_id' => $branch->id,
    ]);
    $salesmanUser->branches()->sync([$branch->id]);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'branch_id' => $branch->id,
        'is_active' => true,
        'target_catalogs' => 20,
    ]);

    $customerGroup = CustomerGroup::factory()->create();
    $customer = Customer::factory()->create([
        'salesman_id' => $salesman->id,
        'branch_id' => $branch->id,
        'customer_group_id' => $customerGroup->id,
    ]);

    $catalog = Catalog::factory()->create();
    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'available_stock' => 50,
        'allocated_stock' => 20,
    ]);

    $allocation = CatalogAllocation::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
        'quantity' => 20,
        'consumed_quantity' => 10,
        'status' => 'active',
    ]);

    // Dispatch 10 catalogs to customer
    $dispatch = CatalogDispatch::query()->create([
        'code' => 'DSP-TEST-01',
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'catalog_allocation_id' => $allocation->id,
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'quantity' => 10,
        'dispatched_at' => now(),
    ]);

    $catalogRepo = app(CatalogRepository::class);
    $branchService = app(BranchService::class);
    $customerReportRepo = app(CustomerPerformanceReportRepository::class);
    $catalogReportRepo = app(CatalogPerformanceReportRepository::class);
    $salesmanReportRepo = app(SalesmanPerformanceReportRepository::class);
    $directorStockService = app(DirectorStockService::class);

    // Initial check: dispatched = 10
    $catalogDetail = $catalogRepo->detail($catalog);
    expect($catalogDetail['stats']['dispatched'])->toBe(10);

    // Customer returns 3 catalogs
    CustomerCatalogReturn::query()->create([
        'code' => 'RET-TEST-01',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'catalog_allocation_id' => $allocation->id,
        'quantity' => 3,
        'returned_at' => now(),
    ]);

    // Customer reports 2 catalogs damaged/lost
    CustomerCatalogDamage::query()->create([
        'code' => 'DMG-TEST-01',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'catalog_allocation_id' => $allocation->id,
        'type' => 'damaged',
        'quantity' => 2,
        'status' => 'approved',
        'reported_at' => now(),
    ]);

    // Dispatched should now be 10 - 3 - 2 = 5

    // 1. Catalog detail page stats (Dispatched quantity remains total dispatched and is not reduced by return/damage)
    $updatedDetail = $catalogRepo->detail($catalog);
    expect($updatedDetail['stats']['dispatched'])->toBe(10)
        ->and($updatedDetail['stats']['current_stock'])->toBe(40);

    // 2. Branch stock detail (gross dispatched = 10)
    $branchDetail = $branchService->branchStockDetail($branch->id);
    expect($branchDetail['result']['branch']['dispatched_stock'])->toBe(10)
        ->and($branchDetail['result']['branch']['current_stock'])->toBe($updatedDetail['stats']['current_stock']);

    // 3. Customer performance report (reports dispatched quantity as total gross dispatches)
    $filters = [
        'date_from' => now()->startOfMonth()->toDateString(),
        'date_to' => now()->endOfMonth()->toDateString(),
        'page' => 1,
        'per_page' => 10,
    ];
    $customerReport = $customerReportRepo->details($filters);
    $customerRow = collect($customerReport->items())->firstWhere('id', $customer->id);
    expect($customerRow)->not->toBeNull();
    expect($customerRow['dispatched_quantity'])->toBe(10);

    // 4. Catalog performance report (reports dispatched quantity as total gross dispatches)
    $catalogReport = $catalogReportRepo->details($filters);
    $catalogRow = collect($catalogReport->items())->firstWhere('id', $catalog->id);
    expect($catalogRow)->not->toBeNull();
    expect($catalogRow['dispatched_quantity'])->toBe(10);

    // 5. Salesman performance report (reports dispatched quantity as total gross dispatches)
    $salesmanReport = $salesmanReportRepo->details($filters);
    $salesmanRow = collect($salesmanReport->items())->firstWhere('id', $salesman->id);
    expect($salesmanRow)->not->toBeNull();
    expect($salesmanRow['dispatched_quantity'])->toBe(10);

    // 6. Director stock service
    $request = new Request(['branch_id' => $branch->id]);
    $request->setUserResolver(fn () => $admin);
    $directorStock = $directorStockService->currentStock($request);
    $directorCatalogItem = collect($directorStock['result']['items'])->firstWhere('catalog_id', $catalog->id);
    expect($directorCatalogItem)->not->toBeNull();
    expect($directorCatalogItem['dispatched_stock'])->toBe(5)
        ->and($directorCatalogItem['current_stock'])->toBe($updatedDetail['stats']['current_stock']);

    // 7. Salesman show page stat card
    $salesmanShowResponse = test()->actingAs($admin)->get(route('salesmen.show', $salesman));
    $salesmanShowResponse->assertOk();
    $stats = $salesmanShowResponse->viewData('stats');
    expect($stats['catalogs_dispatched'])->toBe(5);

    // 8. Director service dashboard
    $directorService = app(DirectorService::class);
    $dashboardData = $directorService->dashboard();
    expect($dashboardData['result']['business_snapshot']['distributed'])->toBe(5);
});
