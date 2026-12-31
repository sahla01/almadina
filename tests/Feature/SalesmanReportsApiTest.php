<?php

use App\Models\Area;
use App\Models\Branch;
use App\Models\Catalog;
use App\Models\CatalogAllocation;
use App\Models\CatalogBatch;
use App\Models\CatalogDispatch;
use App\Models\Country;
use App\Models\Customer;
use App\Models\CustomerCatalogDamage;
use App\Models\CustomerCatalogReturn;
use App\Models\CustomerGroup;
use App\Models\OpeningStock;
use App\Models\Salesman;
use App\Models\SalesmanCatalogReturn;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitImage;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function salesmanReportContext(): array
{
    $user = User::factory()->create(['is_active' => true]);
    $salesman = Salesman::factory()->create(['user_id' => $user->id]);
    $customerGroup = CustomerGroup::factory()->create();

    $customer1 = Customer::factory()->create([
        'salesman_id' => $salesman->id,
        'customer_group_id' => $customerGroup->id,
        'name' => 'John Traders',
        'shop_name' => 'Al Madina Mart',
        'code' => 'CUST-001',
        'phone' => '1234567890',
        'address' => 'Downtown Dubai',
    ]);

    $customer2 = Customer::factory()->create([
        'salesman_id' => $salesman->id,
        'customer_group_id' => $customerGroup->id,
        'name' => 'Elite Retail',
        'shop_name' => 'Elite Supermarket',
        'code' => 'CUST-002',
        'phone' => '9876543210',
        'address' => 'Deira Dubai',
    ]);

    $catalog1 = Catalog::factory()->create(['name' => 'Winter Catalog 2026', 'code' => 'CAT-WIN']);
    $catalog2 = Catalog::factory()->create(['name' => 'Summer Catalog 2026', 'code' => 'CAT-SUM']);

    $batch1 = CatalogBatch::factory()->create(['catalog_id' => $catalog1->id, 'available_stock' => 50, 'allocated_stock' => 50]);
    $batch2 = CatalogBatch::factory()->create(['catalog_id' => $catalog2->id, 'available_stock' => 50, 'allocated_stock' => 50]);

    $allocation1 = CatalogAllocation::factory()->create([
        'catalog_id' => $catalog1->id,
        'catalog_batch_id' => $batch1->id,
        'salesman_id' => $salesman->id,
        'quantity' => 20,
    ]);

    $allocation2 = CatalogAllocation::factory()->create([
        'catalog_id' => $catalog2->id,
        'catalog_batch_id' => $batch2->id,
        'salesman_id' => $salesman->id,
        'quantity' => 20,
    ]);

    return compact('user', 'salesman', 'customer1', 'customer2', 'catalog1', 'catalog2', 'batch1', 'batch2', 'allocation1', 'allocation2');
}

test('salesman details dispatch count excludes customer and salesman return quantities', function () {
    $ctx = salesmanReportContext();
    $admin = User::factory()->superAdmin()->create();
    $ctx['salesman']->update(['hire_date' => now()->toDateString()]);

    CatalogDispatch::factory()->create([
        'salesman_id' => $ctx['salesman']->id,
        'customer_id' => $ctx['customer1']->id,
        'catalog_id' => $ctx['catalog1']->id,
        'catalog_batch_id' => $ctx['batch1']->id,
        'catalog_allocation_id' => $ctx['allocation1']->id,
        'quantity' => 10,
        'dispatched_at' => now(),
    ]);

    CustomerCatalogReturn::create([
        'code' => 'RET-SALESMAN-DETAIL-001',
        'customer_id' => $ctx['customer1']->id,
        'salesman_id' => $ctx['salesman']->id,
        'catalog_id' => $ctx['catalog1']->id,
        'catalog_batch_id' => $ctx['batch1']->id,
        'catalog_allocation_id' => $ctx['allocation1']->id,
        'quantity' => 3,
        'returned_at' => now(),
    ]);

    SalesmanCatalogReturn::create([
        'code' => 'SRET-SALESMAN-DETAIL-001',
        'salesman_id' => $ctx['salesman']->id,
        'catalog_id' => $ctx['catalog1']->id,
        'catalog_batch_id' => $ctx['batch1']->id,
        'catalog_allocation_id' => $ctx['allocation1']->id,
        'quantity' => 2,
        'returned_at' => now(),
    ]);

    $response = $this->actingAs($admin, 'api')
        ->getJson('/api/salesman-details/'.$ctx['salesman']->id);

    $response->assertSuccessful()
        ->assertJsonPath('result.salesman.catalog_dispatches', 10)
        ->assertJsonPath('result.salesman.dispatch_quantity', 10)
        ->assertJsonPath('result.salesman.customer_return_quantity', 3)
        ->assertJsonPath('result.salesman.salesman_return_quantity', 2);
});

test('salesman visit history report API returns visits with shop name, customer name, date and photos', function () {
    $ctx = salesmanReportContext();

    $visit1 = Visit::factory()->create([
        'salesman_id' => $ctx['salesman']->id,
        'customer_id' => $ctx['customer1']->id,
        'code' => 'VIS-1001',
        'visit_date' => now()->subDay(),
        'visit_type' => 'regular',
        'notes' => 'Customer was very satisfied',
    ]);

    VisitImage::create([
        'visit_id' => $visit1->id,
        'uploaded_by' => $ctx['user']->id,
        'file_path' => 'visits/test_photo.jpg',
        'file_type' => 'image/jpeg',
    ]);

    $visit2 = Visit::factory()->create([
        'salesman_id' => $ctx['salesman']->id,
        'customer_id' => $ctx['customer2']->id,
        'code' => 'VIS-1002',
        'visit_date' => Carbon::parse('2026-11-13 05:09:00', 'UTC'),
        'visit_type' => 'follow_up',
        'notes' => 'Checked catalog shelf placement',
    ]);

    // Test primary route
    $response = $this->actingAs($ctx['user'], 'api')
        ->getJson('/api/salesman/reports/visits');

    $response->assertOk()
        ->assertJsonPath('status', true)
        ->assertJsonPath('result.summary.total_visits', 2)
        ->assertJsonPath('result.summary.total_shops_visited', 2);

    $items = $response->json('result.data');
    expect($items)->toHaveCount(2);

    $first = $items[0];
    expect($first)->toHaveKeys(['id', 'code', 'customer_id', 'customer_name', 'shop_name', 'customer_code', 'phone', 'address', 'visit_date', 'visit_time', 'photos', 'notes']);

    // Check visit2 converted to display timezone Asia/Kolkata (05:09 UTC -> 10:39 AM IST)
    $visit2Item = collect($items)->firstWhere('id', $visit2->id);
    expect($visit2Item['visit_time'])->toBe('10:39 AM')
        ->and($visit2Item['visit_date_formatted'])->toBe('13 Nov 2026, 10:39 AM')
        ->and($visit2Item['visit_date'])->toBe('13 Nov 2026');

    // Check photo structure in visit1
    $visit1Item = collect($items)->firstWhere('id', $visit1->id);
    expect($visit1Item['shop_name'])->toBe('Al Madina Mart');
    expect($visit1Item['customer_name'])->toBe('John Traders');
    expect($visit1Item['photos_count'])->toBe(1);
    expect($visit1Item['photos'][0]['file_type'])->toBe('image/jpeg');
    expect($visit1Item['photos'][0]['url'])->toContain('visits/test_photo.jpg');

    // Test alias route
    $aliasResp = $this->actingAs($ctx['user'], 'api')
        ->getJson('/api/salesman/visit-report');
    $aliasResp->assertOk()->assertJsonPath('status', true);

    // Test search filter
    $searchResp = $this->actingAs($ctx['user'], 'api')
        ->getJson('/api/salesman/visit-report?search=Madina');
    $searchResp->assertOk()
        ->assertJsonPath('result.summary.total_visits', 1)
        ->assertJsonPath('result.data.0.shop_name', 'Al Madina Mart');
});

test('salesman dispatch history report API lists shops with total catalogs holding and dispatches count', function () {
    $ctx = salesmanReportContext();

    // Customer 1: Dispatched 10 of catalog1, 5 opening stock of catalog2, returned 2 of catalog1, damaged 1 of catalog2
    CatalogDispatch::factory()->create([
        'salesman_id' => $ctx['salesman']->id,
        'customer_id' => $ctx['customer1']->id,
        'catalog_id' => $ctx['catalog1']->id,
        'catalog_batch_id' => $ctx['batch1']->id,
        'catalog_allocation_id' => $ctx['allocation1']->id,
        'quantity' => 10,
        'dispatched_at' => now()->subDays(2),
    ]);

    OpeningStock::create([
        'code' => 'OP-001',
        'customer_id' => $ctx['customer1']->id,
        'catalog_id' => $ctx['catalog2']->id,
        'quantity' => 5,
        'added_by' => $ctx['user']->id,
    ]);

    CustomerCatalogReturn::create([
        'code' => 'RET-001',
        'customer_id' => $ctx['customer1']->id,
        'salesman_id' => $ctx['salesman']->id,
        'catalog_id' => $ctx['catalog1']->id,
        'catalog_allocation_id' => $ctx['allocation1']->id,
        'catalog_batch_id' => $ctx['batch1']->id,
        'quantity' => 2,
        'return_date' => now()->toDateString(),
        'created_by' => $ctx['user']->id,
    ]);

    CustomerCatalogDamage::create([
        'code' => 'DMG-001',
        'customer_id' => $ctx['customer1']->id,
        'salesman_id' => $ctx['salesman']->id,
        'catalog_id' => $ctx['catalog2']->id,
        'quantity' => 1,
        'damage_date' => now()->toDateString(),
        'reported_by' => $ctx['user']->id,
    ]);

    // Net for Customer 1:
    // Catalog 1: 10 - 2 = 8
    // Catalog 2: 5 - 1 = 4
    // Total in shop = 12, distinct = 2

    // Customer 2: Dispatched 6 of catalog2
    CatalogDispatch::factory()->create([
        'salesman_id' => $ctx['salesman']->id,
        'customer_id' => $ctx['customer2']->id,
        'catalog_id' => $ctx['catalog2']->id,
        'catalog_batch_id' => $ctx['batch2']->id,
        'catalog_allocation_id' => $ctx['allocation2']->id,
        'quantity' => 6,
        'dispatched_at' => now()->subDay(),
    ]);

    // Test primary route
    $response = $this->actingAs($ctx['user'], 'api')
        ->getJson('/api/salesman/reports/dispatches');

    $response->assertOk()
        ->assertJsonPath('status', true);

    $data = $response->json('result.data');
    expect($data)->toHaveCount(2);

    $cust1Item = collect($data)->firstWhere('customer_id', $ctx['customer1']->id);
    expect($cust1Item['shop_name'])->toBe('Al Madina Mart');
    expect($cust1Item['customer_name'])->toBe('John Traders');
    expect($cust1Item['total_catalogs_count'])->toBe(12);
    expect($cust1Item['distinct_catalogs_count'])->toBe(2);
    expect($cust1Item['total_dispatches_count'])->toBe(1);

    $cust2Item = collect($data)->firstWhere('customer_id', $ctx['customer2']->id);
    expect($cust2Item['shop_name'])->toBe('Elite Supermarket');
    expect($cust2Item['total_catalogs_count'])->toBe(6);
    expect($cust2Item['distinct_catalogs_count'])->toBe(1);

    // Test alias route
    $aliasResp = $this->actingAs($ctx['user'], 'api')
        ->getJson('/api/salesman/dispatch-report');
    $aliasResp->assertOk()->assertJsonPath('status', true);

    // Test search filter
    $searchResp = $this->actingAs($ctx['user'], 'api')
        ->getJson('/api/salesman/dispatch-report?search=Elite');
    $searchResp->assertOk();
    expect($searchResp->json('result.data'))->toHaveCount(1);
    expect($searchResp->json('result.data.0.shop_name'))->toBe('Elite Supermarket');
});

test('salesman dispatch report includes manager dispatches for customers in shared areas only', function () {
    $ctx = salesmanReportContext();
    $country = Country::factory()->create();
    $branch = Branch::factory()->create(['country_id' => $country->id]);
    $area = Area::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);
    $otherArea = Area::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);

    $managerUser = User::factory()->create(['role' => 'Manager']);
    $managerSalesman = Salesman::factory()->create([
        'user_id' => $managerUser->id,
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);
    $ctx['salesman']->update([
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);
    $managerSalesman->areas()->attach([$area->id, $otherArea->id]);
    $ctx['salesman']->areas()->attach($area->id);

    $sharedCustomer = Customer::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branch->id,
        'area_id' => $area->id,
        'salesman_id' => $managerSalesman->id,
    ]);
    $unsharedCustomer = Customer::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branch->id,
        'area_id' => $otherArea->id,
        'salesman_id' => $managerSalesman->id,
    ]);

    foreach ([$sharedCustomer, $unsharedCustomer] as $customer) {
        CatalogDispatch::factory()->create([
            'salesman_id' => $managerSalesman->id,
            'customer_id' => $customer->id,
            'catalog_id' => $ctx['catalog1']->id,
            'catalog_batch_id' => $ctx['batch1']->id,
            'catalog_allocation_id' => $ctx['allocation1']->id,
            'quantity' => 7,
        ]);
    }

    $response = $this->actingAs($ctx['user'], 'api')
        ->getJson('/api/salesman/dispatch-report');

    $response->assertSuccessful()->assertJsonPath('status', true);

    $reportedCustomers = collect($response->json('result.data'));
    expect($reportedCustomers)->toHaveCount(1)
        ->and($reportedCustomers->first()['customer_id'])->toBe($sharedCustomer->id)
        ->and($reportedCustomers->first()['total_dispatches_count'])->toBe(1)
        ->and($reportedCustomers->first()['total_catalogs_count'])->toBe(7);
});

test('salesman dispatch report formats last dispatch time like the visit report', function () {
    $ctx = salesmanReportContext();
    $india = Country::factory()->create([
        'settings' => ['timezone' => 'Asia/Kolkata'],
    ]);
    $dubai = Country::factory()->create([
        'settings' => ['timezone' => 'Asia/Dubai'],
    ]);
    $ctx['user']->update(['country_id' => $india->id]);
    $ctx['salesman']->update(['country_id' => $dubai->id]);

    $eventTimeUtc = Carbon::parse('2026-11-13 05:09:00', 'UTC');
    Visit::factory()->create([
        'salesman_id' => $ctx['salesman']->id,
        'customer_id' => $ctx['customer1']->id,
        'visit_date' => $eventTimeUtc,
    ]);
    CatalogDispatch::factory()->create([
        'salesman_id' => $ctx['salesman']->id,
        'customer_id' => $ctx['customer1']->id,
        'catalog_id' => $ctx['catalog1']->id,
        'catalog_batch_id' => $ctx['batch1']->id,
        'catalog_allocation_id' => $ctx['allocation1']->id,
        'quantity' => 3,
        'dispatched_at' => $eventTimeUtc,
    ]);

    $visitResponse = $this->actingAs($ctx['user'], 'api')
        ->getJson('/api/salesman/visit-report');
    $dispatchResponse = $this->actingAs($ctx['user'], 'api')
        ->getJson('/api/salesman/dispatch-report');

    $visitResponse->assertOk()->assertJsonPath('status', true);
    $dispatchResponse->assertOk()->assertJsonPath('status', true);

    $visit = collect($visitResponse->json('result.data'))
        ->firstWhere('customer_id', $ctx['customer1']->id);
    $customerReport = collect($dispatchResponse->json('result.data'))
        ->firstWhere('customer_id', $ctx['customer1']->id);

    expect($customerReport['last_dispatched_at'])->toBe($visit['visit_date_formatted'])
        ->and($customerReport['last_dispatched_at'])->toBe('13 Nov 2026, 09:09 AM')
        ->and($customerReport['last_dispatched_at_raw'])->toBe('2026-11-13T09:09:00+04:00');
});

test('salesman customer dispatch details formats dispatch times like the dispatch report', function () {
    $ctx = salesmanReportContext();
    $india = Country::factory()->create([
        'settings' => ['timezone' => 'Asia/Kolkata'],
    ]);
    $dubai = Country::factory()->create([
        'settings' => ['timezone' => 'Asia/Dubai'],
    ]);
    $ctx['user']->update(['country_id' => $india->id]);
    $ctx['salesman']->update(['country_id' => $dubai->id]);

    CatalogDispatch::factory()->create([
        'salesman_id' => $ctx['salesman']->id,
        'customer_id' => $ctx['customer1']->id,
        'catalog_id' => $ctx['catalog1']->id,
        'catalog_batch_id' => $ctx['batch1']->id,
        'catalog_allocation_id' => $ctx['allocation1']->id,
        'quantity' => 3,
        'dispatched_at' => Carbon::parse('2026-11-13 05:09:00', 'UTC'),
    ]);

    $response = $this->actingAs($ctx['user'], 'api')
        ->getJson('/api/salesman/dispatch-report/'.$ctx['customer1']->id);

    $response->assertSuccessful()
        ->assertJsonPath('status', true)
        ->assertJsonPath('result.recent_dispatches.0.dispatched_at', '13 Nov 2026, 09:09 AM')
        ->assertJsonPath('result.recent_dispatches.0.dispatched_date', '13 Nov 2026')
        ->assertJsonPath('result.recent_dispatches.0.dispatched_time', '09:09 AM');
});

test('shop dispatch catalogs detail API returns catalog breakdown and recent dispatches', function () {
    $ctx = salesmanReportContext();

    CatalogDispatch::factory()->create([
        'salesman_id' => $ctx['salesman']->id,
        'customer_id' => $ctx['customer1']->id,
        'catalog_id' => $ctx['catalog1']->id,
        'catalog_batch_id' => $ctx['batch1']->id,
        'catalog_allocation_id' => $ctx['allocation1']->id,
        'quantity' => 15,
        'dispatched_at' => now()->subDays(3),
        'notes' => 'First batch dispatch',
    ]);

    OpeningStock::create([
        'code' => 'OP-002',
        'customer_id' => $ctx['customer1']->id,
        'catalog_id' => $ctx['catalog2']->id,
        'quantity' => 7,
        'added_by' => $ctx['user']->id,
    ]);

    CustomerCatalogReturn::create([
        'code' => 'RET-002',
        'customer_id' => $ctx['customer1']->id,
        'salesman_id' => $ctx['salesman']->id,
        'catalog_id' => $ctx['catalog1']->id,
        'catalog_allocation_id' => $ctx['allocation1']->id,
        'catalog_batch_id' => $ctx['batch1']->id,
        'quantity' => 3,
        'return_date' => now()->toDateString(),
        'created_by' => $ctx['user']->id,
    ]);

    // Test URL param /salesman/reports/dispatches/{customer}
    $response = $this->actingAs($ctx['user'], 'api')
        ->getJson('/api/salesman/reports/dispatches/'.$ctx['customer1']->id);

    $response->assertOk()
        ->assertJsonPath('status', true)
        ->assertJsonPath('result.customer.shop_name', 'Al Madina Mart')
        ->assertJsonPath('result.customer.total_catalogs_count', 19); // (15-3) + 7 = 19

    $catalogs = $response->json('result.catalogs');
    expect($catalogs)->toHaveCount(2);

    $cat1 = collect($catalogs)->firstWhere('catalog_id', $ctx['catalog1']->id);
    expect($cat1['count'])->toBe(12);
    expect($cat1['dispatched_quantity'])->toBe(15);
    expect($cat1['returned_quantity'])->toBe(3);

    $cat2 = collect($catalogs)->firstWhere('catalog_id', $ctx['catalog2']->id);
    expect($cat2['count'])->toBe(7);
    expect($cat2['opening_stock_quantity'])->toBe(7);

    // Recent dispatches
    $recent = $response->json('result.recent_dispatches');
    expect($recent)->toHaveCount(1);
    expect($recent[0]['catalog_name'])->toBe('Winter Catalog 2026');
    expect($recent[0]['quantity'])->toBe(15);

    // Test alias URL param /salesman/dispatch-report/{customer}
    $aliasResp1 = $this->actingAs($ctx['user'], 'api')
        ->getJson('/api/salesman/dispatch-report/'.$ctx['customer1']->id);
    $aliasResp1->assertOk()->assertJsonPath('result.customer.shop_name', 'Al Madina Mart');

    // Test query param /salesman/dispatch-report/details?customer_id=...
    $aliasResp2 = $this->actingAs($ctx['user'], 'api')
        ->getJson('/api/salesman/dispatch-report/details?customer_id='.$ctx['customer1']->id);
    $aliasResp2->assertOk()->assertJsonPath('result.customer.shop_name', 'Al Madina Mart');
});
