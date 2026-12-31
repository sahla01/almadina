<?php

use App\Models\Branch;
use App\Models\Catalog;
use App\Models\CatalogDispatch;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\OpeningStock;
use App\Models\Salesman;
use App\Models\User;
use App\Models\Visit;
use App\Support\RolesBootstrap;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('authenticated user can view salesman performance report page with catalog filter', function () {
    RolesBootstrap::ensureSeeded();

    $user = User::factory()->superAdmin()->create(['is_active' => true]);
    $catalog = Catalog::factory()->create(['name' => 'Royal Velvet']);

    $response = $this->actingAs($user)
        ->get(route('report-salesman-performance'));

    $response->assertSuccessful()
        ->assertSee('Salesman Performance Report')
        ->assertSee('data-catalogs=', false)
        ->assertSee('Royal Velvet');
});

test('salesman performance data endpoint filters by catalog_id and includes opening stock in trend graph', function () {
    RolesBootstrap::ensureSeeded();

    $branch = Branch::factory()->create(['is_active' => true]);
    $admin = User::factory()->superAdmin()->create(['is_active' => true, 'branch_id' => $branch->id]);
    $admin->branches()->sync([$branch->id]);

    $salesmanUser = User::factory()->create(['is_active' => true, 'branch_id' => $branch->id]);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'branch_id' => $branch->id,
        'target_catalogs' => 50,
        'target_visits' => 20,
    ]);

    $customer = Customer::factory()->create([
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'last_entry_salesman_id' => $salesman->id,
        'customer_group_id' => CustomerGroup::factory(),
    ]);

    $catalog1 = Catalog::factory()->create(['name' => 'Fabric Blue']);
    $catalog2 = Catalog::factory()->create(['name' => 'Fabric Red']);

    // Visit
    Visit::factory()->create([
        'salesman_id' => $salesman->id,
        'customer_id' => $customer->id,
        'visit_date' => now()->subDay(),
        'visit_type' => 'distribution',
    ]);

    // Dispatch of Catalog 1 = 10
    CatalogDispatch::factory()->create([
        'salesman_id' => $salesman->id,
        'customer_id' => $customer->id,
        'catalog_id' => $catalog1->id,
        'quantity' => 10,
        'dispatched_at' => now()->subDay(),
    ]);

    // Opening Stock of Catalog 1 = 5
    OpeningStock::query()->create([
        'code' => 'OS-SP-01',
        'customer_id' => $customer->id,
        'catalog_id' => $catalog1->id,
        'quantity' => 5,
        'added_by' => $salesmanUser->id,
        'added_at' => now()->subDay(),
    ]);

    // Dispatch of Catalog 2 = 20
    CatalogDispatch::factory()->create([
        'salesman_id' => $salesman->id,
        'customer_id' => $customer->id,
        'catalog_id' => $catalog2->id,
        'quantity' => 20,
        'dispatched_at' => now()->subDay(),
    ]);

    // 1. Unfiltered: Catalog 1 (10 + 5) + Catalog 2 (20) = 35
    $responseAll = $this->actingAs($admin)
        ->getJson(route('report-salesman-performance-data', [
            'date_from' => now()->subDays(3)->toDateString(),
            'date_to' => now()->toDateString(),
        ]));

    $responseAll->assertSuccessful()
        ->assertJsonPath('kpis.dispatched_quantity.value', 35);

    // Trend graph includes opening stock
    $totalTrendDispatches = array_sum($responseAll->json('trend.dispatched_quantity'));
    expect($totalTrendDispatches)->toBe(35);

    // 2. Filtered by Catalog 1: Only 10 + 5 = 15
    $responseCat1 = $this->actingAs($admin)
        ->getJson(route('report-salesman-performance-data', [
            'catalog_id' => $catalog1->id,
            'date_from' => now()->subDays(3)->toDateString(),
            'date_to' => now()->toDateString(),
        ]));

    $responseCat1->assertSuccessful()
        ->assertJsonPath('kpis.dispatched_quantity.value', 15);

    $totalTrendCat1 = array_sum($responseCat1->json('trend.dispatched_quantity'));
    expect($totalTrendCat1)->toBe(15);

    // 3. Details endpoint filtered by Catalog 1
    $detailsCat1 = $this->actingAs($admin)
        ->getJson(route('report-salesman-performance-details', [
            'catalog_id' => $catalog1->id,
            'date_from' => now()->subDays(3)->toDateString(),
            'date_to' => now()->toDateString(),
        ]));

    $detailsCat1->assertSuccessful();
    $salesmanRow = collect($detailsCat1->json('data'))->firstWhere('id', $salesman->id);
    expect($salesmanRow)->not->toBeNull()
        ->and($salesmanRow['dispatched_quantity'])->toBe(15);
});
