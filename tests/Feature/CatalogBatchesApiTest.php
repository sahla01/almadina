<?php

use App\Models\Catalog;
use App\Models\CatalogAllocation;
use App\Models\CatalogBatch;
use App\Models\Salesman;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests cannot list catalog batches', function () {
    $this->getJson('/api/catalog-batches')
        ->assertUnauthorized();
});

test('non-salesman users cannot list catalog batches', function () {
    $user = User::factory()->create(['is_active' => true]);

    $this->actingAs($user, 'api')
        ->getJson('/api/catalog-batches')
        ->assertForbidden();
});

test('salesman only sees allocated catalog batches with remaining available quantity', function () {
    $user = User::factory()->create([
        'role' => 'SalesMen',
        'is_active' => true,
    ]);
    $salesman = Salesman::factory()->create([
        'user_id' => $user->id,
        'is_active' => true,
    ]);
    $otherSalesman = Salesman::factory()->create(['is_active' => true]);

    $catalog = Catalog::factory()->create(['name' => 'Luxury Collection', 'code' => 'LUX-001']);
    $availableBatch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'batch_number' => 'B-2026-05-001',
        'available_stock' => 500,
        'distribution_date' => now()->subDay(),
    ]);
    $zeroRemainingBatch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'batch_number' => 'B-2026-04-015',
        'available_stock' => 200,
        'distribution_date' => now()->subDays(2),
    ]);
    $otherSalesmanBatch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'batch_number' => 'B-2026-03-010',
        'available_stock' => 100,
        'distribution_date' => now()->subDays(3),
    ]);
    $unallocatedBatch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'batch_number' => 'B-2026-02-001',
        'available_stock' => 50,
        'distribution_date' => now(),
    ]);

    CatalogAllocation::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $availableBatch->id,
        'salesman_id' => $salesman->id,
        'quantity' => 100,
        'returned_quantity' => 10,
        'consumed_quantity' => 20,
        'status' => 'active',
    ]);

    CatalogAllocation::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $zeroRemainingBatch->id,
        'salesman_id' => $salesman->id,
        'quantity' => 50,
        'returned_quantity' => 20,
        'consumed_quantity' => 30,
        'status' => 'active',
    ]);

    CatalogAllocation::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $otherSalesmanBatch->id,
        'salesman_id' => $otherSalesman->id,
        'quantity' => 80,
        'returned_quantity' => 0,
        'consumed_quantity' => 0,
        'status' => 'active',
    ]);

    $response = $this->actingAs($user, 'api')
        ->getJson('/api/catalog-batches')
        ->assertSuccessful()
        ->assertJsonPath('status', true)
        ->assertJsonPath('message', 'Catalog batches fetched successfully.');

    $result = $response->json('result');

    expect($result)->toHaveCount(1)
        ->and($result[0]['catalog_id'])->toBe($catalog->id)
        ->and($result[0]['catalog_name'])->toBe('Luxury Collection')
        ->and($result[0]['catalog_code'])->toBe('LUX-001')
        ->and($result[0]['available_stock'])->toBe(70)
        ->and($result[0]['batches'])->toHaveCount(1)
        ->and($result[0]['batches'][0]['catalog_batch_id'])->toBe($availableBatch->id)
        ->and($result[0]['batches'][0]['batch_number'])->toBe('B-2026-05-001')
        ->and($result[0]['batches'][0]['available_stock'])->toBe(70);

    $batchIds = collect($result)->pluck('batches')->flatten(1)->pluck('catalog_batch_id')->all();
    expect($batchIds)->not->toContain($zeroRemainingBatch->id)
        ->and($batchIds)->not->toContain($otherSalesmanBatch->id)
        ->and($batchIds)->not->toContain($unallocatedBatch->id);
});

test('salesman catalog batches can be searched by batch number or catalog name', function () {
    $user = User::factory()->create([
        'role' => 'SalesMen',
        'is_active' => true,
    ]);
    $salesman = Salesman::factory()->create([
        'user_id' => $user->id,
        'is_active' => true,
    ]);

    $luxury = Catalog::factory()->create(['name' => 'Luxury Collection', 'code' => 'LUX-001']);
    $premium = Catalog::factory()->create(['name' => 'Premium Collection', 'code' => 'PRE-001']);

    $luxuryBatch = CatalogBatch::factory()->create([
        'catalog_id' => $luxury->id,
        'batch_number' => 'B-2026-05-001',
        'available_stock' => 100,
    ]);
    $premiumBatch = CatalogBatch::factory()->create([
        'catalog_id' => $premium->id,
        'batch_number' => 'B-2026-04-015',
        'available_stock' => 100,
    ]);

    CatalogAllocation::factory()->create([
        'catalog_id' => $luxury->id,
        'catalog_batch_id' => $luxuryBatch->id,
        'salesman_id' => $salesman->id,
        'quantity' => 40,
        'status' => 'active',
    ]);
    CatalogAllocation::factory()->create([
        'catalog_id' => $premium->id,
        'catalog_batch_id' => $premiumBatch->id,
        'salesman_id' => $salesman->id,
        'quantity' => 30,
        'status' => 'active',
    ]);

    $this->actingAs($user, 'api')
        ->getJson('/api/catalog-batches?search=Premium')
        ->assertSuccessful()
        ->assertJsonCount(1, 'result')
        ->assertJsonPath('result.0.catalog_id', $premium->id)
        ->assertJsonPath('result.0.available_stock', 30)
        ->assertJsonPath('result.0.batches.0.catalog_batch_id', $premiumBatch->id)
        ->assertJsonPath('result.0.batches.0.available_stock', 30);

    $this->actingAs($user, 'api')
        ->getJson('/api/catalog-batches?search=B-2026-05')
        ->assertSuccessful()
        ->assertJsonCount(1, 'result')
        ->assertJsonPath('result.0.catalog_id', $luxury->id)
        ->assertJsonCount(1, 'result.0.batches')
        ->assertJsonPath('result.0.batches.0.catalog_batch_id', $luxuryBatch->id);
});

test('salesman available stock sums remaining quantity across allocations for the same batch', function () {
    $user = User::factory()->create([
        'role' => 'SalesMen',
        'is_active' => true,
    ]);
    $salesman = Salesman::factory()->create([
        'user_id' => $user->id,
        'is_active' => true,
    ]);

    $catalog = Catalog::factory()->create();
    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'available_stock' => 300,
    ]);

    CatalogAllocation::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
        'quantity' => 50,
        'returned_quantity' => 5,
        'consumed_quantity' => 10,
        'status' => 'active',
    ]);
    CatalogAllocation::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
        'quantity' => 40,
        'returned_quantity' => 0,
        'consumed_quantity' => 15,
        'status' => 'active',
    ]);

    $this->actingAs($user, 'api')
        ->getJson('/api/catalog-batches')
        ->assertSuccessful()
        ->assertJsonCount(1, 'result')
        ->assertJsonPath('result.0.catalog_id', $catalog->id)
        ->assertJsonCount(1, 'result.0.batches')
        ->assertJsonPath('result.0.batches.0.catalog_batch_id', $batch->id)
        ->assertJsonPath('result.0.batches.0.available_stock', 60)
        ->assertJsonPath('result.0.available_stock', 60);
});

test('salesman catalog batches are grouped by catalog with nested remaining batches', function () {
    $user = User::factory()->create([
        'role' => 'SalesMen',
        'is_active' => true,
    ]);
    $salesman = Salesman::factory()->create([
        'user_id' => $user->id,
        'is_active' => true,
    ]);

    $luxury = Catalog::factory()->create(['name' => 'Luxury Collection', 'code' => 'LUX-001']);
    $premium = Catalog::factory()->create(['name' => 'Premium Collection', 'code' => 'PRE-001']);

    $luxuryBatchOne = CatalogBatch::factory()->create([
        'catalog_id' => $luxury->id,
        'batch_number' => 'B-2026-05-001',
        'available_stock' => 100,
        'distribution_date' => now()->subDay(),
    ]);
    $luxuryBatchTwo = CatalogBatch::factory()->create([
        'catalog_id' => $luxury->id,
        'batch_number' => 'B-2026-04-015',
        'available_stock' => 80,
        'distribution_date' => now()->subDays(3),
    ]);
    $premiumBatch = CatalogBatch::factory()->create([
        'catalog_id' => $premium->id,
        'batch_number' => 'B-2026-05-002',
        'available_stock' => 50,
        'distribution_date' => now()->subDays(2),
    ]);

    CatalogAllocation::factory()->create([
        'catalog_id' => $luxury->id,
        'catalog_batch_id' => $luxuryBatchOne->id,
        'salesman_id' => $salesman->id,
        'quantity' => 40,
        'status' => 'active',
    ]);
    CatalogAllocation::factory()->create([
        'catalog_id' => $luxury->id,
        'catalog_batch_id' => $luxuryBatchTwo->id,
        'salesman_id' => $salesman->id,
        'quantity' => 25,
        'status' => 'active',
    ]);
    CatalogAllocation::factory()->create([
        'catalog_id' => $premium->id,
        'catalog_batch_id' => $premiumBatch->id,
        'salesman_id' => $salesman->id,
        'quantity' => 15,
        'status' => 'active',
    ]);

    $result = $this->actingAs($user, 'api')
        ->getJson('/api/catalog-batches')
        ->assertSuccessful()
        ->json('result');

    expect($result)->toHaveCount(2)
        ->and($result[0]['catalog_id'])->toBe($luxury->id)
        ->and($result[0]['available_stock'])->toBe(65)
        ->and($result[0]['batches'])->toHaveCount(2)
        ->and($result[0]['batches'][0]['catalog_batch_id'])->toBe($luxuryBatchOne->id)
        ->and($result[0]['batches'][1]['catalog_batch_id'])->toBe($luxuryBatchTwo->id)
        ->and($result[1]['catalog_id'])->toBe($premium->id)
        ->and($result[1]['available_stock'])->toBe(15)
        ->and($result[1]['batches'])->toHaveCount(1)
        ->and($result[1]['batches'][0]['catalog_batch_id'])->toBe($premiumBatch->id);
});
