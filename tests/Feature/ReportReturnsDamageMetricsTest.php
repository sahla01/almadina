<?php

use App\Models\Branch;
use App\Models\Catalog;
use App\Models\CatalogBatch;
use App\Models\Customer;
use App\Models\CustomerCatalogDamage;
use App\Models\CustomerCatalogReturn;
use App\Models\CustomerGroup;
use App\Models\Salesman;
use App\Models\SalesmanCatalogReturn;
use App\Models\User;
use App\Repositories\CatalogPerformanceReportRepository;
use App\Repositories\CustomerPerformanceReportRepository;
use App\Repositories\SalesmanPerformanceReportRepository;
use App\Repositories\VisitDispatchReportRepository;
use App\Support\RolesBootstrap;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('all performance reports include date and filter scoped return and damage quantities', function () {
    $branch = Branch::factory()->create(['is_active' => true]);
    $otherBranch = Branch::factory()->create(['is_active' => true]);
    $salesman = Salesman::factory()->create(['branch_id' => $branch->id]);
    $otherSalesman = Salesman::factory()->create(['branch_id' => $otherBranch->id]);
    $customer = Customer::factory()->create([
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'last_entry_salesman_id' => $salesman->id,
        'customer_group_id' => CustomerGroup::factory(),
    ]);
    $otherCustomer = Customer::factory()->create([
        'branch_id' => $otherBranch->id,
        'salesman_id' => $otherSalesman->id,
        'customer_group_id' => CustomerGroup::factory(),
    ]);
    $catalog = Catalog::factory()->create();
    $branchBatch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'distribution_date' => now()->subDays(10)->toDateString(),
    ]);
    $otherBranchBatch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $otherBranch->id,
        'distribution_date' => now()->subDays(10)->toDateString(),
    ]);
    $inRange = now()->subDay();

    CustomerCatalogReturn::query()->create([
        'code' => 'REPORT-RETURN-CUSTOMER',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $branchBatch->id,
        'quantity' => 7,
        'returned_at' => $inRange,
    ]);
    SalesmanCatalogReturn::query()->create([
        'code' => 'REPORT-RETURN-GODOWN',
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $branchBatch->id,
        'quantity' => 5,
        'returned_at' => $inRange,
    ]);
    CustomerCatalogDamage::query()->create([
        'code' => 'REPORT-DAMAGE',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'type' => 'damaged',
        'quantity' => 3,
        'reported_at' => $inRange,
    ]);
    CustomerCatalogDamage::query()->create([
        'code' => 'REPORT-LOSS',
        'customer_id' => $customer->id,
        'salesman_id' => null,
        'catalog_id' => $catalog->id,
        'type' => 'lost',
        'quantity' => 2,
        'reported_at' => $inRange,
    ]);

    CustomerCatalogReturn::query()->create([
        'code' => 'REPORT-RETURN-OUTSIDE-DATE',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $branchBatch->id,
        'quantity' => 100,
        'returned_at' => now()->subDays(30),
    ]);
    SalesmanCatalogReturn::query()->create([
        'code' => 'REPORT-GODOWN-RETURN-OUTSIDE-DATE',
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $branchBatch->id,
        'quantity' => 100,
        'returned_at' => now()->subDays(30),
    ]);
    CustomerCatalogDamage::query()->create([
        'code' => 'REPORT-DAMAGE-OUTSIDE-DATE',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'type' => 'lost',
        'quantity' => 100,
        'reported_at' => now()->subDays(30),
    ]);
    CustomerCatalogReturn::query()->create([
        'code' => 'REPORT-RETURN-OTHER-BRANCH',
        'customer_id' => $otherCustomer->id,
        'salesman_id' => $otherSalesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $otherBranchBatch->id,
        'quantity' => 100,
        'returned_at' => $inRange,
    ]);
    SalesmanCatalogReturn::query()->create([
        'code' => 'REPORT-GODOWN-RETURN-OTHER-BRANCH',
        'salesman_id' => $otherSalesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $otherBranchBatch->id,
        'quantity' => 100,
        'returned_at' => $inRange,
    ]);
    CustomerCatalogDamage::query()->create([
        'code' => 'REPORT-DAMAGE-OTHER-BRANCH',
        'customer_id' => $otherCustomer->id,
        'salesman_id' => $otherSalesman->id,
        'catalog_id' => $catalog->id,
        'type' => 'damaged',
        'quantity' => 100,
        'reported_at' => $inRange,
    ]);

    $filters = [
        'date_from' => now()->subDays(7)->toDateString(),
        'date_to' => now()->toDateString(),
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'customer_id' => $customer->id,
        'catalog_id' => $catalog->id,
    ];

    $visitDispatchKpis = app(VisitDispatchReportRepository::class)->summary($filters)['kpis'];
    expect($visitDispatchKpis['customer_returned_quantity']['value'])->toBe(7.0)
        ->and($visitDispatchKpis['godown_returned_quantity']['value'])->toBe(5.0)
        ->and($visitDispatchKpis['damaged_quantity']['value'])->toBe(3.0)
        ->and($visitDispatchKpis['lost_quantity']['value'])->toBe(2.0);

    $customerRepository = app(CustomerPerformanceReportRepository::class);
    $customerKpis = $customerRepository->summary($filters)['kpis'];
    $customerRows = collect($customerRepository->details($filters)->items());
    $customerRow = $customerRows->firstWhere('id', $customer->id);
    expect($customerKpis['customer_returned_quantity']['value'])->toBe(7.0)
        ->and($customerKpis['damaged_quantity']['value'])->toBe(3.0)
        ->and($customerKpis['lost_quantity']['value'])->toBe(2.0)
        ->and($customerRow['customer_returned_quantity'])->toBe(7)
        ->and($customerRow['damaged_quantity'])->toBe(3)
        ->and($customerRow['lost_quantity'])->toBe(2);

    $salesmanRepository = app(SalesmanPerformanceReportRepository::class);
    $salesmanKpis = $salesmanRepository->summary($filters)['kpis'];
    $salesmanRows = collect($salesmanRepository->details($filters)->items());
    $salesmanRow = $salesmanRows->firstWhere('id', $salesman->id);
    expect($salesmanKpis['customer_returned_quantity']['value'])->toBe(7.0)
        ->and($salesmanKpis['godown_returned_quantity']['value'])->toBe(5.0)
        ->and($salesmanKpis['damaged_quantity']['value'])->toBe(3.0)
        ->and($salesmanKpis['lost_quantity']['value'])->toBe(2.0)
        ->and($salesmanRow['customer_returned_quantity'])->toBe(7)
        ->and($salesmanRow['godown_returned_quantity'])->toBe(5)
        ->and($salesmanRow['damaged_quantity'])->toBe(3)
        ->and($salesmanRow['lost_quantity'])->toBe(2);

    $catalogRepository = app(CatalogPerformanceReportRepository::class);
    $catalogKpis = $catalogRepository->summary($filters)['kpis'];
    $catalogRows = collect($catalogRepository->details($filters)->items());
    $catalogRow = $catalogRows->firstWhere('id', $catalog->id);
    expect($catalogKpis['customer_returned_quantity']['value'])->toBe(7.0)
        ->and($catalogKpis['godown_returned_quantity']['value'])->toBe(5.0)
        ->and($catalogKpis['damaged_quantity']['value'])->toBe(3.0)
        ->and($catalogKpis['lost_quantity']['value'])->toBe(2.0)
        ->and($catalogRow['customer_returned_quantity'])->toBe(7)
        ->and($catalogRow['godown_returned_quantity'])->toBe(5)
        ->and($catalogRow['damaged_quantity'])->toBe(3)
        ->and($catalogRow['lost_quantity'])->toBe(2);
});

test('all four report screens display the return and damage metric cards', function () {
    RolesBootstrap::ensureSeeded();
    $user = User::factory()->superAdmin()->create(['is_active' => true]);
    $this->actingAs($user);

    $this->get(route('report-visit-dispatch'))
        ->assertSuccessful()
        ->assertSee('Customer Returns')
        ->assertSee('Godown Returns')
        ->assertSee('Damaged')
        ->assertSee('Lost');

    $this->get(route('report-customer-performance'))
        ->assertSuccessful()
        ->assertSee('Customer Returns')
        ->assertSee('Damaged')
        ->assertSee('Lost');

    $this->get(route('report-salesman-performance'))
        ->assertSuccessful()
        ->assertSee('Customer Returns')
        ->assertSee('Godown Returns')
        ->assertSee('Damaged')
        ->assertSee('Lost');

    $this->get(route('report-catalog-performance'))
        ->assertSuccessful()
        ->assertSee('Customer Returns')
        ->assertSee('Godown Returns')
        ->assertSee('Damaged')
        ->assertSee('Lost');
});
