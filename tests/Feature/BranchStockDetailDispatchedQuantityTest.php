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

test('branch stock detail and branch stock view all include opening stock in dispatched stock calculation', function () {
    RolesBootstrap::ensureSeeded();

    $branch = Branch::factory()->create(['is_active' => true]);
    $director = User::factory()->director()->create([
        'is_active' => true,
        'branch_id' => $branch->id,
    ]);
    $director->branches()->sync([$branch->id]);

    $salesmanUser = User::factory()->create([
        'is_active' => true,
        'branch_id' => $branch->id,
    ]);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'branch_id' => $branch->id,
    ]);

    $customerGroup = CustomerGroup::factory()->create();
    $customer = Customer::factory()->create([
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'customer_group_id' => $customerGroup->id,
    ]);

    $catalog = Catalog::factory()->create();
    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'available_stock' => 50,
        'allocated_stock' => 20,
    ]);

    $visit = Visit::factory()->create([
        'salesman_id' => $salesman->id,
        'customer_id' => $customer->id,
        'visit_date' => now()->subDays(2),
        'visit_type' => 'distribution',
    ]);

    // 1. Regular dispatch: 6
    CatalogDispatch::factory()->create([
        'visit_id' => $visit->id,
        'salesman_id' => $salesman->id,
        'customer_id' => $customer->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'quantity' => 6,
        'dispatched_at' => now()->subDays(2),
    ]);

    // 2. Opening stock: 4
    OpeningStock::query()->create([
        'code' => 'OS-BRTEST1',
        'catalog_id' => $catalog->id,
        'customer_id' => $customer->id,
        'quantity' => 4,
        'added_by' => $salesmanUser->id,
        'added_at' => now()->subDays(2),
    ]);

    // 3. Customer return: 2
    CustomerCatalogReturn::query()->create([
        'code' => 'RET-BRTEST1',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'quantity' => 2,
        'returned_at' => now()->subDays(1),
        'created_by' => $salesmanUser->id,
    ]);

    // 4. Customer damage: 1
    CustomerCatalogDamage::query()->create([
        'code' => 'DMG-BRTEST1',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'type' => 'damage',
        'quantity' => 1,
        'status' => 'approved',
        'reported_at' => now()->subDays(1),
        'created_by' => $salesmanUser->id,
    ]);

    // Expected gross dispatched: 6 (dispatch) + 4 (opening) = 10
    $expectedDispatched = 10;

    // Test 1: branch-stock-detail/{branch}
    $detailResp = $this->actingAs($director, 'api')
        ->getJson('/api/branch-stock-detail/'.$branch->id)
        ->assertSuccessful();

    expect($detailResp->json('result.branch.dispatched_stock'))->toBe($expectedDispatched)
        ->and($detailResp->json('result.stock_categories.0.dispatched_stock'))->toBe($expectedDispatched);

    // Test 2: branch-stock-detail/{branch}/view-all?type=categories
    $viewAllResp = $this->actingAs($director, 'api')
        ->getJson('/api/branch-stock-detail/'.$branch->id.'/view-all?type=categories')
        ->assertSuccessful();

    expect($viewAllResp->json('result.data.0.dispatched_stock'))->toBe($expectedDispatched);
});

test('catalog with only opening stock and no batch is displayed in branch stock detail and view all', function () {
    RolesBootstrap::ensureSeeded();

    $branch = Branch::factory()->create(['is_active' => true]);
    $director = User::factory()->director()->create([
        'is_active' => true,
        'branch_id' => $branch->id,
    ]);
    $director->branches()->sync([$branch->id]);

    $salesmanUser = User::factory()->create([
        'name' => 'SAHLA',
        'is_active' => true,
        'branch_id' => $branch->id,
    ]);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'employee_code' => 'EMP00055',
        'branch_id' => $branch->id,
    ]);

    $customerGroup = CustomerGroup::factory()->create();
    $customer = Customer::factory()->create([
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'customer_group_id' => $customerGroup->id,
    ]);

    // Create a catalog with ONLY opening stock (no batch in this branch)
    $openingCatalog = Catalog::factory()->create([
        'name' => 'curtain opening only',
        'code' => 'CAT-OPENING-ONLY',
    ]);

    OpeningStock::query()->create([
        'code' => 'OS-NOBATCH-1',
        'catalog_id' => $openingCatalog->id,
        'customer_id' => $customer->id,
        'quantity' => 5,
        'added_by' => $salesmanUser->id,
        'added_at' => now(),
    ]);

    // 1. Check branch stock detail
    $detailResp = $this->actingAs($director, 'api')
        ->getJson('/api/branch-stock-detail/'.$branch->id)
        ->assertSuccessful();

    $stockCategories = collect($detailResp->json('result.stock_categories'));
    expect($stockCategories)->toHaveCount(1);

    $catItem = $stockCategories->firstWhere('catalog_id', $openingCatalog->id);
    expect($catItem)->not->toBeNull()
        ->and($catItem['catalog_name'])->toBe('curtain opening only')
        ->and($catItem['stock'])->toBe(0)
        ->and($catItem['allocated_stock'])->toBe(0)
        ->and($catItem['salesman_remaining'])->toBe(0)
        ->and($catItem['dispatched_stock'])->toBe(5)
        ->and($catItem['godown_stock'])->toBe(0)
        ->and($catItem['current_stock'])->toBe(0);

    // 2. Check view all categories
    $viewAllResp = $this->actingAs($director, 'api')
        ->getJson('/api/branch-stock-detail/'.$branch->id.'/view-all?type=categories')
        ->assertSuccessful();

    $viewAllCategories = collect($viewAllResp->json('result.data'));
    expect($viewAllCategories)->toHaveCount(1);
    $viewAllItem = $viewAllCategories->firstWhere('catalog_id', $openingCatalog->id);
    expect($viewAllItem)->not->toBeNull()
        ->and($viewAllItem['dispatched_stock'])->toBe(5);

    // 3. Check catalog detail breakdown for this opening-only catalog
    $catalogDetailResp = $this->actingAs($director, 'api')
        ->getJson('/api/branch-stock-detail/'.$branch->id.'/catalog/'.$openingCatalog->id)
        ->assertSuccessful();

    $detailResult = $catalogDetailResp->json('result');
    expect($detailResult['catalog']['id'])->toBe($openingCatalog->id)
        ->and($detailResult['catalog']['dispatched_stock'])->toBe(5)
        ->and($detailResult['dispatched']['total'])->toBe(5);

    $dispatchedSalesmen = collect($detailResult['dispatched']['salesmen']);
    expect($dispatchedSalesmen)->toHaveCount(1)
        ->and($dispatchedSalesmen->first()['name'])->toBe('SAHLA')
        ->and($dispatchedSalesmen->first()['quantity'])->toBe(5);
});
