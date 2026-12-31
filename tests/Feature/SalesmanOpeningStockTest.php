<?php

use App\Models\Catalog;
use App\Models\CatalogAllocation;
use App\Models\OpeningStock;
use App\Models\Salesman;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\StockBalance;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('opening stock is recorded as allocated salesman stock and can be corrected before use', function () {
    $user = User::factory()->create(['role' => 'SalesMen']);
    $salesman = Salesman::factory()->create(['user_id' => $user->id]);
    $catalog = Catalog::factory()->create();

    $this->actingAs($user, 'api')
        ->postJson('/api/opening-stock', [
            'items' => [[
                'catalog_id' => $catalog->id,
                'quantity' => 12,
            ]],
        ])
        ->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.0.quantity', 12);

    $this->actingAs($user, 'api')
        ->getJson('/api/salesman/stock')
        ->assertSuccessful()
        ->assertJsonPath('result.products.0.allocations.0.available_stock', 12);

    $openingStock = OpeningStock::query()
        ->where('salesman_id', $salesman->id)
        ->where('catalog_id', $catalog->id)
        ->firstOrFail();
    $allocation = CatalogAllocation::query()
        ->whereKey($openingStock->catalog_allocation_id)
        ->firstOrFail();
    $batch = $allocation->batch;
    $movement = StockMovement::query()
        ->where('reference_type', OpeningStock::class)
        ->where('reference_id', $openingStock->id)
        ->firstOrFail();

    expect($openingStock->customer_id)->toBeNull()
        ->and($allocation->salesman_id)->toBe($salesman->id)
        ->and($allocation->quantity)->toBe(12)
        ->and($batch->available_stock)->toBe(12)
        ->and($batch->allocated_stock)->toBe(12)
        ->and($movement->movement_type)->toBe('incoming')
        ->and($movement->salesman_id)->toBe($salesman->id)
        ->and($movement->quantity)->toBe(12)
        ->and(StockBalance::available($batch))->toBe(0);

    $this->actingAs($user, 'api')
        ->postJson('/api/opening-stock', [
            'items' => [[
                'catalog_id' => $catalog->id,
                'quantity' => 12,
            ]],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('items');

    $this->actingAs($user, 'api')
        ->putJson('/api/opening-stock', [
            'items' => [[
                'catalog_id' => $catalog->id,
                'quantity' => 9,
            ]],
        ])
        ->assertSuccessful()
        ->assertJsonPath('success', true);

    expect($allocation->fresh()->quantity)->toBe(9)
        ->and($openingStock->fresh()->quantity)->toBe(9)
        ->and($batch->fresh()->available_stock)->toBe(9)
        ->and($batch->fresh()->allocated_stock)->toBe(9)
        ->and($movement->fresh()->quantity)->toBe(9);

    $allocation->update(['consumed_quantity' => 1]);

    $this->actingAs($user, 'api')
        ->putJson('/api/opening-stock', [
            'items' => [[
                'catalog_id' => $catalog->id,
                'quantity' => 10,
            ]],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('items');

    expect($allocation->fresh()->quantity)->toBe(9)
        ->and($openingStock->fresh()->quantity)->toBe(9)
        ->and($movement->fresh()->quantity)->toBe(9);
});
