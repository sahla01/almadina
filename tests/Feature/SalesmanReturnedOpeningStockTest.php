<?php

use App\Models\Branch;
use App\Models\Catalog;
use App\Models\CatalogAllocation;
use App\Models\Customer;
use App\Models\CustomerCatalogReturn;
use App\Models\CustomerGroup;
use App\Models\OpeningStock;
use App\Models\Salesman;
use App\Models\User;
use App\Repositories\CatalogPerformanceReportRepository;
use App\Repositories\CatalogRepository;
use App\Repositories\CatalogStockReportRepository;
use App\Services\BranchService;
use App\Support\RolesBootstrap;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    RolesBootstrap::ensureSeeded();
});

test('customer returned opening stock is allocated to the salesman and reduces customer dispatch stock', function () {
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
    ]);

    $customerGroup = CustomerGroup::factory()->create();
    $customer = Customer::factory()->create([
        'salesman_id' => $salesman->id,
        'branch_id' => $branch->id,
        'customer_group_id' => $customerGroup->id,
    ]);

    $catalog = Catalog::factory()->create();

    // 1. Customer has opening stock of 10
    OpeningStock::query()->create([
        'code' => 'OS-TEST-01',
        'catalog_id' => $catalog->id,
        'customer_id' => $customer->id,
        'quantity' => 10,
        'added_by' => $admin->id,
        'added_at' => now(),
    ]);

    // 2. Customer returns 6 units to salesman
    $this->actingAs($salesmanUser, 'api')
        ->postJson('/api/return-damage-store', [
            'source' => 'customer',
            'customer_id' => $customer->id,
            'return' => [[
                'catalog_id' => $catalog->id,
                'quantity' => 6,
            ]],
        ])
        ->assertCreated();

    $customerReturn = CustomerCatalogReturn::query()
        ->where('catalog_id', $catalog->id)
        ->firstOrFail();
    $allocation = CatalogAllocation::query()
        ->whereKey($customerReturn->catalog_allocation_id)
        ->firstOrFail();

    expect($allocation->source_type)->toBe('opening_return')
        ->and($allocation->quantity)->toBe(6)
        ->and($customerReturn->catalog_allocation_id)->toBe($allocation->id);

    $this->actingAs($salesmanUser, 'api')
        ->postJson('/api/return-damage-store', [
            'source' => 'customer',
            'customer_id' => $customer->id,
            'return' => [[
                'catalog_id' => $catalog->id,
                'quantity' => 5,
            ]],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('return.0.quantity');

    // Returned opening stock belongs to the salesman, not the godown.
    $catalogRepo = app(CatalogRepository::class);
    $detailBefore = $catalogRepo->detail($catalog);
    expect($detailBefore['stats']['godown_stock'])->toBe(0)
        ->and($detailBefore['stats']['current_stock'])->toBe(6)
        ->and($detailBefore['stats']['salesmen_remaining_total'])->toBe(6)
        ->and($detailBefore['stats']['dispatched'])->toBe(4)
        ->and($detailBefore['customerCatalogSummary'][0]['count'])->toBe(4);

    // Verify Catalog Stock Report KPIs.
    $reportRepo = app(CatalogStockReportRepository::class);
    $reportKpis = $reportRepo->summary([
        'date_from' => now()->subDay()->toDateString(),
        'date_to' => now()->addDay()->toDateString(),
    ])['kpis'];

    expect($reportKpis['godown_stock']['value'])->toBe(0)
        ->and($reportKpis['available_stock']['value'])->toBe(6)
        ->and($reportKpis['salesman_remaining']['value'])->toBe(6);

    // Catalog performance must not add the returned opening stock a second time.
    $performanceFilters = [
        'date_from' => now()->subDay()->toDateString(),
        'date_to' => now()->addDay()->toDateString(),
        'branch_id' => $branch->id,
        'page' => 1,
        'per_page' => 10,
    ];
    $performanceReport = app(CatalogPerformanceReportRepository::class);
    $performanceSummary = $performanceReport->summary($performanceFilters);
    $performanceDetails = $performanceReport->details($performanceFilters);

    $performanceKpis = $performanceSummary['kpis'];
    expect($performanceKpis['current_stock']['value'])->toBe(6.0);
    expect($performanceSummary['branches'][0]['available_stock'])->toBe(6)
        ->and($performanceDetails->items()[0]['available_stock'])->toBe(6);

    // Verify Catalog Allocations page data.
    $allocResponse = $this->actingAs($admin)
        ->getJson(route('catalog-allocations.data'))
        ->assertSuccessful()
        ->assertJsonPath('data.0.available_stock', 6)
        ->assertJsonPath('data.0.allocated_stock', 6)
        ->assertJsonPath('data.0.remaining_stock', 0);

    // Verify Branch stock detail.
    $branchService = app(BranchService::class);
    $branchStock = $branchService->branchStockDetail($branch->id)['result']['branch'];
    expect($branchStock['godown_stock'])->toBe(0)
        ->and($branchStock['current_stock'])->toBe(6)
        ->and($branchStock['salesman_remaining'])->toBe(6);

    // Godown stock changes only after the salesman returns the allocation.
    $this->actingAs($salesmanUser, 'api')
        ->postJson('/api/return-damage-store', [
            'source' => 'my_stock',
            'return' => [[
                'catalog_id' => $catalog->id,
                'catalog_allocation_id' => $allocation->id,
                'quantity' => 2,
            ]],
        ])
        ->assertCreated();

    $afterSalesmanReturn = $catalogRepo->detail($catalog);
    expect($afterSalesmanReturn['stats']['godown_stock'])->toBe(2)
        ->and($afterSalesmanReturn['stats']['current_stock'])->toBe(6)
        ->and($afterSalesmanReturn['stats']['unallocated'])->toBe(2)
        ->and($afterSalesmanReturn['stats']['salesmen_remaining_total'])->toBe(4);
});
