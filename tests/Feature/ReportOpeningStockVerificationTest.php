<?php

use App\Models\Branch;
use App\Models\Catalog;
use App\Models\CatalogBatch;
use App\Models\CatalogCategory;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\OpeningStock;
use App\Models\Salesman;
use App\Models\User;
use App\Repositories\CatalogPerformanceReportRepository;
use App\Repositories\CustomerPerformanceReportRepository;
use App\Support\RolesBootstrap;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('verify opening stock effects in customer and catalog performance reports', function () {
    RolesBootstrap::ensureSeeded();

    $category = CatalogCategory::factory()->create(['name' => 'Fabrics']);
    $branch = Branch::factory()->create(['is_active' => true]);
    $admin = User::factory()->superAdmin()->create(['is_active' => true]);
    $salesmanUser = User::factory()->create(['name' => 'John Salesman']);
    $salesman = Salesman::factory()->create(['user_id' => $salesmanUser->id, 'branch_id' => $branch->id]);
    $group = CustomerGroup::factory()->create(['name' => 'Retail']);
    $customer = Customer::factory()->create([
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'customer_group_id' => $group->id,
        'status' => 'active',
    ]);
    $catalog = Catalog::factory()->create([
        'catalog_category_id' => $category->id,
        'name' => 'Test Catalog',
    ]);
    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'available_stock' => 100,
        'allocated_stock' => 50,
    ]);

    // Create Opening Stock
    OpeningStock::create([
        'code' => 'OS-TEST-1',
        'catalog_id' => $catalog->id,
        'customer_id' => $customer->id,
        'quantity' => 10,
        'added_by' => $salesmanUser->id,
        'added_at' => now(),
    ]);

    $filters = [
        'date_from' => now()->startOfMonth()->toDateString(),
        'date_to' => now()->endOfMonth()->toDateString(),
        'branch_id' => null,
        'salesman_id' => null,
        'customer_id' => null,
        'customer_group_id' => null,
        'catalog_id' => null,
        'catalog_category_id' => null,
        'status' => 'all',
    ];

    $custRepo = app(CustomerPerformanceReportRepository::class);
    $custSummary = $custRepo->summary($filters);

    $catRepo = app(CatalogPerformanceReportRepository::class);
    $catSummary = $catRepo->summary($filters);

    // Customer Performance Report: opening stock must be reflected in Trend and Group breakdown (pie chart)
    expect(array_sum($custSummary['trend']['visits']))->toBe(1)
        ->and(array_sum($custSummary['trend']['customers']))->toBe(1)
        ->and($custSummary['groups'][0]['visits'])->toBe(1)
        ->and($custSummary['groups'][0]['active_customers'])->toBe(1)
        ->and($custSummary['groups'][0]['dispatched_quantity'])->toBe(10);

    // Catalog Performance Report: opening stock must be reflected in Trend and Category breakdown (pie chart)
    expect(array_sum($catSummary['trend']['dispatched_quantity']))->toBe(10)
        ->and($catSummary['categories'][0]['dispatched_quantity'])->toBe(10);

    $branchFilters = [
        'date_from' => now()->startOfMonth()->toDateString(),
        'date_to' => now()->endOfMonth()->toDateString(),
        'branch_id' => $branch->id,
        'catalog_id' => $catalog->id,
        'catalog_category_id' => null,
        'status' => 'all',
    ];

    $catSummaryBranch = $catRepo->summary($branchFilters);
    expect(array_sum($catSummaryBranch['trend']['dispatched_quantity']))->toBe(10)
        ->and($catSummaryBranch['categories'][0]['dispatched_quantity'])->toBe(10);
});
