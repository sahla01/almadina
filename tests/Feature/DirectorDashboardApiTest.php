<?php

use App\Models\Area;
use App\Models\Branch;
use App\Models\Catalog;
use App\Models\CatalogAllocation;
use App\Models\CatalogBatch;
use App\Models\CatalogDispatch;
use App\Models\CatalogStockTransfer;
use App\Models\CatalogStockTransferItem;
use App\Models\Country;
use App\Models\Customer;
use App\Models\CustomerCatalogDamage;
use App\Models\CustomerCatalogReturn;
use App\Models\CustomerGroup;
use App\Models\OpeningStock;
use App\Models\Salesman;
use App\Models\User;
use App\Models\Visit;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('director dashboard returns expected structure including new screenshot sections', function () {
    $country = Country::factory()->create(['name' => 'United Arab Emirates', 'code' => 'UAE']);
    $branch = Branch::factory()->create(['country_id' => $country->id, 'name' => 'Dubai Main']);
    $group = CustomerGroup::factory()->create();

    $director = User::factory()->director()->create([
        'country_id' => $country->id,
    ]);

    $salesmanUser = User::factory()->create(['name' => 'Aarav Mehta']);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'country_id' => $country->id,
        'branch_id' => $branch->id,
        'target_visits' => 10,
    ]);

    $customer = Customer::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'customer_group_id' => $group->id,
        'shop_name' => 'Zoya Curtains',
        'name' => 'Zoya Curtains LLC',
        'status' => 'active',
        'latitude' => 25.2048,
        'longitude' => 55.2708,
    ]);

    $catalog = Catalog::factory()->create(['name' => 'Luxury Velvet']);
    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'available_stock' => 100,
        'allocated_stock' => 20,
    ]);

    CatalogAllocation::factory()->create([
        'catalog_batch_id' => $batch->id,
        'catalog_id' => $catalog->id,
        'salesman_id' => $salesman->id,
        'quantity' => 20,
        'status' => 'active',
    ]);

    // Create a visit today
    $visit = Visit::factory()->create([
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'visit_date' => Carbon::now()->subHours(2),
    ]);

    // Create a dispatch today
    $dispatch = CatalogDispatch::factory()->create([
        'visit_id' => $visit->id,
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'quantity' => 6,
        'dispatched_at' => Carbon::now()->subHour(),
    ]);

    // Create a stock transfer today
    $transfer = CatalogStockTransfer::factory()->create([
        'from_branch_id' => $branch->id,
        'to_branch_id' => $branch->id,
        'created_by' => $salesmanUser->id,
        'created_at' => Carbon::now()->subMinutes(30),
    ]);

    CatalogStockTransferItem::create([
        'catalog_stock_transfer_id' => $transfer->id,
        'catalog_id' => $catalog->id,
        'quantity' => 18,
    ]);

    $response = $this->actingAs($director, 'api')
        ->getJson('/api/director/dashboard');

    $response->assertSuccessful()
        ->assertJsonPath('status', true)
        ->assertJsonPath('message', 'Dashboard loaded successfully.')
        // Verify business_snapshot preserved
        ->assertJsonStructure([
            'status',
            'message',
            'result' => [
                'business_snapshot' => [
                    'tested_stock',
                    'distributed',
                    'remaining',
                    'godown_stock',
                    'current_stock',
                    'customers',
                    'total_branches',
                    'total_salesmen',
                ],
                'stock_overview' => [
                    'current_stock',
                    'godown_stock',
                ],
                'today_activity' => [
                    'dispatched_catalogs',
                    'customer_visits',
                ],
                'analytics' => [
                    'catalog_dispatch' => [
                        'sent',
                    ],
                    'customer_visits' => [
                        'sent',
                    ],
                ],
                'sales_overview' => [
                    'distribution',
                    'customer_growth',
                    'active_salesmen',
                    'visits_today',
                    'pending_dispatch',
                ],
                'country_performance',
                'top_salesmen',
                'customer_locations',
                'recent_history' => [
                    '*' => [
                        'id',
                        'type',
                        'title',
                        'subtitle',
                        'time',
                        'date',
                        'created_at',
                    ],
                ],
            ],
        ]);

    // Check specific values
    $response->assertJsonPath('result.today_activity.dispatched_catalogs', 6)
        ->assertJsonPath('result.today_activity.customer_visits', 1)
        ->assertJsonPath('result.stock_overview.godown_stock', 80) // 100 total - 20 allocated
        ->assertJsonPath('result.stock_overview.current_stock', 100) // 80 godown + 20 salesman remaining
        ->assertJsonMissingPath('result.analytics.catalog_dispatch.to_orders_percentage')
        ->assertJsonMissingPath('result.analytics.customer_visits.to_orders_percentage');

    // Check recent history items
    $history = $response->json('result.recent_history');
    expect($history)->not->toBeEmpty();
    expect($history[0]['type'])->toBe('transfer');
    expect($history[0]['title'])->toBe('Godown transfer');
    expect($history[0]['subtitle'])->toContain('18 Cats');

    // Check dispatch item in recent history
    $dispatchItem = collect($history)->firstWhere('type', 'dispatch');
    expect($dispatchItem)->not->toBeNull();
    expect($dispatchItem['title'])->toBe('Dispatched to Zoya Curtains');
    expect($dispatchItem['subtitle'])->toContain('6 catalogs');
    expect($dispatchItem['subtitle'])->toContain('Aarav Mehta');

    // Check visit item in recent history
    $visitItem = collect($history)->firstWhere('type', 'visit');
    expect($visitItem)->not->toBeNull();
    expect($visitItem['title'])->toBe('Visited Zoya Curtains');
    expect($visitItem['subtitle'])->toContain('Aarav Mehta');
});

test('director dashboard counts direct dispatches as customer visits within the selected branch', function () {
    $country = Country::factory()->create();
    $branchA = Branch::factory()->create(['country_id' => $country->id]);
    $branchB = Branch::factory()->create(['country_id' => $country->id]);
    $director = User::factory()->director()->create(['country_id' => $country->id]);
    $catalog = Catalog::factory()->create();

    $salesmanA = Salesman::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branchA->id,
    ]);
    $salesmanB = Salesman::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branchB->id,
    ]);
    $customerA = Customer::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branchA->id,
        'salesman_id' => $salesmanA->id,
    ]);
    $customerB = Customer::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branchB->id,
        'salesman_id' => $salesmanB->id,
    ]);
    $customerC = Customer::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branchA->id,
        'salesman_id' => $salesmanA->id,
    ]);

    CatalogDispatch::factory()->create([
        'visit_id' => null,
        'customer_id' => $customerA->id,
        'salesman_id' => $salesmanA->id,
        'catalog_id' => $catalog->id,
        'dispatched_at' => Carbon::now(),
    ]);
    CatalogDispatch::factory()->create([
        'visit_id' => null,
        'customer_id' => $customerA->id,
        'salesman_id' => $salesmanA->id,
        'catalog_id' => $catalog->id,
        'dispatched_at' => Carbon::now(),
    ]);
    Visit::factory()->create([
        'customer_id' => $customerA->id,
        'salesman_id' => $salesmanA->id,
        'visit_date' => Carbon::now(),
    ]);
    Visit::factory()->create([
        'customer_id' => $customerC->id,
        'salesman_id' => $salesmanA->id,
        'visit_date' => Carbon::now(),
    ]);
    CatalogDispatch::factory()->create([
        'visit_id' => null,
        'customer_id' => $customerB->id,
        'salesman_id' => $salesmanB->id,
        'catalog_id' => $catalog->id,
        'dispatched_at' => Carbon::now(),
    ]);

    $response = $this->actingAs($director, 'api')
        ->getJson('/api/director/dashboard?branch_id='.$branchA->id);

    $response->assertSuccessful()
        ->assertJsonPath('result.today_activity.customer_visits', 2)
        ->assertJsonPath('result.today_activity.dispatch_count', 2);
});

test('director dashboard dispatch totals add opening stock and subtract customer returns', function () {
    $country = Country::factory()->create(['name' => 'United Arab Emirates', 'code' => 'UAE']);
    $branch = Branch::factory()->create(['country_id' => $country->id]);
    $group = CustomerGroup::factory()->create();
    $director = User::factory()->director()->create(['country_id' => $country->id]);
    $salesman = Salesman::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);
    $customer = Customer::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'customer_group_id' => $group->id,
    ]);
    $catalog = Catalog::factory()->create();
    $now = Carbon::now();

    CatalogDispatch::factory()->create([
        'catalog_id' => $catalog->id,
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'quantity' => 6,
        'dispatched_at' => $now->copy()->subHour(),
    ]);
    CustomerCatalogReturn::query()->create([
        'code' => 'DIRECTOR-DASHBOARD-RETURN-001',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'quantity' => 2,
        'returned_at' => $now->copy()->subMinutes(30),
    ]);
    OpeningStock::query()->create([
        'code' => 'DIRECTOR-DASHBOARD-OPENING-001',
        'catalog_id' => $catalog->id,
        'customer_id' => $customer->id,
        'quantity' => 5,
        'added_by' => $director->id,
        'added_at' => $now->copy()->subMinutes(15),
    ]);
    $this->actingAs($director, 'api')
        ->getJson('/api/director/dashboard?branch_id='.$branch->id)
        ->assertSuccessful()
        ->assertJsonPath('result.today_activity.dispatched_catalogs', 11)
        ->assertJsonPath('result.analytics.catalog_dispatch.sent', 11)
        ->assertJsonPath('result.sales_overview.distribution', 11);
});

test('director dashboard respects branch_id filter query parameter', function () {
    $country = Country::factory()->create(['name' => 'United Arab Emirates', 'code' => 'UAE']);
    $branch1 = Branch::factory()->create(['country_id' => $country->id, 'name' => 'Dubai Branch']);
    $branch2 = Branch::factory()->create(['country_id' => $country->id, 'name' => 'Abu Dhabi Branch']);

    $director = User::factory()->director()->create([
        'country_id' => $country->id,
    ]);

    $salesman = Salesman::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branch1->id,
    ]);

    CatalogBatch::factory()->create([
        'branch_id' => $branch1->id,
        'available_stock' => 50,
    ]);
    CatalogBatch::factory()->create([
        'branch_id' => $branch2->id,
        'available_stock' => 75,
    ]);

    // Query for branch 1
    $response = $this->actingAs($director, 'api')
        ->getJson('/api/director/dashboard?branch_id='.$branch1->id);

    $response->assertSuccessful()
        ->assertJsonPath('result.business_snapshot.tested_stock', 50)
        ->assertJsonPath('result.stock_overview.current_stock', 50);

    // Query for branch 2
    $responseBranch2 = $this->actingAs($director, 'api')
        ->getJson('/api/director/dashboard?branch_id='.$branch2->id);

    $responseBranch2->assertSuccessful()
        ->assertJsonPath('result.business_snapshot.tested_stock', 75)
        ->assertJsonPath('result.stock_overview.current_stock', 75);
});

test('director can get today dispatches with pagination, branch filter, and search', function () {
    $country = Country::factory()->create(['name' => 'United Arab Emirates', 'code' => 'UAE']);
    $branch = Branch::factory()->create(['country_id' => $country->id, 'name' => 'Dubai Main']);
    $director = User::factory()->director()->create(['country_id' => $country->id]);

    $salesmanUser1 = User::factory()->create(['name' => 'Arun Kumar']);
    $salesman1 = Salesman::factory()->create([
        'user_id' => $salesmanUser1->id,
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);

    $salesmanUser2 = User::factory()->create(['name' => 'Rahul Das']);
    $salesman2 = Salesman::factory()->create([
        'user_id' => $salesmanUser2->id,
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);

    $customer1 = Customer::factory()->create(['country_id' => $country->id, 'branch_id' => $branch->id, 'salesman_id' => $salesman1->id]);
    $customer2 = Customer::factory()->create(['country_id' => $country->id, 'branch_id' => $branch->id, 'salesman_id' => $salesman2->id]);
    $catalog = Catalog::factory()->create();

    CatalogDispatch::factory()->create([
        'salesman_id' => $salesman1->id,
        'customer_id' => $customer1->id,
        'catalog_id' => $catalog->id,
        'quantity' => 12,
        'dispatched_at' => Carbon::now(),
    ]);

    CatalogDispatch::factory()->create([
        'salesman_id' => $salesman2->id,
        'customer_id' => $customer2->id,
        'catalog_id' => $catalog->id,
        'quantity' => 5,
        'dispatched_at' => Carbon::now(),
    ]);

    $response = $this->actingAs($director, 'api')
        ->getJson('/api/director/today-dispatches?per_page=1&page=1');

    $response->assertSuccessful()
        ->assertJsonPath('status', true)
        ->assertJsonPath('result.summary.total_catalogs', 17)
        ->assertJsonPath('result.summary.total_salesmen', 2)
        ->assertJsonPath('result.current_page', 1)
        ->assertJsonPath('result.per_page', 1)
        ->assertJsonPath('result.total', 2)
        ->assertJsonPath('result.last_page', 2)
        ->assertJsonCount(1, 'result.salesmen');

    $searchResponse = $this->actingAs($director, 'api')
        ->getJson('/api/director/today-dispatches?search=Arun');

    $searchResponse->assertSuccessful()
        ->assertJsonPath('result.total', 1)
        ->assertJsonPath('result.salesmen.0.name', 'Arun Kumar')
        ->assertJsonPath('result.salesmen.0.initials', 'AK');
});

test('director can get today salesman dispatches with pagination and search', function () {
    $country = Country::factory()->create(['name' => 'United Arab Emirates', 'code' => 'UAE']);
    $branch = Branch::factory()->create(['country_id' => $country->id, 'name' => 'Dubai Main']);
    $director = User::factory()->director()->create(['country_id' => $country->id]);

    $salesmanUser = User::factory()->create(['name' => 'Rahul Das']);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);

    $customer = Customer::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'shop_name' => 'Royal Home Furnishing',
        'code' => 'CUST001',
    ]);
    $catalog = Catalog::factory()->create(['name' => 'Classic Velvet Vol 2']);

    CatalogDispatch::factory()->create([
        'salesman_id' => $salesman->id,
        'customer_id' => $customer->id,
        'catalog_id' => $catalog->id,
        'quantity' => 14,
        'dispatched_at' => Carbon::now(),
    ]);

    $response = $this->actingAs($director, 'api')
        ->getJson("/api/director/today-dispatches/{$salesman->id}?per_page=10&page=1");

    $response->assertSuccessful()
        ->assertJsonPath('status', true)
        ->assertJsonPath('result.salesman.name', 'Rahul Das')
        ->assertJsonPath('result.salesman.initials', 'RD')
        ->assertJsonPath('result.salesman.customer_count', 1)
        ->assertJsonPath('result.current_page', 1)
        ->assertJsonPath('result.total', 1)
        ->assertJsonPath('result.dispatches.0.shop_name', 'Royal Home Furnishing')
        ->assertJsonPath('result.dispatches.0.catalogs', 14)
        ->assertJsonPath('result.dispatches.0.status', 'Dispatched');
});

test('director dispatch endpoints include opening stock and subtract returns and damage for today', function () {
    $country = Country::factory()->create(['name' => 'United Arab Emirates', 'code' => 'UAE']);
    $branch = Branch::factory()->create(['country_id' => $country->id]);
    $director = User::factory()->director()->create(['country_id' => $country->id]);
    $salesman = Salesman::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);
    $customer = Customer::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'customer_group_id' => CustomerGroup::factory()->create()->id,
    ]);
    $catalog = Catalog::factory()->create();

    CatalogDispatch::factory()->create([
        'salesman_id' => $salesman->id,
        'customer_id' => $customer->id,
        'catalog_id' => $catalog->id,
        'quantity' => 4,
        'dispatched_at' => Carbon::now(),
    ]);

    OpeningStock::query()->create([
        'code' => 'DIRECTOR-TODAY-OPENING-001',
        'catalog_id' => $catalog->id,
        'customer_id' => $customer->id,
        'quantity' => 10,
        'added_by' => $director->id,
        'added_at' => Carbon::now(),
    ]);
    CustomerCatalogReturn::query()->create([
        'code' => 'DIRECTOR-TODAY-RETURN-001',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'quantity' => 3,
        'returned_at' => Carbon::now(),
    ]);
    CustomerCatalogDamage::query()->create([
        'code' => 'DIRECTOR-TODAY-DAMAGE-001',
        'customer_id' => $customer->id,
        'catalog_id' => $catalog->id,
        'type' => 'lost',
        'quantity' => 2,
        'reported_at' => Carbon::now(),
    ]);

    $this->actingAs($director, 'api')
        ->getJson('/api/director/today-dispatches')
        ->assertSuccessful()
        ->assertJsonPath('result.summary.total_catalogs', 9)
        ->assertJsonPath('result.summary.total_salesmen', 1)
        ->assertJsonPath('result.salesmen.0.salesman_id', $salesman->id)
        ->assertJsonPath('result.salesmen.0.total_catalogs', 9);

    $salesmanDetailResponse = $this->actingAs($director, 'api')
        ->getJson("/api/director/today-dispatches/{$salesman->id}");

    $salesmanDetailResponse->assertSuccessful()
        ->assertJsonPath('result.salesman.total_catalogs', 9)
        ->assertJsonPath('result.salesman.customer_count', 1);

    expect($salesmanDetailResponse->json('result.dispatches'))->toHaveCount(4);
    $statuses = collect($salesmanDetailResponse->json('result.dispatches'))->pluck('status')->all();
    expect($statuses)->toContain('Dispatched')
        ->toContain('Opening Stock')
        ->toContain('Returned')
        ->toContain('Lost');

    $this->actingAs($director, 'api')
        ->getJson('/api/director/catalog-dispatch?period=today')
        ->assertSuccessful()
        ->assertJsonPath('result.summary.catalogs_sent', 14);
});

test('director today-dispatches lists salesman who only added opening stock today', function () {
    $country = Country::factory()->create(['name' => 'United Arab Emirates', 'code' => 'UAE']);
    $branch = Branch::factory()->create(['country_id' => $country->id]);
    $director = User::factory()->director()->create(['country_id' => $country->id]);
    $salesman = Salesman::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);
    $customer = Customer::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'shop_name' => 'Al Baraka Supermarket',
    ]);
    $catalog = Catalog::factory()->create(['name' => 'Spring Catalog 2026']);

    // Only opening stock, no dispatches
    OpeningStock::query()->create([
        'code' => 'OS-ONLY-001',
        'catalog_id' => $catalog->id,
        'customer_id' => $customer->id,
        'quantity' => 5,
        'added_by' => $salesman->user_id,
        'added_at' => Carbon::now(),
    ]);

    $response = $this->actingAs($director, 'api')
        ->getJson('/api/director/today-dispatches');

    $response->assertSuccessful()
        ->assertJsonPath('result.summary.total_catalogs', 5)
        ->assertJsonPath('result.summary.orders_dispatched_today', 1)
        ->assertJsonPath('result.summary.total_salesmen', 1)
        ->assertJsonPath('result.total', 1)
        ->assertJsonPath('result.salesmen.0.salesman_id', $salesman->id)
        ->assertJsonPath('result.salesmen.0.customer_count', 1)
        ->assertJsonPath('result.salesmen.0.total_catalogs', 5);

    $detailResponse = $this->actingAs($director, 'api')
        ->getJson("/api/director/today-dispatches/{$salesman->id}");

    $detailResponse->assertSuccessful()
        ->assertJsonPath('result.salesman.total_catalogs', 5)
        ->assertJsonPath('result.salesman.customer_count', 1)
        ->assertJsonPath('result.total', 1)
        ->assertJsonPath('result.dispatches.0.status', 'Opening Stock')
        ->assertJsonPath('result.dispatches.0.catalogs', 5)
        ->assertJsonPath('result.dispatches.0.customer_id', $customer->id)
        ->assertJsonPath('result.dispatches.0.shop_name', 'Al Baraka Supermarket')
        ->assertJsonPath('result.dispatches.0.catalog_name', 'Spring Catalog 2026');
});

test('director catalog dispatch dashboard includes opening stock and deducts return and damage in top catalogs and salesmen', function () {
    $country = Country::factory()->create(['name' => 'United Arab Emirates', 'code' => 'UAE']);
    $branch = Branch::factory()->create(['country_id' => $country->id]);
    $director = User::factory()->director()->create(['country_id' => $country->id]);

    $salesman = Salesman::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);
    $customer = Customer::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
    ]);
    $catalogA = Catalog::factory()->create(['name' => 'Catalog Alpha']);
    $catalogB = Catalog::factory()->create(['name' => 'Catalog Beta']);

    // Catalog A: 6 dispatches, 4 opening, 2 return, 1 damage => Net = 7
    CatalogDispatch::factory()->create([
        'salesman_id' => $salesman->id,
        'customer_id' => $customer->id,
        'catalog_id' => $catalogA->id,
        'quantity' => 6,
        'dispatched_at' => Carbon::now(),
    ]);
    OpeningStock::query()->create([
        'code' => 'OS-ALPHA-001',
        'catalog_id' => $catalogA->id,
        'customer_id' => $customer->id,
        'quantity' => 4,
        'added_by' => $salesman->user_id,
        'added_at' => Carbon::now(),
    ]);
    CustomerCatalogReturn::query()->create([
        'code' => 'RET-ALPHA-001',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalogA->id,
        'quantity' => 2,
        'returned_at' => Carbon::now(),
    ]);
    CustomerCatalogDamage::query()->create([
        'code' => 'DMG-ALPHA-001',
        'customer_id' => $customer->id,
        'catalog_id' => $catalogA->id,
        'type' => 'damaged',
        'quantity' => 1,
        'reported_at' => Carbon::now(),
    ]);

    // Catalog B: only opening stock 3 => Net = 3
    OpeningStock::query()->create([
        'code' => 'OS-BETA-001',
        'catalog_id' => $catalogB->id,
        'customer_id' => $customer->id,
        'quantity' => 3,
        'added_by' => $salesman->user_id,
        'added_at' => Carbon::now(),
    ]);

    $response = $this->actingAs($director, 'api')
        ->getJson('/api/director/catalog-dispatch?period=today');

    $response->assertSuccessful()
        ->assertJsonPath('result.summary.catalogs_sent', 13) // (6+4) + 3
        ->assertJsonPath('result.top_catalogs.0.catalog_id', $catalogA->id)
        ->assertJsonPath('result.top_catalogs.0.sent_quantity', 10)
        ->assertJsonPath('result.top_catalogs.1.catalog_id', $catalogB->id)
        ->assertJsonPath('result.top_catalogs.1.sent_quantity', 3)
        ->assertJsonPath('result.top_salesmen.0.salesman_id', $salesman->id)
        ->assertJsonPath('result.top_salesmen.0.catalogs_sent', 13);
});

test('director can get visit analysis with branch filter and period', function () {
    $country = Country::factory()->create(['name' => 'United Arab Emirates', 'code' => 'UAE']);
    $branch = Branch::factory()->create(['country_id' => $country->id, 'name' => 'Dubai Main']);
    $director = User::factory()->director()->create(['country_id' => $country->id]);

    $salesmanUser = User::factory()->create(['name' => 'Faisal Ali']);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);

    $customer1 = Customer::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'shop_name' => 'Royal Furnishing',
    ]);

    $customer2 = Customer::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'shop_name' => 'Elegant Interiors',
        'created_at' => Carbon::now()->subDays(45),
    ]);

    // Create visits
    $visit1 = Visit::factory()->create([
        'salesman_id' => $salesman->id,
        'customer_id' => $customer1->id,
        'visit_date' => Carbon::now(),
    ]);

    $catalog = Catalog::factory()->create();
    CatalogDispatch::factory()->create([
        'salesman_id' => $salesman->id,
        'customer_id' => $customer1->id,
        'visit_id' => $visit1->id,
        'catalog_id' => $catalog->id,
        'quantity' => 10,
        'dispatched_at' => Carbon::now(),
    ]);

    $response = $this->actingAs($director, 'api')
        ->getJson('/api/director/visit-analysis?period=month&branch_id='.$branch->id);

    $response->assertSuccessful()
        ->assertJsonPath('status', true)
        ->assertJsonPath('result.summary.total_visits', 1)
        ->assertJsonPath('result.summary.catalogs', 10)
        ->assertJsonPath('result.most_visited_customers.0.shop_name', 'Royal Furnishing')
        ->assertJsonPath('result.most_visited_customers.0.visits_count', 1)
        ->assertJsonPath('result.not_visited_recently.over_30_days_count', 1)
        ->assertJsonPath('result.not_visited_recently.preview.0.shop_name', 'Elegant Interiors')
        ->assertJsonMissingPath('result.visits_trend');
});

test('most visited customers returns customers with visits during the selected period', function () {
    $country = Country::factory()->create(['name' => 'United Arab Emirates', 'code' => 'UAE']);
    $branch = Branch::factory()->create(['country_id' => $country->id, 'name' => 'Dubai Main']);
    $director = User::factory()->director()->create(['country_id' => $country->id]);
    $salesmanUser = User::factory()->create(['name' => 'Faisal Ali']);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);

    $visitedCustomer = Customer::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'shop_name' => 'Visited Customer',
    ]);
    Visit::factory()->create([
        'customer_id' => $visitedCustomer->id,
        'salesman_id' => $salesman->id,
        'visit_date' => Carbon::now(),
    ]);

    $dispatchedCustomer = Customer::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
    ]);
    CatalogDispatch::factory()->create([
        'customer_id' => $dispatchedCustomer->id,
        'salesman_id' => $salesman->id,
        'visit_id' => null,
    ]);

    $response = $this->actingAs($director, 'api')
        ->getJson('/api/director/visit-analysis/most-visited-customers?period=month');

    $response->assertSuccessful()
        ->assertJsonPath('status', true)
        ->assertJsonPath('result.total', 1)
        ->assertJsonPath('result.customers.0.customer_id', $visitedCustomer->id)
        ->assertJsonPath('result.customers.0.shop_name', 'Visited Customer')
        ->assertJsonPath('result.customers.0.visits_count', 1);
});

test('director can get paginated not visited customers list with search', function () {
    $country = Country::factory()->create(['name' => 'United Arab Emirates', 'code' => 'UAE']);
    $branch = Branch::factory()->create(['country_id' => $country->id, 'name' => 'Dubai Main']);
    $director = User::factory()->director()->create(['country_id' => $country->id]);

    $salesmanUser = User::factory()->create(['name' => 'Faisal Ali']);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);

    $area = Area::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branch->id,
        'name' => 'DRAGON MART (1) (SAEED)',
    ]);

    $customer = Customer::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branch->id,
        'area_id' => $area->id,
        'salesman_id' => $salesman->id,
        'name' => 'Arun Kumar',
        'shop_name' => 'Arun Kumar',
        'created_at' => Carbon::now()->subDays(64),
    ]);

    $response = $this->actingAs($director, 'api')
        ->getJson('/api/director/visit-analysis/not-visited?days=30&per_page=15&page=1');

    $response->assertSuccessful()
        ->assertJsonPath('status', true)
        ->assertJsonPath('result.title', 'Not visited recently')
        ->assertJsonPath('result.total', 1)
        ->assertJsonPath('result.customers.0.customer_name', 'Arun Kumar')
        ->assertJsonPath('result.customers.0.salesman_name', 'Faisal Ali')
        ->assertJsonPath('result.customers.0.area', 'DRAGON MART')
        ->assertJsonPath('result.customers.0.days_not_visited', 64);
});

test('director not visited api returns null area when customer has no area', function () {
    $country = Country::factory()->create(['name' => 'United Arab Emirates', 'code' => 'UAE']);
    $branch = Branch::factory()->create(['country_id' => $country->id, 'name' => 'Dubai Main']);
    $director = User::factory()->director()->create(['country_id' => $country->id]);

    $salesman = Salesman::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);

    Customer::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branch->id,
        'area_id' => null,
        'salesman_id' => $salesman->id,
        'name' => 'No Area Shop',
        'shop_name' => 'No Area Shop',
        'created_at' => Carbon::now()->subDays(40),
    ]);

    $response = $this->actingAs($director, 'api')
        ->getJson('/api/director/visit-analysis/not-visited?days=30&per_page=15&page=1');

    $response->assertSuccessful()
        ->assertJsonPath('result.total', 1)
        ->assertJsonPath('result.customers.0.area', null);
});

test('director dashboard godown stock increases on salesman return and does not change on damage or loss', function () {
    $country = Country::factory()->create(['name' => 'United Arab Emirates', 'code' => 'UAE']);
    $branch = Branch::factory()->create(['country_id' => $country->id, 'name' => 'Dubai Main']);
    $director = User::factory()->director()->create(['country_id' => $country->id]);
    $salesmanUser = User::factory()->create(['name' => 'Salesman One']);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);

    $catalog = Catalog::factory()->create(['name' => 'Test Catalog']);
    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'available_stock' => 100,
        'allocated_stock' => 50,
    ]);

    $allocation = CatalogAllocation::factory()->create([
        'catalog_batch_id' => $batch->id,
        'catalog_id' => $catalog->id,
        'salesman_id' => $salesman->id,
        'quantity' => 50,
        'status' => 'active',
    ]);

    // Initial check: godown_stock = 100 - 50 = 50
    $initialResponse = $this->actingAs($director, 'api')
        ->getJson('/api/director/dashboard');

    $initialResponse->assertSuccessful()
        ->assertJsonPath('result.stock_overview.godown_stock', 50)
        ->assertJsonPath('result.business_snapshot.godown_stock', 50);

    // Salesman returns 10 to godown
    $this->actingAs($salesmanUser, 'api')
        ->postJson('/api/return-damage-store', [
            'source' => 'my_stock',
            'return' => [[
                'catalog_id' => $catalog->id,
                'quantity' => 10,
            ]],
        ])
        ->assertCreated();

    // After return: godown_stock should INCREASE from 50 to 60
    $afterReturnResponse = $this->actingAs($director, 'api')
        ->getJson('/api/director/dashboard');

    $afterReturnResponse->assertSuccessful()
        ->assertJsonPath('result.stock_overview.godown_stock', 60)
        ->assertJsonPath('result.business_snapshot.godown_stock', 60);

    // Salesman reports 5 damaged
    $this->actingAs($salesmanUser, 'api')
        ->postJson('/api/return-damage-store', [
            'source' => 'my_stock',
            'damage' => [[
                'catalog_id' => $catalog->id,
                'quantity' => 5,
                'type' => 'damaged',
            ]],
        ])
        ->assertCreated();

    // After damage: godown_stock should NOT change (remains 60)
    $afterDamageResponse = $this->actingAs($director, 'api')
        ->getJson('/api/director/dashboard');

    $afterDamageResponse->assertSuccessful()
        ->assertJsonPath('result.stock_overview.godown_stock', 60)
        ->assertJsonPath('result.business_snapshot.godown_stock', 60);
});

test('director dashboard top salesmen catalog count correctly factors in dispatches, opening stock, returns and damages', function () {
    $country = Country::factory()->create(['name' => 'United Arab Emirates', 'code' => 'UAE']);
    $branch = Branch::factory()->create(['country_id' => $country->id, 'name' => 'Dubai Main']);
    $group = CustomerGroup::factory()->create();

    $director = User::factory()->director()->create(['country_id' => $country->id]);

    $user1 = User::factory()->create(['name' => 'Salesman One']);
    $salesman1 = Salesman::factory()->create([
        'user_id' => $user1->id,
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);

    $user2 = User::factory()->create(['name' => 'Salesman Two']);
    $salesman2 = Salesman::factory()->create([
        'user_id' => $user2->id,
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);

    $customer1 = Customer::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branch->id,
        'salesman_id' => $salesman1->id,
        'customer_group_id' => $group->id,
    ]);

    $customer2 = Customer::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branch->id,
        'salesman_id' => $salesman2->id,
        'customer_group_id' => $group->id,
    ]);

    $catalog = Catalog::factory()->create();
    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'available_stock' => 100,
        'allocated_stock' => 50,
    ]);

    $alloc1 = CatalogAllocation::factory()->create([
        'salesman_id' => $salesman1->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'quantity' => 20,
        'consumed_quantity' => 10,
        'status' => 'active',
    ]);

    $alloc2 = CatalogAllocation::factory()->create([
        'salesman_id' => $salesman2->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'quantity' => 20,
        'consumed_quantity' => 8,
        'status' => 'active',
    ]);

    // Salesman 1:
    // Dispatch: 10
    CatalogDispatch::query()->create([
        'customer_id' => $customer1->id,
        'salesman_id' => $salesman1->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'catalog_allocation_id' => $alloc1->id,
        'quantity' => 10,
        'dispatched_at' => Carbon::now(),
    ]);

    // Opening Stock: 5
    OpeningStock::query()->create([
        'code' => 'OS-S1-001',
        'customer_id' => $customer1->id,
        'catalog_id' => $catalog->id,
        'quantity' => 5,
        'added_by' => $user1->id,
        'added_at' => Carbon::now(),
    ]);

    // Return: 2
    CustomerCatalogReturn::query()->create([
        'code' => 'RET-S1-001',
        'customer_id' => $customer1->id,
        'salesman_id' => $salesman1->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'catalog_allocation_id' => $alloc1->id,
        'quantity' => 2,
        'returned_at' => Carbon::now(),
    ]);

    // Damage: 1
    CustomerCatalogDamage::query()->create([
        'code' => 'DMG-S1-001',
        'customer_id' => $customer1->id,
        'salesman_id' => $salesman1->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'catalog_allocation_id' => $alloc1->id,
        'type' => 'damaged',
        'quantity' => 1,
        'reported_at' => Carbon::now(),
    ]);
    // Salesman 1 Gross: 10 + 5 = 15 (returns and damages do not reduce catalog count)

    // Salesman 2:
    // Dispatch: 8
    CatalogDispatch::query()->create([
        'customer_id' => $customer2->id,
        'salesman_id' => $salesman2->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'catalog_allocation_id' => $alloc2->id,
        'quantity' => 8,
        'dispatched_at' => Carbon::now(),
    ]);

    // Return: 1
    CustomerCatalogReturn::query()->create([
        'code' => 'RET-S2-001',
        'customer_id' => $customer2->id,
        'salesman_id' => $salesman2->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'catalog_allocation_id' => $alloc2->id,
        'quantity' => 1,
        'returned_at' => Carbon::now(),
    ]);
    // Salesman 2 Gross: 8

    $response = $this->actingAs($director, 'api')
        ->getJson('/api/director/dashboard');

    $response->assertSuccessful();

    $topSalesmen = collect($response->json('result.top_salesmen'));

    $s1 = $topSalesmen->firstWhere('salesman_id', $salesman1->id);
    $s2 = $topSalesmen->firstWhere('salesman_id', $salesman2->id);

    expect($s1)->not->toBeNull()
        ->and($s1['catalogs'])->toBe(15);

    expect($s2)->not->toBeNull()
        ->and($s2['catalogs'])->toBe(8);

    // Salesman 1 has higher net catalogs so should be ranked higher
    expect($topSalesmen->first()['salesman_id'])->toBe($salesman1->id);
});

test('director dashboard customer_locations returns area salesmen and supports salesman filter', function (): void {
    $country = Country::factory()->create();
    $branch = Branch::factory()->create(['country_id' => $country->id]);
    $director = User::factory()->director()->create(['country_id' => $country->id]);

    $area = Area::factory()->create([
        'branch_id' => $branch->id,
        'country_id' => $branch->country_id,
        'name' => 'Manama Center',
    ]);

    // Salesman 1: Direct salesman
    $user1 = User::factory()->create(['name' => 'MR JAWAD']);
    $salesman1 = Salesman::factory()->create([
        'user_id' => $user1->id,
        'branch_id' => $branch->id,
        'country_id' => $branch->country_id,
        'employee_code' => 'EMP-JAWAD',
    ]);

    // Salesman 2: Area-assigned salesman (0 direct customers)
    $user2 = User::factory()->create(['name' => 'MR SHAFI']);
    $salesman2 = Salesman::factory()->create([
        'user_id' => $user2->id,
        'branch_id' => $branch->id,
        'country_id' => $branch->country_id,
        'employee_code' => 'EMP-SHAFI',
    ]);
    $salesman2->areas()->attach($area->id);

    // Customer with direct salesman1 and in area where salesman2 is assigned
    $customer = Customer::factory()->create([
        'branch_id' => $branch->id,
        'country_id' => $branch->country_id,
        'area_id' => $area->id,
        'salesman_id' => $salesman1->id,
        'name' => 'Al Noor Textile',
        'shop_name' => 'AL NOOR',
        'latitude' => 26.2285,
        'longitude' => 50.5860,
        'status' => 'active',
    ]);

    // 1. Unfiltered request: both salesmen should be represented in customer_locations
    $response = $this->actingAs($director, 'api')
        ->getJson('/api/director/dashboard?branch_id='.$branch->id);

    $response->assertSuccessful();

    $locations = collect($response->json('result.customer_locations'));
    $loc = $locations->firstWhere('customer_id', $customer->id);

    expect($loc)->not->toBeNull()
        ->and($loc['salesman'])->toContain('MR JAWAD')
        ->and($loc['salesman'])->toContain('MR SHAFI')
        ->and($loc['salesman_ids'])->toContain($salesman1->id)
        ->and($loc['salesman_ids'])->toContain($salesman2->id)
        ->and($loc['area'])->toBe('Manama Center');

    // 2. Filter by salesman_id for the area-assigned salesman (who has 0 direct customers)
    $filteredResponse = $this->actingAs($director, 'api')
        ->getJson('/api/director/dashboard?branch_id='.$branch->id.'&salesman_id='.$salesman2->id);

    $filteredResponse->assertSuccessful();
    $filteredLocations = collect($filteredResponse->json('result.customer_locations'));
    expect($filteredLocations)->toHaveCount(1)
        ->and($filteredLocations->first()['customer_id'])->toBe($customer->id)
        ->and($filteredLocations->first()['salesman_id'])->toBe($salesman2->id);

    // 3. Search by area salesman name
    $searchResponse = $this->actingAs($director, 'api')
        ->getJson('/api/director/dashboard?branch_id='.$branch->id.'&search=SHAFI');

    $searchResponse->assertSuccessful();
    $searchLocations = collect($searchResponse->json('result.customer_locations'));
    expect($searchLocations)->toHaveCount(1)
        ->and($searchLocations->first()['customer_id'])->toBe($customer->id);
});

test('director dashboard uses latest visit coordinates when customer coordinates are missing', function (): void {
    $country = Country::factory()->create();
    $branch = Branch::factory()->create(['country_id' => $country->id]);
    $director = User::factory()->director()->create(['country_id' => $country->id]);
    $salesman = Salesman::factory()->create([
        'branch_id' => $branch->id,
        'country_id' => $country->id,
    ]);
    $customer = Customer::factory()->create([
        'branch_id' => $branch->id,
        'country_id' => $country->id,
        'salesman_id' => $salesman->id,
        'latitude' => null,
        'longitude' => null,
        'status' => 'active',
    ]);
    Visit::factory()->create([
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'visit_date' => now()->subDay(),
        'latitude' => 25.2048,
        'longitude' => 55.2708,
    ]);
    Visit::factory()->create([
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'visit_date' => now(),
        'latitude' => 25.1972,
        'longitude' => 55.2744,
    ]);

    $response = $this->actingAs($director, 'api')
        ->getJson('/api/director/dashboard?branch_id='.$branch->id.'&salesman_id='.$salesman->id);

    $response->assertSuccessful()->assertJsonPath('status', true);

    $location = collect($response->json('result.customer_locations'))
        ->firstWhere('customer_id', $customer->id);

    expect($location)->not->toBeNull()
        ->and($location['latitude'])->toBe(25.1972)
        ->and($location['longitude'])->toBe(55.2744);
});
