<?php

use App\Models\Branch;
use App\Models\Catalog;
use App\Models\DailyStockOutUpdate;
use App\Models\Salesman;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('catalog stock status only lists catalogs out of stock in the salesmans branch', function () {
    $salesmanBranch = Branch::factory()->create();
    $otherBranch = Branch::factory()->create();
    $user = User::factory()->create(['branch_id' => $salesmanBranch->id]);

    Salesman::factory()->create([
        'user_id' => $user->id,
        'branch_id' => $salesmanBranch->id,
    ]);

    $outOfStockCatalog = Catalog::factory()->create([
        'total_colour_count' => 5,
    ]);
    $otherBranchCatalog = Catalog::factory()->create([
        'total_colour_count' => 5,
    ]);
    $inStockCatalog = Catalog::factory()->create([
        'total_colour_count' => 5,
    ]);

    DailyStockOutUpdate::create([
        'branch_id' => $salesmanBranch->id,
        'catalog_id' => $outOfStockCatalog->id,
        'update_date' => '2026-10-28',
        'out_of_stock_codes' => [1, 2],
    ]);
    DailyStockOutUpdate::create([
        'branch_id' => $otherBranch->id,
        'catalog_id' => $otherBranchCatalog->id,
        'update_date' => '2026-10-28',
        'out_of_stock_codes' => [3, 4],
    ]);
    DailyStockOutUpdate::create([
        'branch_id' => $salesmanBranch->id,
        'catalog_id' => $inStockCatalog->id,
        'update_date' => '2026-10-28',
        'out_of_stock_codes' => [],
    ]);

    $response = $this->actingAs($user, 'api')
        ->getJson('/api/catalog-stock-status');

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('branch_id', $salesmanBranch->id)
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.catalog_id', $outOfStockCatalog->id)
        ->assertJsonPath('data.0.out_of_stock_colour_codes', [1, 2])
        ->assertJsonPath('data.0.out_of_stock_count', 2);
});

test('catalog stock status preserves alphanumeric colour codes', function () {
    $branch = Branch::factory()->create();
    $user = User::factory()->create(['branch_id' => $branch->id]);

    Salesman::factory()->create([
        'user_id' => $user->id,
        'branch_id' => $branch->id,
    ]);

    $catalog = Catalog::factory()->create([
        'colour_code_type' => 'alphanumeric',
        'total_colour_count' => 2,
    ]);
    $catalog->colours()->createMany([
        ['colour_code' => 'FHKD90FG'],
        ['colour_code' => 'ABC123'],
    ]);

    DailyStockOutUpdate::create([
        'branch_id' => $branch->id,
        'catalog_id' => $catalog->id,
        'update_date' => '2026-10-28',
        'out_of_stock_codes' => ['abc123'],
    ]);

    $this->actingAs($user, 'api')
        ->getJson('/api/catalog-stock-status')
        ->assertOk()
        ->assertJsonPath('data.0.colour_code_type', 'alphanumeric')
        ->assertJsonPath('data.0.total_colour_count', 2)
        ->assertJsonPath('data.0.out_of_stock_colour_codes', ['ABC123'])
        ->assertJsonPath('data.0.available_colour_codes', ['FHKD90FG']);
});
