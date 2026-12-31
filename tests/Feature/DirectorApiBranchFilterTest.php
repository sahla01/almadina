<?php

use App\Models\Branch;
use App\Models\Catalog;
use App\Models\CatalogAllocation;
use App\Models\CatalogBatch;
use App\Models\CatalogDispatch;
use App\Models\Country;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Salesman;
use App\Models\User;
use App\Models\Visit;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    Artisan::call('passport:keys');
});

function createBranchFilterTestData(): array
{
    $country = Country::factory()->create();

    $branchA = Branch::factory()->create([
        'name' => 'Branch A',
        'country_id' => $country->id,
    ]);

    $branchB = Branch::factory()->create([
        'name' => 'Branch B',
        'country_id' => $country->id,
    ]);

    $director = User::factory()->director()->create([
        'country_id' => $country->id,
    ]);

    $director->branches()->sync([$branchA->id, $branchB->id]);

    $salesmanA = Salesman::factory()->create([
        'branch_id' => $branchA->id,
        'country_id' => $country->id,
    ]);

    $salesmanB = Salesman::factory()->create([
        'branch_id' => $branchB->id,
        'country_id' => $country->id,
    ]);

    $customerGroup = CustomerGroup::factory()->create();

    $customerA = Customer::factory()->create([
        'branch_id' => $branchA->id,
        'country_id' => $country->id,
        'salesman_id' => $salesmanA->id,
        'customer_group_id' => $customerGroup->id,
    ]);

    $customerB = Customer::factory()->create([
        'branch_id' => $branchB->id,
        'country_id' => $country->id,
        'salesman_id' => $salesmanB->id,
        'customer_group_id' => $customerGroup->id,
    ]);

    $catalog = Catalog::factory()->create([
        'name' => 'Test Catalog',
        'code' => 'TEST-001',
    ]);

    $batchA = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branchA->id,
        'available_stock' => 100,
        'allocated_stock' => 20,
    ]);

    $batchB = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branchB->id,
        'available_stock' => 200,
        'allocated_stock' => 50,
    ]);

    $today = Carbon::today();

    $visitA = Visit::factory()->create([
        'salesman_id' => $salesmanA->id,
        'customer_id' => $customerA->id,
        'visit_date' => $today->copy()->setTime(10, 0),
    ]);

    $visitB = Visit::factory()->create([
        'salesman_id' => $salesmanB->id,
        'customer_id' => $customerB->id,
        'visit_date' => $today->copy()->setTime(11, 0),
    ]);

    $dispatchA = CatalogDispatch::factory()->create([
        'visit_id' => $visitA->id,
        'salesman_id' => $salesmanA->id,
        'customer_id' => $customerA->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batchA->id,
        'quantity' => 10,
        'dispatched_at' => $today->copy()->setTime(10, 15),
    ]);

    $dispatchB = CatalogDispatch::factory()->create([
        'visit_id' => $visitB->id,
        'salesman_id' => $salesmanB->id,
        'customer_id' => $customerB->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batchB->id,
        'quantity' => 25,
        'dispatched_at' => $today->copy()->setTime(11, 15),
    ]);

    CatalogAllocation::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batchA->id,
        'salesman_id' => $salesmanA->id,
        'quantity' => 20,
        'consumed_quantity' => 10,
    ]);

    CatalogAllocation::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batchB->id,
        'salesman_id' => $salesmanB->id,
        'quantity' => 50,
        'consumed_quantity' => 25,
    ]);

    return compact(
        'country',
        'director',
        'branchA',
        'branchB',
        'salesmanA',
        'salesmanB',
        'customerA',
        'customerB',
        'catalog',
        'batchA',
        'batchB',
        'visitA',
        'visitB',
        'dispatchA',
        'dispatchB'
    );
}

test('director current stock endpoint filters strictly by branch_id or returns all branches when omitted', function () {
    $data = createBranchFilterTestData();
    Passport::actingAs($data['director'], ['*']);

    // Filter Branch A: available 100 - dispatched 10 = 90
    $responseA = $this->getJson("/api/director/current-stock?branch_id={$data['branchA']->id}");
    $responseA->assertOk();
    expect($responseA->json('result.total_current_stock'))->toBe(90);

    // Filter Branch B: available 200 - dispatched 25 = 175
    $responseB = $this->getJson("/api/director/current-stock?branch_id={$data['branchB']->id}");
    $responseB->assertOk();
    expect($responseB->json('result.total_current_stock'))->toBe(175);

    // All branches (no branch_id): 90 + 175 = 265
    $responseAll = $this->getJson('/api/director/current-stock');
    $responseAll->assertOk();
    expect($responseAll->json('result.total_current_stock'))->toBe(265);

    // With branch_id=null or branch_id=all as string
    $responseNull = $this->getJson('/api/director/current-stock?branch_id=null');
    $responseNull->assertOk();
    expect($responseNull->json('result.total_current_stock'))->toBe(265);
});

test('director godown stock endpoint filters strictly by branch_id or returns all branches when omitted', function () {
    $data = createBranchFilterTestData();
    Passport::actingAs($data['director'], ['*']);

    // Branch A godown: 100 - 20 = 80
    $responseA = $this->getJson("/api/director/godown-stock?branch_id={$data['branchA']->id}");
    $responseA->assertOk();
    expect($responseA->json('result.total_godown_stock'))->toBe(80);

    // Branch B godown: 200 - 50 = 150
    $responseB = $this->getJson("/api/director/godown-stock?branch_id={$data['branchB']->id}");
    $responseB->assertOk();
    expect($responseB->json('result.total_godown_stock'))->toBe(150);

    // All branches: 80 + 150 = 230
    $responseAll = $this->getJson('/api/director/godown-stock');
    $responseAll->assertOk();
    expect($responseAll->json('result.total_godown_stock'))->toBe(230);
});

test('director customer visits endpoint filters by branch_id and handles all branches', function () {
    $data = createBranchFilterTestData();

    $directDispatchSalesman = Salesman::factory()->create([
        'branch_id' => $data['branchA']->id,
        'country_id' => $data['country']->id,
    ]);

    $directDispatchCustomer = Customer::factory()->create([
        'branch_id' => $data['branchA']->id,
        'country_id' => $data['country']->id,
        'salesman_id' => $directDispatchSalesman->id,
    ]);

    CatalogDispatch::factory()->create([
        'visit_id' => null,
        'salesman_id' => $directDispatchSalesman->id,
        'customer_id' => $directDispatchCustomer->id,
        'catalog_id' => $data['catalog']->id,
        'catalog_batch_id' => $data['batchA']->id,
        'dispatched_at' => Carbon::today()->setTime(12, 0),
    ]);
    Visit::factory()->create([
        'salesman_id' => $directDispatchSalesman->id,
        'customer_id' => $directDispatchCustomer->id,
        'visit_date' => Carbon::today()->setTime(13, 0),
    ]);
    Visit::factory()->create([
        'salesman_id' => $directDispatchSalesman->id,
        'customer_id' => $directDispatchCustomer->id,
        'visit_date' => Carbon::today()->setTime(14, 0),
    ]);
    $secondDirectDispatchCustomer = Customer::factory()->create([
        'branch_id' => $data['branchA']->id,
        'country_id' => $data['country']->id,
        'salesman_id' => $directDispatchSalesman->id,
    ]);
    CatalogDispatch::factory()->create([
        'visit_id' => null,
        'salesman_id' => $directDispatchSalesman->id,
        'customer_id' => $secondDirectDispatchCustomer->id,
        'catalog_id' => $data['catalog']->id,
        'catalog_batch_id' => $data['batchA']->id,
        'dispatched_at' => Carbon::today()->setTime(15, 0),
    ]);

    Passport::actingAs($data['director'], ['*']);

    // Branch A visits
    $responseA = $this->getJson("/api/director/customer-visits?branch_id={$data['branchA']->id}");
    $responseA->assertOk();
    expect($responseA->json('result.total_visits'))->toBe(3);
    expect($responseA->json('result.salesmen.0.salesman_id'))->toBe($data['salesmanA']->id);
    expect($responseA->json('result.salesmen_in_field'))->toBe(2);

    $directDispatchSalesmanRow = collect($responseA->json('result.salesmen'))
        ->firstWhere('salesman_id', $directDispatchSalesman->id);

    expect($directDispatchSalesmanRow)->toMatchArray([
        'salesman_id' => $directDispatchSalesman->id,
        'customer_visits' => 2,
        'orders_count' => 2,
    ]);

    // Branch B visits
    $responseB = $this->getJson("/api/director/customer-visits?branch_id={$data['branchB']->id}");
    $responseB->assertOk();
    expect($responseB->json('result.total_visits'))->toBe(1);
    expect($responseB->json('result.salesmen.0.salesman_id'))->toBe($data['salesmanB']->id);
    expect($responseB->json('result.salesmen_in_field'))->toBe(1);

    // All branches
    $responseAll = $this->getJson('/api/director/customer-visits');
    $responseAll->assertOk();
    expect($responseAll->json('result.total_visits'))->toBe(4);
    expect($responseAll->json('result.salesmen_in_field'))->toBe(3);
});

test('director customer visit timeline endpoint filters correctly and denies mismatched branch', function () {
    $data = createBranchFilterTestData();
    Passport::actingAs($data['director'], ['*']);

    // Salesman A with branch A matches
    $responseOk = $this->getJson("/api/director/customer-visit-timeline/{$data['salesmanA']->id}?branch_id={$data['branchA']->id}");
    $responseOk->assertOk();
    expect($responseOk->json('status'))->toBeTrue();
    expect($responseOk->json('result.total_visits'))->toBe(1);

    // Salesman A with branch B returns status false (access denied / not in branch)
    $responseMismatch = $this->getJson("/api/director/customer-visit-timeline/{$data['salesmanA']->id}?branch_id={$data['branchB']->id}");
    $responseMismatch->assertOk();
    expect($responseMismatch->json('status'))->toBeFalse();

    // Salesman A with branch_id omitted or null
    $responseAll = $this->getJson("/api/director/customer-visit-timeline/{$data['salesmanA']->id}");
    $responseAll->assertOk();
    expect($responseAll->json('status'))->toBeTrue();
    expect($responseAll->json('result.total_visits'))->toBe(1);
});

test('director customer visit timeline includes unique customers from visits and dispatches', function () {
    $data = createBranchFilterTestData();
    $date = Carbon::parse('2025-05-15 09:00:00');
    $this->travelTo($date);

    $data['visitA']->update([
        'visit_date' => $date->copy()->setTime(10, 0),
        'latitude' => 12.34,
        'longitude' => 56.78,
    ]);

    $data['dispatchA']->update([
        'dispatched_at' => $date->copy()->setTime(10, 5),
        'latitude' => 90,
        'longitude' => 91,
    ]);

    Visit::factory()->create([
        'salesman_id' => $data['salesmanA']->id,
        'customer_id' => $data['customerA']->id,
        'visit_date' => $date->copy()->setTime(11, 0),
    ]);

    CatalogDispatch::factory()->create([
        'visit_id' => $data['visitA']->id,
        'salesman_id' => $data['salesmanA']->id,
        'customer_id' => $data['customerA']->id,
        'catalog_id' => $data['catalog']->id,
        'catalog_batch_id' => $data['batchA']->id,
        'dispatched_at' => $date->copy()->setTime(10, 15),
        'latitude' => 90,
        'longitude' => 91,
    ]);

    CatalogDispatch::factory()->create([
        'visit_id' => $data['visitA']->id,
        'salesman_id' => $data['salesmanA']->id,
        'customer_id' => $data['customerA']->id,
        'catalog_id' => $data['catalog']->id,
        'catalog_batch_id' => $data['batchA']->id,
        'dispatched_at' => $date->copy()->addDay()->setTime(10, 15),
    ]);

    $dispatchOnlyCustomer = Customer::factory()->create([
        'branch_id' => $data['branchA']->id,
        'country_id' => $data['country']->id,
        'salesman_id' => $data['salesmanA']->id,
        'customer_group_id' => $data['customerA']->customer_group_id,
    ]);

    CatalogDispatch::factory()->create([
        'visit_id' => null,
        'salesman_id' => $data['salesmanA']->id,
        'customer_id' => $dispatchOnlyCustomer->id,
        'catalog_id' => $data['catalog']->id,
        'catalog_batch_id' => $data['batchA']->id,
        'dispatched_at' => $date->copy()->setTime(12, 30),
        'latitude' => 20,
        'longitude' => 30,
    ]);

    Passport::actingAs($data['director'], ['*']);

    $response = $this->getJson(
        "/api/director/customer-visit-timeline/{$data['salesmanA']->id}?date={$date->toDateString()}"
    );

    $response->assertOk();
    expect($response->json('result.total_visits'))->toBe(2);

    $timeline = collect($response->json('result.timeline'))->keyBy('customer_id');
    $visitEntry = $timeline->get($data['customerA']->id);
    $dispatchOnlyEntry = $timeline->get($dispatchOnlyCustomer->id);

    expect($timeline)->toHaveCount(2);
    expect($visitEntry['visit_id'])->toBe($data['visitA']->id);
    expect($visitEntry['visit_date'])->toBe('2025-05-15 10:00:00');
    expect((float) $visitEntry['latitude'])->toBe(12.34);
    expect((float) $visitEntry['longitude'])->toBe(56.78);
    expect($visitEntry['dispatches_count'])->toBe(2);
    expect($dispatchOnlyEntry['visit_id'])->toBeNull();
    expect($dispatchOnlyEntry['visit_date'])->toBe('2025-05-15 12:30:00');
    expect((float) $dispatchOnlyEntry['latitude'])->toBe(20.0);
    expect((float) $dispatchOnlyEntry['longitude'])->toBe(30.0);
    expect($dispatchOnlyEntry['dispatches_count'])->toBe(1);
});

test('director today dispatches and salesman dispatches endpoints filter by branch_id', function () {
    $data = createBranchFilterTestData();
    Passport::actingAs($data['director'], ['*']);

    // Today dispatches for branch A
    $responseA = $this->getJson("/api/director/today-dispatches?branch_id={$data['branchA']->id}");
    $responseA->assertOk();
    expect($responseA->json('result.summary.total_catalogs'))->toBe(10);
    expect($responseA->json('result.summary.total_salesmen'))->toBe(1);

    // Today dispatches for branch B
    $responseB = $this->getJson("/api/director/today-dispatches?branch_id={$data['branchB']->id}");
    $responseB->assertOk();
    expect($responseB->json('result.summary.total_catalogs'))->toBe(25);
    expect($responseB->json('result.summary.total_salesmen'))->toBe(1);

    // Today dispatches all
    $responseAll = $this->getJson('/api/director/today-dispatches');
    $responseAll->assertOk();
    expect($responseAll->json('result.summary.total_catalogs'))->toBe(35);

    // Salesman dispatches with matching branch
    $resSalesmanOk = $this->getJson("/api/director/today-dispatches/{$data['salesmanA']->id}?branch_id={$data['branchA']->id}");
    $resSalesmanOk->assertOk();

    // Salesman dispatches with mismatching branch -> 403
    $resSalesmanErr = $this->getJson("/api/director/today-dispatches/{$data['salesmanA']->id}?branch_id={$data['branchB']->id}");
    $resSalesmanErr->assertForbidden();
});

test('director visit analysis and not visited endpoints filter by branch_id', function () {
    $data = createBranchFilterTestData();
    Passport::actingAs($data['director'], ['*']);

    // Visit analysis branch A
    $responseA = $this->getJson("/api/director/visit-analysis?branch_id={$data['branchA']->id}&period=today");
    $responseA->assertOk();
    expect($responseA->json('result.summary.total_visits'))->toBe(1);
    expect($responseA->json('result.summary.catalogs'))->toBe(10);

    // Visit analysis branch B
    $responseB = $this->getJson("/api/director/visit-analysis?branch_id={$data['branchB']->id}&period=today");
    $responseB->assertOk();
    expect($responseB->json('result.summary.total_visits'))->toBe(1);
    expect($responseB->json('result.summary.catalogs'))->toBe(25);

    // Visit analysis all
    $responseAll = $this->getJson('/api/director/visit-analysis?period=today');
    $responseAll->assertOk();
    expect($responseAll->json('result.summary.total_visits'))->toBe(2);
    expect($responseAll->json('result.summary.catalogs'))->toBe(35);
    expect($responseAll->json('result.salesmen'))->toHaveCount(2);
});

test('director visit analysis endpoint filters by salesman_id and handles branch scoping', function () {
    $data = createBranchFilterTestData();
    Passport::actingAs($data['director'], ['*']);

    // Filter by salesman A without branch_id
    $responseSalesmanA = $this->getJson("/api/director/visit-analysis?period=today&salesman_id={$data['salesmanA']->id}");
    $responseSalesmanA->assertOk();
    expect($responseSalesmanA->json('result.summary.total_visits'))->toBe(1);
    expect($responseSalesmanA->json('result.summary.catalogs'))->toBe(10);
    expect($responseSalesmanA->json('result.selected_salesman_id'))->toBe($data['salesmanA']->id);

    // Filter by salesman B with matching branch_id
    $responseSalesmanB = $this->getJson("/api/director/visit-analysis?period=today&branch_id={$data['branchB']->id}&salesman_id={$data['salesmanB']->id}");
    $responseSalesmanB->assertOk();
    expect($responseSalesmanB->json('result.summary.total_visits'))->toBe(1);
    expect($responseSalesmanB->json('result.summary.catalogs'))->toBe(25);
    expect($responseSalesmanB->json('result.selected_branch_id'))->toBe($data['branchB']->id);
    expect($responseSalesmanB->json('result.selected_salesman_id'))->toBe($data['salesmanB']->id);

    // Salesman A with branch B (accessible salesman and branch, but no data for this pair) -> 200 with 0 data
    $responseMismatch = $this->getJson("/api/director/visit-analysis?period=today&branch_id={$data['branchB']->id}&salesman_id={$data['salesmanA']->id}");
    $responseMismatch->assertOk();
    expect($responseMismatch->json('result.summary.total_visits'))->toBe(0);
    expect($responseMismatch->json('result.summary.catalogs'))->toBe(0);
    expect($responseMismatch->json('result.selected_branch_id'))->toBe($data['branchB']->id);
    expect($responseMismatch->json('result.selected_salesman_id'))->toBe($data['salesmanA']->id);

    // Salesman from completely unassigned branch -> 403
    $branchC = Branch::factory()->create(['country_id' => $data['country']->id]);
    $salesmanC = Salesman::factory()->create([
        'branch_id' => $branchC->id,
        'country_id' => $data['country']->id,
    ]);
    $responseUnauthorized = $this->getJson("/api/director/visit-analysis?period=today&salesman_id={$salesmanC->id}");
    $responseUnauthorized->assertForbidden();

    // Not visited endpoint with salesman filter
    $resNotVisitedA = $this->getJson("/api/director/visit-analysis/not-visited?salesman_id={$data['salesmanA']->id}");
    $resNotVisitedA->assertOk();
    expect($resNotVisitedA->json('result.selected_salesman_id'))->toBe($data['salesmanA']->id);

    // Not visited endpoint mismatch -> 200 with 0 count
    $resNotVisitedMismatch = $this->getJson("/api/director/visit-analysis/not-visited?branch_id={$data['branchB']->id}&salesman_id={$data['salesmanA']->id}");
    $resNotVisitedMismatch->assertOk();
    expect($resNotVisitedMismatch->json('result.total'))->toBe(0);
    expect($resNotVisitedMismatch->json('result.customers'))->toBeEmpty();

    // Not visited endpoint unauthorized salesman -> 403
    $resNotVisitedUnauthorized = $this->getJson("/api/director/visit-analysis/not-visited?salesman_id={$salesmanC->id}");
    $resNotVisitedUnauthorized->assertForbidden();
});

test('director catalog dispatch dashboard endpoint filters by branch_id', function () {
    $data = createBranchFilterTestData();
    Passport::actingAs($data['director'], ['*']);

    // Branch A
    $responseA = $this->getJson("/api/director/catalog-dispatch?branch_id={$data['branchA']->id}&period=today");
    $responseA->assertOk();
    expect($responseA->json('result.summary.catalogs_sent'))->toBe(10);
    expect($responseA->json('result.summary.total_dispatches'))->toBe(1);
    expect($responseA->json('result.selected_branch_id'))->toBe($data['branchA']->id);
    expect($responseA->json('result.salesmen'))->toHaveCount(1);
    expect($responseA->json('result.salesmen.0.id'))->toBe($data['salesmanA']->id);

    // Branch B
    $responseB = $this->getJson("/api/director/catalog-dispatch?branch_id={$data['branchB']->id}&period=today");
    $responseB->assertOk();
    expect($responseB->json('result.summary.catalogs_sent'))->toBe(25);
    expect($responseB->json('result.summary.total_dispatches'))->toBe(1);
    expect($responseB->json('result.selected_branch_id'))->toBe($data['branchB']->id);
    expect($responseB->json('result.salesmen'))->toHaveCount(1);
    expect($responseB->json('result.salesmen.0.id'))->toBe($data['salesmanB']->id);

    // All branches
    $responseAll = $this->getJson('/api/director/catalog-dispatch?period=today');
    $responseAll->assertOk();
    expect($responseAll->json('result.summary.catalogs_sent'))->toBe(35);
    expect($responseAll->json('result.summary.total_dispatches'))->toBe(2);
    expect($responseAll->json('result.salesmen'))->toHaveCount(2);
});

test('director catalog dispatch dashboard endpoint filters by salesman_id and handles branch scoping', function () {
    $data = createBranchFilterTestData();
    Passport::actingAs($data['director'], ['*']);

    // Filter by salesman A without branch_id
    $responseSalesmanA = $this->getJson("/api/director/catalog-dispatch?period=today&salesman_id={$data['salesmanA']->id}");
    $responseSalesmanA->assertOk();
    expect($responseSalesmanA->json('result.summary.catalogs_sent'))->toBe(10);
    expect($responseSalesmanA->json('result.summary.total_dispatches'))->toBe(1);
    expect($responseSalesmanA->json('result.selected_salesman_id'))->toBe($data['salesmanA']->id);

    // Filter by salesman B with matching branch_id
    $responseSalesmanB = $this->getJson("/api/director/catalog-dispatch?period=today&branch_id={$data['branchB']->id}&salesman_id={$data['salesmanB']->id}");
    $responseSalesmanB->assertOk();
    expect($responseSalesmanB->json('result.summary.catalogs_sent'))->toBe(25);
    expect($responseSalesmanB->json('result.summary.total_dispatches'))->toBe(1);
    expect($responseSalesmanB->json('result.selected_branch_id'))->toBe($data['branchB']->id);
    expect($responseSalesmanB->json('result.selected_salesman_id'))->toBe($data['salesmanB']->id);

    // Salesman A with branch B (accessible salesman and branch, but no data for this pair) -> 200 with 0 data
    $responseMismatch = $this->getJson("/api/director/catalog-dispatch?period=today&branch_id={$data['branchB']->id}&salesman_id={$data['salesmanA']->id}");
    $responseMismatch->assertOk();
    expect($responseMismatch->json('result.summary.catalogs_sent'))->toBe(0);
    expect($responseMismatch->json('result.summary.total_dispatches'))->toBe(0);
    expect($responseMismatch->json('result.selected_branch_id'))->toBe($data['branchB']->id);
    expect($responseMismatch->json('result.selected_salesman_id'))->toBe($data['salesmanA']->id);

    // Salesman from completely unassigned branch -> 403
    $branchC = Branch::factory()->create(['country_id' => $data['country']->id]);
    $salesmanC = Salesman::factory()->create([
        'branch_id' => $branchC->id,
        'country_id' => $data['country']->id,
    ]);
    $responseUnauthorized = $this->getJson("/api/director/catalog-dispatch?period=today&salesman_id={$salesmanC->id}");
    $responseUnauthorized->assertForbidden();
});
