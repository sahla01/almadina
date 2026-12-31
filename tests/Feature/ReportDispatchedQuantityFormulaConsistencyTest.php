<?php

use App\Models\Branch;
use App\Models\Catalog;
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

test('dispatched quantity matches the customer performance report formula across all four reports', function () {
    RolesBootstrap::ensureSeeded();

    $branch = Branch::factory()->create(['is_active' => true]);
    $admin = User::factory()->superAdmin()->create([
        'is_active' => true,
        'branch_id' => $branch->id,
    ]);
    $admin->branches()->sync([$branch->id]);

    $salesmanUser = User::factory()->create([
        'is_active' => true,
        'branch_id' => $branch->id,
    ]);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'branch_id' => $branch->id,
        'target_catalogs' => 50,
        'target_visits' => 20,
    ]);

    $customerGroup = CustomerGroup::factory()->create();
    $customer = Customer::factory()->create([
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'last_entry_salesman_id' => $salesman->id,
        'customer_group_id' => $customerGroup->id,
    ]);

    $catalog = Catalog::factory()->create();
    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'available_stock' => 100,
        'allocated_stock' => 50,
        'distribution_date' => now()->subDays(10)->toDateString(),
    ]);

    $visit = Visit::factory()->create([
        'salesman_id' => $salesman->id,
        'customer_id' => $customer->id,
        'visit_date' => now()->subDays(2),
        'visit_type' => 'distribution',
    ]);

    // 1. Regular dispatch = 5
    CatalogDispatch::factory()->create([
        'visit_id' => $visit->id,
        'salesman_id' => $salesman->id,
        'customer_id' => $customer->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'quantity' => 5,
        'dispatched_at' => now()->subDays(2),
    ]);

    // 2. Opening stock = 3
    OpeningStock::query()->create([
        'code' => 'OS-TEST01',
        'catalog_id' => $catalog->id,
        'customer_id' => $customer->id,
        'quantity' => 3,
        'added_by' => $salesmanUser->id,
        'added_at' => now()->subDays(2),
    ]);

    // 3. Customer return = 2
    CustomerCatalogReturn::query()->create([
        'code' => 'RET-TEST01',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'catalog_allocation_id' => null,
        'quantity' => 2,
        'returned_at' => now()->subDays(1),
        'created_by' => $salesmanUser->id,
    ]);

    // 4. Customer damage = 1
    CustomerCatalogDamage::query()->create([
        'code' => 'DMG-TEST01',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'catalog_allocation_id' => null,
        'type' => 'damage',
        'quantity' => 1,
        'status' => 'approved',
        'reported_at' => now()->subDays(1),
        'created_by' => $salesmanUser->id,
    ]);

    // Expected gross dispatched quantity: 5 (dispatch) + 3 (opening) = 8
    $expectedDispatched = 8;

    $filters = [
        'date_from' => now()->subDays(7)->toDateString(),
        'date_to' => now()->toDateString(),
    ];

    // Report A: Customer Performance Report
    $customerResp = $this->actingAs($admin)
        ->getJson(route('report-customer-performance-data', $filters))
        ->assertSuccessful();
    expect($customerResp->json('kpis.dispatched_quantity.value'))->toBe($expectedDispatched);

    // Report B: Visit and Dispatch Report
    $visitDispatchResp = $this->actingAs($admin)
        ->getJson(route('report-visit-dispatch-data', $filters))
        ->assertSuccessful();
    expect($visitDispatchResp->json('kpis.dispatched_quantity.value'))->toBe($expectedDispatched);

    // Report C: Salesman Performance Report
    $salesmanResp = $this->actingAs($admin)
        ->getJson(route('report-salesman-performance-data', $filters))
        ->assertSuccessful();
    expect($salesmanResp->json('kpis.dispatched_quantity.value'))->toBe($expectedDispatched);

    $salesmanDetails = $this->actingAs($admin)
        ->getJson(route('report-salesman-performance-details', $filters))
        ->assertSuccessful();
    expect($salesmanDetails->json('data.0.dispatched_quantity'))->toBe($expectedDispatched);

    // Report D: Catalog Performance Report
    $catalogResp = $this->actingAs($admin)
        ->getJson(route('report-catalog-performance-data', $filters))
        ->assertSuccessful();
    expect($catalogResp->json('kpis.dispatched_quantity.value'))->toBe($expectedDispatched);

    $catalogDetails = $this->actingAs($admin)
        ->getJson(route('report-catalog-performance-details', $filters))
        ->assertSuccessful();
    expect($catalogDetails->json('data.0.dispatched_quantity'))->toBe($expectedDispatched);
});
