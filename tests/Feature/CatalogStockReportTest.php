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
use App\Models\StockMovement;
use App\Models\User;
use App\Support\RolesBootstrap;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    RolesBootstrap::ensureSeeded();
});

test('guests are redirected from the catalog stock report page', function () {
    $this->get(route('report-catalog-stock'))
        ->assertRedirect(route('login'));
});

test('authenticated users can view the catalog stock report page with vue bindings', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get(route('report-catalog-stock'))
        ->assertSuccessful()
        ->assertSee('Catalog Stock Report', false)
        ->assertSee('catalog-stock-report-app', false)
        ->assertSee('v-text="displayValue(kpis.current_stock.value)"', false)
        ->assertSee('v-text="displayValue(kpis.godown_stock.value)"', false)
        ->assertSee('v-text="displayValue(kpis.returned.value)"', false)
        ->assertSee('v-text="displayValue(kpis.damaged.value)"', false)
        ->assertSee('v-text="displayValue(kpis.dispatched.value)"', false)
        ->assertSee('v-text="displayValue(kpis.transferred.value)"', false)
        ->assertSee('cust &middot;', false)
        ->assertSee('Stock Lines', false)
        ->assertDontSee('in selected period', false)
        ->assertDontSee('<?php', false);
});

test('warehouse users can open the catalog stock report', function () {
    $user = User::factory()->create([
        'role' => 'Warehouse',
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get(route('report-catalog-stock'))
        ->assertSuccessful()
        ->assertSee('Catalog Stock Report', false);
});

test('salesmen cannot open the catalog stock report', function () {
    $user = User::factory()->create([
        'role' => 'SalesMen',
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get(route('report-catalog-stock'))
        ->assertForbidden();
});

test('catalog stock report data includes current stock position and period movements', function () {
    $user = User::factory()->superAdmin()->create([
        'is_active' => true,
    ]);
    $branch = Branch::factory()->create(['is_active' => true]);
    $category = CatalogCategory::factory()->create();
    $catalog = Catalog::factory()->create([
        'catalog_category_id' => $category->id,
        'name' => 'Festival Brochure',
    ]);

    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'available_stock' => 80,
        'allocated_stock' => 20,
        'distribution_date' => now()->subDays(12),
    ]);

    StockMovement::query()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'movement_type' => 'incoming',
        'quantity' => 100,
        'performed_by' => $user->id,
        'created_at' => now()->subDays(2),
        'updated_at' => now()->subDays(2),
    ]);

    $this->actingAs($user)
        ->getJson(route('report-catalog-stock-data', [
            'date_from' => now()->subDays(7)->toDateString(),
            'date_to' => now()->toDateString(),
        ]))
        ->assertSuccessful()
        ->assertJsonPath('kpis.on_hand.value', 100)
        ->assertJsonPath('kpis.available_stock.value', 80)
        ->assertJsonPath('kpis.current_stock.value', 60)
        ->assertJsonPath('kpis.allocated_stock.value', 20)
        ->assertJsonPath('kpis.utilization_pct.value', 20)
        ->assertJsonPath('kpis.catalogs_tracked.value', 1)
        ->assertJsonPath('kpis.out_of_stock.value', 0)
        ->assertJsonPath('movements.incoming', 100)
        ->assertJsonPath('branches.0.branch', $branch->name)
        ->assertJsonPath('branches.0.on_hand', 100)
        ->assertJsonPath('categories.0.category', $category->name)
        ->assertJsonPath('top_catalogs.0.name', 'Festival Brochure')
        ->assertJsonPath('aging.0.bucket', '0-30');

    $this->actingAs($user)
        ->getJson(route('report-catalog-stock-details', [
            'date_from' => now()->subDays(7)->toDateString(),
            'date_to' => now()->toDateString(),
        ]))
        ->assertSuccessful()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.catalog', 'Festival Brochure')
        ->assertJsonPath('data.0.available_stock', 80)
        ->assertJsonPath('data.0.current_stock', 60)
        ->assertJsonPath('data.0.allocated_stock', 20)
        ->assertJsonPath('data.0.on_hand', 100)
        ->assertJsonPath('data.0.health', 'healthy');
});

test('branch summary and stock lines reflect dispatched balance and allocation', function () {
    $user = User::factory()->superAdmin()->create(['is_active' => true]);
    $branch = Branch::factory()->create(['is_active' => true]);
    $catalog = Catalog::factory()->create();
    $salesman = Salesman::factory()->create();
    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'available_stock' => 100,
        'allocated_stock' => 50,
    ]);
    CatalogAllocation::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
        'allocated_by' => $user->id,
        'quantity' => 20,
        'consumed_quantity' => 5,
        'returned_quantity' => 2,
        'damaged_quantity' => 1,
    ]);

    foreach ([
        ['catalog_id' => $catalog->id, 'catalog_batch_id' => $batch->id, 'movement_type' => 'incoming', 'quantity' => 100, 'performed_by' => $user->id, 'created_at' => now()->subMinutes(2), 'updated_at' => now()->subMinutes(2)],
        ['catalog_id' => $catalog->id, 'catalog_batch_id' => $batch->id, 'movement_type' => 'outgoing', 'quantity' => 5, 'performed_by' => $user->id, 'created_at' => now()->subMinute(), 'updated_at' => now()->subMinute()],
    ] as $movement) {
        StockMovement::query()->create($movement);
    }

    $this->actingAs($user)
        ->getJson(route('report-catalog-stock-data', ['date_from' => now()->subDay()->toDateString(), 'date_to' => now()->toDateString()]))
        ->assertSuccessful()
        ->assertJsonPath('branches.0.available_stock', 95)
        ->assertJsonPath('branches.0.current_stock', 62)
        ->assertJsonPath('branches.0.allocated_stock', 50)
        ->assertJsonPath('branches.0.utilization_pct', 5);

    $this->actingAs($user)
        ->getJson(route('report-catalog-stock-details', ['date_from' => now()->subDay()->toDateString(), 'date_to' => now()->toDateString()]))
        ->assertSuccessful()
        ->assertJsonPath('data.0.available_stock', 95)
        ->assertJsonPath('data.0.allocated_stock', 50)
        ->assertJsonPath('data.0.current_stock', 62);
});

test('catalog stock report health filter returns only matching lines', function () {
    $user = User::factory()->superAdmin()->create([
        'is_active' => true,
    ]);
    $branch = Branch::factory()->create(['is_active' => true]);
    $healthy = Catalog::factory()->create(['name' => 'Healthy Catalog']);
    $empty = Catalog::factory()->create(['name' => 'Empty Catalog']);

    CatalogBatch::factory()->create([
        'catalog_id' => $healthy->id,
        'branch_id' => $branch->id,
        'available_stock' => 80,
        'allocated_stock' => 20,
    ]);

    CatalogBatch::factory()->create([
        'catalog_id' => $empty->id,
        'branch_id' => $branch->id,
        'available_stock' => 0,
        'allocated_stock' => 0,
    ]);

    $this->actingAs($user)
        ->getJson(route('report-catalog-stock-data', [
            'date_from' => now()->subDays(7)->toDateString(),
            'date_to' => now()->toDateString(),
            'health' => 'out',
        ]))
        ->assertSuccessful()
        ->assertJsonPath('kpis.out_of_stock.value', 1)
        ->assertJsonPath('kpis.catalogs_tracked.value', 1)
        ->assertJsonPath('top_catalogs.0.name', 'Empty Catalog');

    $this->actingAs($user)
        ->getJson(route('report-catalog-stock-details', [
            'date_from' => now()->subDays(7)->toDateString(),
            'date_to' => now()->toDateString(),
            'health' => 'out',
        ]))
        ->assertSuccessful()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.health', 'out')
        ->assertJsonPath('data.0.catalog', 'Empty Catalog');
});

test('catalog stock report hides stock outside assigned branches', function () {
    $assigned = Branch::factory()->create(['is_active' => true]);
    $other = Branch::factory()->create(['is_active' => true]);
    $admin = User::factory()->admin()->create([
        'is_active' => true,
        'branch_id' => $assigned->id,
    ]);
    $admin->branches()->sync([$assigned->id]);

    $visible = Catalog::factory()->create(['name' => 'Assigned Stock']);
    $hidden = Catalog::factory()->create(['name' => 'Other Stock']);

    CatalogBatch::factory()->create([
        'catalog_id' => $visible->id,
        'branch_id' => $assigned->id,
        'available_stock' => 40,
        'allocated_stock' => 0,
    ]);

    CatalogBatch::factory()->create([
        'catalog_id' => $hidden->id,
        'branch_id' => $other->id,
        'available_stock' => 75,
        'allocated_stock' => 0,
    ]);

    $this->actingAs($admin)
        ->getJson(route('report-catalog-stock-data', [
            'date_from' => now()->subDays(7)->toDateString(),
            'date_to' => now()->toDateString(),
        ]))
        ->assertSuccessful()
        ->assertJsonPath('kpis.on_hand.value', 40)
        ->assertJsonPath('kpis.catalogs_tracked.value', 1)
        ->assertJsonPath('top_catalogs.0.name', 'Assigned Stock');
});

test('catalog stock report excel export includes stock lines', function () {
    $user = User::factory()->superAdmin()->create([
        'is_active' => true,
    ]);
    $branch = Branch::factory()->create(['is_active' => true]);
    $catalog = Catalog::factory()->create(['name' => 'Export Catalog']);

    CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'available_stock' => 12,
        'allocated_stock' => 3,
    ]);

    $response = $this->actingAs($user)
        ->get(route('report-catalog-stock', [
            'export' => 'excel',
            'date_from' => now()->subDays(7)->toDateString(),
            'date_to' => now()->toDateString(),
        ]));

    $response->assertSuccessful();

    expect($response->streamedContent())
        ->toContain('Export Catalog')
        ->toContain('Current Stock')
        ->toContain('Allocated');
});

test('catalog stock report includes returned and damaged kpis across customer and salesman movements', function () {
    $user = User::factory()->superAdmin()->create([
        'is_active' => true,
    ]);
    $branch = Branch::factory()->create(['is_active' => true]);
    $category = CatalogCategory::factory()->create();
    $catalog = Catalog::factory()->create([
        'catalog_category_id' => $category->id,
        'name' => 'Brochure 2026',
    ]);

    $salesmanUser = User::factory()->create(['is_active' => true]);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'branch_id' => $branch->id,
        'is_active' => true,
    ]);

    $customer = Customer::factory()->create([
        'customer_group_id' => CustomerGroup::factory(),
        'salesman_id' => $salesman->id,
        'branch_id' => $branch->id,
    ]);

    CustomerCatalogReturn::query()->create([
        'code' => 'CRET-CSR-001',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'quantity' => 7,
        'returned_at' => now()->subDay(),
    ]);

    SalesmanCatalogReturn::query()->create([
        'code' => 'SRET-CSR-001',
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'quantity' => 3,
        'returned_at' => now()->subDay(),
    ]);

    CustomerCatalogDamage::query()->create([
        'code' => 'CDMG-CSR-001',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'type' => 'damaged',
        'quantity' => 4,
        'status' => 'reported',
        'reported_at' => now()->subDay(),
    ]);

    CustomerCatalogDamage::query()->create([
        'code' => 'CDMG-CSR-002',
        'customer_id' => null,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'type' => 'lost',
        'quantity' => 2,
        'status' => 'reported',
        'reported_at' => now()->subDay(),
    ]);

    $this->actingAs($user)
        ->getJson(route('report-catalog-stock-data', [
            'date_from' => now()->subDays(7)->toDateString(),
            'date_to' => now()->toDateString(),
        ]))
        ->assertSuccessful()
        ->assertJsonPath('kpis.returned.value', 10)
        ->assertJsonPath('kpis.customer_returned.value', 7)
        ->assertJsonPath('kpis.salesman_returned.value', 3)
        ->assertJsonPath('kpis.damaged.value', 6);
});

test('catalog stock report dispatched kpi matches catalog details formula', function () {
    $user = User::factory()->superAdmin()->create(['is_active' => true]);
    $branch = Branch::factory()->create(['is_active' => true]);
    $catalog = Catalog::factory()->create(['name' => 'Dispatch Calc Catalog']);
    $salesman = Salesman::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);
    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'available_stock' => 100,
        'allocated_stock' => 50,
    ]);
    $customer = Customer::factory()->create([
        'customer_group_id' => CustomerGroup::factory(),
        'salesman_id' => $salesman->id,
        'branch_id' => $branch->id,
    ]);

    // Dispatched 10, Opening 5 (Returns and Damages do not reduce gross dispatched) => 15
    CatalogDispatch::query()->create([
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'quantity' => 10,
        'dispatched_at' => now()->subDays(2),
    ]);

    OpeningStock::query()->create([
        'code' => 'OS-CSR-001',
        'customer_id' => $customer->id,
        'catalog_id' => $catalog->id,
        'quantity' => 5,
        'added_by' => $user->id,
        'added_at' => now()->subDays(5),
    ]);

    CustomerCatalogReturn::query()->create([
        'code' => 'CRET-CSR-002',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'quantity' => 3,
        'returned_at' => now()->subDay(),
    ]);

    CustomerCatalogDamage::query()->create([
        'code' => 'CDMG-CSR-003',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'type' => 'damaged',
        'quantity' => 1,
        'status' => 'reported',
        'reported_at' => now()->subDay(),
    ]);

    $this->actingAs($user)
        ->getJson(route('report-catalog-stock-data', [
            'date_from' => now()->subDays(7)->toDateString(),
            'date_to' => now()->toDateString(),
        ]))
        ->assertSuccessful()
        ->assertJsonPath('kpis.dispatched.value', 15);
});

test('opening stock return does not double count in catalog stock report categories breakdown or details', function () {
    $user = User::factory()->superAdmin()->create(['is_active' => true]);
    $branch = Branch::factory()->create(['is_active' => true]);
    $category = CatalogCategory::factory()->create(['name' => 'Chiffon Fabric']);
    $catalog = Catalog::factory()->create([
        'catalog_category_id' => $category->id,
        'name' => 'Chiffon Catalog',
    ]);
    $salesman = Salesman::factory()->create(['branch_id' => $branch->id]);

    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'batch_number' => 'OPENING-RETURN-00001',
        'available_stock' => 2,
        'allocated_stock' => 2,
        'notes' => 'Customer opening stock return',
        'distribution_date' => now()->subDays(2),
    ]);

    CatalogAllocation::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
        'source_type' => 'opening_return',
        'quantity' => 2,
        'consumed_quantity' => 0,
        'returned_quantity' => 0,
        'damaged_quantity' => 0,
    ]);

    StockMovement::query()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
        'movement_type' => 'return',
        'quantity' => 2,
        'performed_by' => $user->id,
        'created_at' => now()->subDays(2),
        'updated_at' => now()->subDays(2),
    ]);

    $this->actingAs($user)
        ->getJson(route('report-catalog-stock-data', [
            'date_from' => now()->subDays(7)->toDateString(),
            'date_to' => now()->toDateString(),
        ]))
        ->assertSuccessful()
        ->assertJsonPath('categories.0.category', 'Chiffon Fabric')
        ->assertJsonPath('categories.0.current_stock', 2)
        ->assertJsonPath('categories.0.on_hand', 2);

    $this->actingAs($user)
        ->getJson(route('report-catalog-stock-details', [
            'date_from' => now()->subDays(7)->toDateString(),
            'date_to' => now()->toDateString(),
        ]))
        ->assertSuccessful()
        ->assertJsonPath('data.0.current_stock', 2)
        ->assertJsonPath('data.0.on_hand', 2);
});
