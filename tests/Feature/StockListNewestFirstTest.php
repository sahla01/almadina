<?php

use App\Models\Branch;
use App\Models\Catalog;
use App\Models\CatalogBatch;
use App\Models\CatalogStock;
use App\Models\StockMovement;
use App\Models\User;
use App\Repositories\CatalogAllocationRepository;
use App\Repositories\CatalogRepository;
use App\Repositories\CatalogStockRepository;
use App\Repositories\StockMovementRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('new catalog stock movement and allocation records appear before older records when timestamps match', function () {
    $user = User::factory()->create();
    $branch = Branch::factory()->create();
    $catalog = Catalog::factory()->create();
    $createdAt = now()->startOfSecond();

    $firstCatalog = Catalog::factory()->create([
        'created_at' => $createdAt,
        'updated_at' => $createdAt,
    ]);
    $latestCatalog = Catalog::factory()->create([
        'created_at' => $createdAt,
        'updated_at' => $createdAt,
    ]);

    $catalogRows = app(CatalogRepository::class)->paginate([
        'sort_by' => 'created_at',
        'sort_dir' => 'desc',
    ])->items();

    expect($catalogRows[0]['id'])->toBe($latestCatalog->id)
        ->and($catalogRows[1]['id'])->toBe($firstCatalog->id);

    $firstStock = CatalogStock::factory()->create([
        'branch_id' => $branch->id,
        'created_by' => $user->id,
        'created_at' => $createdAt,
        'updated_at' => $createdAt,
    ]);
    $latestStock = CatalogStock::factory()->create([
        'branch_id' => $branch->id,
        'created_by' => $user->id,
        'created_at' => $createdAt,
        'updated_at' => $createdAt,
    ]);

    $stockRows = app(CatalogStockRepository::class)->paginate([
        'sort_by' => 'created_at',
        'sort_dir' => 'desc',
    ])->items();

    expect($stockRows[0]['id'])->toBe($latestStock->id)
        ->and($stockRows[1]['id'])->toBe($firstStock->id);

    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
    ]);
    $firstMovement = StockMovement::query()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'movement_type' => 'incoming',
        'quantity' => 1,
        'performed_by' => $user->id,
        'created_at' => $createdAt,
        'updated_at' => $createdAt,
    ]);
    $latestMovement = StockMovement::query()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'movement_type' => 'incoming',
        'quantity' => 1,
        'performed_by' => $user->id,
        'created_at' => $createdAt,
        'updated_at' => $createdAt,
    ]);

    $movementRows = app(StockMovementRepository::class)->paginate([
        'sort_by' => 'created_at',
        'sort_dir' => 'desc',
    ])->items();

    expect($movementRows[0]['id'])->toBe($latestMovement->id)
        ->and($movementRows[1]['id'])->toBe($firstMovement->id);

    $firstBatch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'created_at' => $createdAt,
        'updated_at' => $createdAt,
        'available_stock' => 10,
    ]);
    $latestBatch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'created_at' => $createdAt,
        'updated_at' => $createdAt,
        'available_stock' => 10,
    ]);

    $batchRows = app(CatalogAllocationRepository::class)->paginateBatches([
        'sort_by' => 'created_at',
        'sort_dir' => 'desc',
    ])->items();

    expect($batchRows[0]['id'])->toBe($latestBatch->id)
        ->and($batchRows[1]['id'])->toBe($firstBatch->id);
});
