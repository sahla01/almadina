<?php

use App\Models\Branch;
use App\Models\Catalog;
use App\Models\CatalogBatch;
use App\Models\CatalogDispatch;
use App\Models\Customer;
use App\Models\CustomerCatalogDamage;
use App\Models\CustomerGroup;
use App\Models\Salesman;
use App\Models\User;
use App\Repositories\CatalogPerformanceReportRepository;
use App\Support\RolesBootstrap;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('catalog directory in catalog performance report uses batch allocated stock matching branch summary', function () {
    RolesBootstrap::ensureSeeded();

    $customerGroup = CustomerGroup::factory()->create();
    $branch = Branch::factory()->create(['is_active' => true]);
    $admin = User::factory()->create(['is_active' => true, 'branch_id' => $branch->id]);
    $admin->branches()->sync([$branch->id]);

    $catalog = Catalog::factory()->create();

    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'distribution_date' => now()->subDays(5)->toDateString(),
        'available_stock' => 50,
        'allocated_stock' => 20,
    ]);

    $salesman = Salesman::factory()->create(['branch_id' => $branch->id]);
    $customer = Customer::factory()->create([
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'customer_group_id' => $customerGroup->id,
    ]);

    CatalogDispatch::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
        'customer_id' => $customer->id,
        'quantity' => 5,
        'dispatched_at' => now()->subDays(2),
    ]);

    $repo = app(CatalogPerformanceReportRepository::class);
    $filters = [
        'date_from' => now()->subDays(10)->toDateString(),
        'date_to' => now()->toDateString(),
        'branch_id' => $branch->id,
    ];

    $summary = $repo->summary($filters);
    $details = $repo->details($filters);

    expect($summary['kpis']['allocated_quantity']['value'])->toBe(20.0);

    $branchSummary = collect($summary['branches'])->firstWhere('branch_id', $branch->id);
    expect($branchSummary)->not->toBeNull()
        ->and($branchSummary['allocated_stock'])->toBe(20);

    $catalogRow = collect($details->items())->firstWhere('id', $catalog->id);
    expect($catalogRow)->not->toBeNull()
        ->and($catalogRow['allocated_stock'])->toBe(20)
        ->and($catalogRow['allocated_quantity'])->toBe(20)
        ->and($catalogRow['dispatched_quantity'])->toBe(5)
        ->and($catalogRow['consumption_pct'])->toBe(25.0);
});

test('opening stock damage is included in branch-filtered catalog performance reports', function () {
    RolesBootstrap::ensureSeeded();

    $customerGroup = CustomerGroup::factory()->create();
    $branch = Branch::factory()->create(['is_active' => true]);
    $admin = User::factory()->create(['is_active' => true, 'branch_id' => $branch->id]);
    $admin->branches()->sync([$branch->id]);
    $salesman = Salesman::factory()->create(['branch_id' => $branch->id]);
    $customer = Customer::factory()->create([
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'customer_group_id' => $customerGroup->id,
    ]);
    $catalog = Catalog::factory()->create();
    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'distribution_date' => now()->subDays(5)->toDateString(),
        'available_stock' => 10,
        'allocated_stock' => 0,
    ]);

    CatalogDispatch::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
        'customer_id' => $customer->id,
        'quantity' => 5,
        'dispatched_at' => now()->subDays(2),
    ]);

    CustomerCatalogDamage::query()->create([
        'code' => 'OPENING-DAMAGE-001',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => null,
        'catalog_allocation_id' => null,
        'type' => 'lost',
        'quantity' => 2,
        'status' => 'reported',
        'reported_at' => now()->subDay(),
    ]);

    $filters = [
        'date_from' => now()->subDays(10)->toDateString(),
        'date_to' => now()->toDateString(),
        'branch_id' => $branch->id,
    ];
    $repo = app(CatalogPerformanceReportRepository::class);
    $summary = $repo->summary($filters);
    $details = $repo->details($filters);

    expect($summary['kpis']['dispatched_quantity']['value'])->toBe(5.0);

    $branchSummary = collect($summary['branches'])->firstWhere('branch_id', $branch->id);
    expect($branchSummary)->not->toBeNull()
        ->and($branchSummary['dispatched_quantity'])->toBe(5);

    $catalogRow = collect($details->items())->firstWhere('id', $catalog->id);
    expect($catalogRow)->not->toBeNull()
        ->and($catalogRow['dispatched_quantity'])->toBe(5);
});
