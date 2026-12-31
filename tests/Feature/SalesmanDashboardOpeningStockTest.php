<?php

use App\Models\Branch;
use App\Models\Catalog;
use App\Models\CatalogDispatch;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\OpeningStock;
use App\Models\Salesman;
use App\Models\User;
use App\Support\RolesBootstrap;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('salesman dashboard includes opening stock in catalog_dispatch field', function () {
    RolesBootstrap::ensureSeeded();

    $branch = Branch::factory()->create(['is_active' => true]);
    $user = User::factory()->create([
        'is_active' => true,
        'branch_id' => $branch->id,
        'role' => 'SalesMen',
    ]);
    $user->branches()->sync([$branch->id]);

    $salesman = Salesman::factory()->create([
        'user_id' => $user->id,
        'branch_id' => $branch->id,
        'is_active' => true,
    ]);

    $customerGroup = CustomerGroup::factory()->create();
    $customer = Customer::factory()->create([
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'customer_group_id' => $customerGroup->id,
    ]);

    $catalog = Catalog::factory()->create();

    // 1. Create a regular dispatch of 3 catalogs
    CatalogDispatch::factory()->create([
        'catalog_id' => $catalog->id,
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'quantity' => 3,
        'created_at' => now(),
    ]);

    // 2. Create an opening stock of 5 catalogs for the customer
    OpeningStock::query()->create([
        'code' => 'OS-TEST-001',
        'catalog_id' => $catalog->id,
        'customer_id' => $customer->id,
        'quantity' => 5,
        'added_by' => $user->id,
        'added_at' => now(),
    ]);

    // Request salesman dashboard API
    $response = $this->actingAs($user, 'api')
        ->getJson('/api/salesman/dashboard')
        ->assertSuccessful()
        ->assertJsonPath('status', true);

    // Total catalog_dispatch for today and this month should be 3 (dispatch) + 5 (opening stock) = 8
    expect($response->json('result.today_overview.catalog_dispatch'))->toBe(8)
        ->and($response->json('result.overview.catalog_dispatch.value'))->toBe(8);
});
