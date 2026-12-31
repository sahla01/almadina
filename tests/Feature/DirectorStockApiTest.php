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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;

uses(RefreshDatabase::class);

beforeEach(function () {
    Artisan::call('passport:keys');
});

function createDirectorStockTestData(): array
{
    $country = Country::factory()->create();
    $otherCountry = Country::factory()->create();

    $branch = Branch::factory()->create([
        'name' => 'Riyadh Branch',
        'country_id' => $country->id,
    ]);
    $otherBranch = Branch::factory()->create([
        'name' => 'Dubai Branch',
        'country_id' => $otherCountry->id,
    ]);

    $director = User::factory()->director()->create([
        'country_id' => $country->id,
    ]);

    $salesman = Salesman::factory()->create([
        'branch_id' => $branch->id,
        'country_id' => $country->id,
    ]);

    $customerGroup = CustomerGroup::factory()->create();

    $customer = Customer::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'customer_group_id' => $customerGroup->id,
    ]);

    // Catalog 1: "CAT - 249"
    $catalog1 = Catalog::factory()->create([
        'name' => 'CAT - 249',
        'code' => 'CAT-00249',
    ]);

    // Batch 1 for Catalog 1: 500 available, 100 allocated
    $batch1 = CatalogBatch::factory()->create([
        'catalog_id' => $catalog1->id,
        'branch_id' => $branch->id,
        'batch_number' => 'B-001',
        'available_stock' => 500,
        'allocated_stock' => 100,
    ]);

    // Dispatch 1 for Batch 1: 100 dispatched
    CatalogDispatch::factory()->create([
        'catalog_id' => $catalog1->id,
        'catalog_batch_id' => $batch1->id,
        'salesman_id' => $salesman->id,
        'customer_id' => $customer->id,
        'quantity' => 100,
    ]);

    CatalogAllocation::factory()->create([
        'catalog_id' => $catalog1->id,
        'catalog_batch_id' => $batch1->id,
        'salesman_id' => $salesman->id,
        'quantity' => 100,
        'consumed_quantity' => 100,
    ]);

    // Catalog 2: "CAT - 241"
    $catalog2 = Catalog::factory()->create([
        'name' => 'CAT - 241',
        'code' => 'CAT-00241',
    ]);

    // Batch 2 for Catalog 2: 200 available, 50 allocated, 0 dispatched
    $batch2 = CatalogBatch::factory()->create([
        'catalog_id' => $catalog2->id,
        'branch_id' => $branch->id,
        'batch_number' => 'B-002',
        'available_stock' => 200,
        'allocated_stock' => 50,
    ]);

    CatalogAllocation::factory()->create([
        'catalog_id' => $catalog2->id,
        'catalog_batch_id' => $batch2->id,
        'salesman_id' => $salesman->id,
        'quantity' => 50,
    ]);

    // Other branch batch (in other country, should not be included for this director)
    CatalogBatch::factory()->create([
        'catalog_id' => $catalog1->id,
        'branch_id' => $otherBranch->id,
        'batch_number' => 'B-999',
        'available_stock' => 1000,
        'allocated_stock' => 200,
    ]);

    return compact('country', 'branch', 'otherBranch', 'director', 'catalog1', 'catalog2', 'batch1', 'batch2');
}

test('non-directors cannot access director stock endpoints', function () {
    $user = User::factory()->create(['role' => 'Salesman']);

    $this->actingAs($user, 'api')
        ->getJson('/api/director/current-stock')
        ->assertForbidden();

    $this->actingAs($user, 'api')
        ->getJson('/api/director/godown-stock')
        ->assertForbidden();
});

test('director can fetch current stock listing with correct calculations', function () {
    $data = createDirectorStockTestData();

    $response = $this->actingAs($data['director'], 'api')
        ->getJson('/api/director/current-stock')
        ->assertSuccessful()
        ->assertJsonPath('status', true)
        ->assertJsonPath('result.title', 'Current Stock');

    // Total stock in director branch = (500 - 100 dispatched) + (200 - 0 dispatched) = 400 + 200 = 600
    $response->assertJsonPath('result.total_current_stock', 600)
        ->assertJsonPath('result.subtitle', '600 Catalogs');

    // Check catalog 1: current stock = 500 - 100 = 400, percentage = (400/500)*100 = 80%
    $response->assertJsonFragment([
        'catalog_id' => $data['catalog1']->id,
        'catalog_code' => 'CAT-00249',
        'current_stock' => 400,
        'total_stock' => 500,
        'dispatched_stock' => 100,
        'percentage' => 80.0,
        'formatted_stock' => '400 Catalogs',
    ]);

    // Check catalog 2: current stock = 200 - 0 = 200, percentage = (200/200)*100 = 100%
    $response->assertJsonFragment([
        'catalog_id' => $data['catalog2']->id,
        'catalog_code' => 'CAT-00241',
        'current_stock' => 200,
        'total_stock' => 200,
        'dispatched_stock' => 0,
        'percentage' => 100.0,
        'formatted_stock' => '200 Catalogs',
    ]);
});

test('director can fetch godown stock listing with correct calculations', function () {
    $data = createDirectorStockTestData();

    $response = $this->actingAs($data['director'], 'api')
        ->getJson('/api/director/godown-stock')
        ->assertSuccessful()
        ->assertJsonPath('status', true)
        ->assertJsonPath('result.title', 'Godown Stock');

    // Godown stock in director branch = (500 - 100 allocated) + (200 - 50 allocated) = 400 + 150 = 550
    $response->assertJsonPath('result.total_godown_stock', 550)
        ->assertJsonPath('result.subtitle', '550 Catalogs');

    // Check catalog 1: godown stock = 500 - 100 = 400
    $response->assertJsonFragment([
        'catalog_id' => $data['catalog1']->id,
        'catalog_code' => 'CAT-00249',
        'godown_stock' => 400,
        'total_stock' => 500,
        'allocated_stock' => 100,
        'formatted_stock' => '400 Catalogs',
    ]);

    // Check catalog 2: godown stock = 200 - 50 = 150
    $response->assertJsonFragment([
        'catalog_id' => $data['catalog2']->id,
        'catalog_code' => 'CAT-00241',
        'godown_stock' => 150,
        'total_stock' => 200,
        'allocated_stock' => 50,
        'formatted_stock' => '150 Catalogs',
    ]);
});

test('director stock search filters by catalog code and catalog name', function () {
    $data = createDirectorStockTestData();

    // Search by "CAT-00249"
    $response = $this->actingAs($data['director'], 'api')
        ->getJson('/api/director/current-stock?search=CAT-00249')
        ->assertSuccessful();

    $items = $response->json('result.items');
    expect($items)->toHaveCount(1);
    expect($items[0]['catalog_code'])->toBe('CAT-00249');

    // Search by "CAT-00241"
    $response2 = $this->actingAs($data['director'], 'api')
        ->getJson('/api/director/godown-stock?search=CAT-00241')
        ->assertSuccessful();

    $items2 = $response2->json('result.items');
    expect($items2)->toHaveCount(1);
    expect($items2[0]['catalog_code'])->toBe('CAT-00241');
});
