<?php

use App\Models\Branch;
use App\Models\Catalog;
use App\Models\CatalogBatch;
use App\Models\Country;
use App\Models\Customer;
use App\Models\CustomerCatalogDamage;
use App\Models\CustomerCatalogReturn;
use App\Models\CustomerGroup;
use App\Models\OpeningStock;
use App\Models\Salesman;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function directorCountryScopeData(): array
{
    $assignedCountry = Country::factory()->create(['name' => 'Assigned Country']);
    $otherCountry = Country::factory()->create(['name' => 'Other Country']);
    $assignedBranch = Branch::factory()->create(['country_id' => $assignedCountry->id]);
    $otherBranch = Branch::factory()->create(['country_id' => $otherCountry->id]);
    $group = CustomerGroup::factory()->create();
    $assignedSalesman = Salesman::factory()->create([
        'country_id' => $assignedCountry->id,
        'branch_id' => $assignedBranch->id,
    ]);
    $otherSalesman = Salesman::factory()->create([
        'country_id' => $otherCountry->id,
        'branch_id' => $otherBranch->id,
    ]);
    $assignedCustomer = Customer::factory()->create([
        'country_id' => $assignedCountry->id,
        'branch_id' => $assignedBranch->id,
        'salesman_id' => $assignedSalesman->id,
        'customer_group_id' => $group->id,
    ]);
    $otherCustomer = Customer::factory()->create([
        'country_id' => $otherCountry->id,
        'branch_id' => $otherBranch->id,
        'salesman_id' => $otherSalesman->id,
        'customer_group_id' => $group->id,
    ]);
    $catalog = Catalog::factory()->create();

    CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $assignedBranch->id,
        'available_stock' => 20,
    ]);
    CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $otherBranch->id,
        'available_stock' => 40,
    ]);

    $director = User::factory()->director()->create([
        'country_id' => $assignedCountry->id,
    ]);

    return compact(
        'assignedCountry',
        'otherCountry',
        'assignedBranch',
        'otherBranch',
        'assignedSalesman',
        'otherSalesman',
        'assignedCustomer',
        'otherCustomer',
        'director',
    );
}

test('director lists and summaries are limited to the assigned country', function () {
    [
        'assignedCountry' => $assignedCountry,
        'otherCountry' => $otherCountry,
        'assignedBranch' => $assignedBranch,
        'otherBranch' => $otherBranch,
        'assignedSalesman' => $assignedSalesman,
        'assignedCustomer' => $assignedCustomer,
        'director' => $director,
    ] = directorCountryScopeData();

    $this->actingAs($director, 'api')
        ->getJson('/api/salesman-list?country_id='.$otherCountry->id)
        ->assertSuccessful()
        ->assertJsonPath('result.summary.total_salesmen', 1)
        ->assertJsonCount(1, 'result.countries')
        ->assertJsonPath('result.countries.0.id', $assignedCountry->id)
        ->assertJsonPath('result.salesmen.0.salesman_id', $assignedSalesman->id);

    $this->actingAs($director, 'api')
        ->getJson('/api/branches')
        ->assertSuccessful()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $assignedBranch->id);

    $this->actingAs($director, 'api')
        ->getJson('/api/director/customers?period=year&branch_id='.$otherBranch->id)
        ->assertSuccessful()
        ->assertJsonPath('result.total', 0)
        ->assertJsonCount(1, 'result.branches')
        ->assertJsonPath('result.branches.0.id', $assignedBranch->id);

    $this->actingAs($director, 'api')
        ->getJson('/api/director/customers?period=year')
        ->assertSuccessful()
        ->assertJsonPath('result.customers.0.customer_id', $assignedCustomer->id);

    $this->actingAs($director, 'api')
        ->getJson('/api/director/top-salesmen?country_id='.$otherCountry->id)
        ->assertSuccessful()
        ->assertJsonPath('result.0.salesman_id', $assignedSalesman->id)
        ->assertJsonPath('result.0.country_id', $assignedCountry->id);

    $this->actingAs($director, 'api')
        ->getJson('/api/director/stock-summary')
        ->assertSuccessful()
        ->assertJsonPath('result.total_stock', 20)
        ->assertJsonCount(1, 'result.branches')
        ->assertJsonPath('result.branches.0.country_id', $assignedCountry->id);

    $this->actingAs($director, 'api')
        ->getJson('/api/director/dashboard')
        ->assertSuccessful()
        ->assertJsonPath('result.business_snapshot.customers', 1)
        ->assertJsonCount(1, 'result.country_performance')
        ->assertJsonPath('result.country_performance.0.country_id', $assignedCountry->id)
        ->assertJsonCount(1, 'result.top_salesmen');
});

test('director customer details show opening stock remaining after customer returns', function () {
    $country = Country::factory()->create();
    $branch = Branch::factory()->create(['country_id' => $country->id]);
    $group = CustomerGroup::factory()->create();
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
    $director = User::factory()->director()->create(['country_id' => $country->id]);

    OpeningStock::query()->create([
        'code' => 'OPENING-DETAIL-001',
        'catalog_id' => $catalog->id,
        'customer_id' => $customer->id,
        'quantity' => 10,
        'added_by' => $director->id,
        'added_at' => now(),
    ]);
    CustomerCatalogReturn::query()->create([
        'code' => 'OPENING-RETURN-001',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'quantity' => 4,
        'returned_at' => now(),
    ]);
    CustomerCatalogDamage::query()->create([
        'code' => 'OPENING-DAMAGE-001',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'type' => 'lost',
        'quantity' => 1,
        'status' => 'reported',
        'reported_at' => now(),
    ]);

    $this->actingAs($director, 'api')
        ->getJson('/api/director/customer-details/'.$customer->id)
        ->assertSuccessful()
        ->assertJsonPath('result.customer.opening_stocks.0.quantity', 5)
        ->assertJsonPath('result.customer.opening_stocks.0.opening_stock_quantity', 10)
        ->assertJsonPath('result.customer.opening_stocks.0.returned_quantity', 4)
        ->assertJsonPath('result.customer.opening_stocks.0.damaged_quantity', 1);
});

test('director cannot access records from another country', function () {
    [
        'otherBranch' => $otherBranch,
        'otherSalesman' => $otherSalesman,
        'otherCustomer' => $otherCustomer,
        'director' => $director,
    ] = directorCountryScopeData();

    $this->actingAs($director, 'api')
        ->getJson('/api/branch-stock-detail/'.$otherBranch->id)
        ->assertNotFound();

    $this->actingAs($director, 'api')
        ->getJson('/api/branch-stock-detail/'.$otherBranch->id.'/view-all?type=categories')
        ->assertNotFound();

    $this->actingAs($director, 'api')
        ->getJson('/api/director/customer-details/'.$otherCustomer->id)
        ->assertNotFound();

    $this->actingAs($director, 'api')
        ->getJson('/api/director/customer-history/'.$otherCustomer->id)
        ->assertNotFound();

    $this->actingAs($director, 'api')
        ->getJson('/api/salesman-details/'.$otherSalesman->id)
        ->assertSuccessful()
        ->assertJsonPath('status', false);
});

test('director endpoints allow the all-countries assignment', function () {
    $director = User::factory()->director()->create();

    $this->actingAs($director, 'api')
        ->getJson('/api/director/dashboard')
        ->assertSuccessful()
        ->assertJsonPath('status', true);
});

test('director endpoints reject users without the director role', function () {
    $user = User::factory()->create();

    $this->actingAs($user, 'api')
        ->getJson('/api/director/dashboard')
        ->assertForbidden()
        ->assertJsonPath('message', 'This endpoint is only available to directors.');
});
