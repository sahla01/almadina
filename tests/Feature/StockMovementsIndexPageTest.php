<?php

use App\Models\Branch;
use App\Models\Catalog;
use App\Models\CatalogBatch;
use App\Models\Salesman;
use App\Models\StockMovement;
use App\Models\User;
use App\Repositories\CatalogAllocationRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected from the stock movements index page', function () {
    $this->get(route('stock-movements.index'))
        ->assertRedirect(route('login'));
});

test('authenticated users can view the compact stock movements index page', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get(route('stock-movements.index'))
        ->assertSuccessful()
        ->assertSee('stock-movements-app', false)
        ->assertSee('space-y-4', false)
        ->assertSee('Movement History', false)
        ->assertSee('stats.total_movements', false)
        ->assertSee('stats.total_in', false)
        ->assertSee('stats.total_out', false)
        ->assertSee('stats.total_transferred', false)
        ->assertSee('data-data-url', false)
        ->assertSee(route('stock-movements.data'), false)
        ->assertSee('v-on:click="toggleAdvancedFilters"', false)
        ->assertSee('v-model="search"', false)
        ->assertSee('v-model="catalogFilter"', false)
        ->assertSee('v-model="movementTypeFilter"', false)
        ->assertSee('hover:bg-brand-gold/[0.04]', false)
        ->assertDontSee('<?php', false);
});

test('stock movements index keeps row expand and filter bindings', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get(route('stock-movements.index'))
        ->assertSuccessful()
        ->assertSee('toggleRow(movement.id)', false)
        ->assertSee('isRowExpanded(movement.id)', false)
        ->assertSee('showAdvancedFilters', false)
        ->assertSee('activeFilterCount', false)
        ->assertSee('typeBadgeClass(movement.movement_type)', false)
        ->assertSee('typeLabel(movement.movement_type)', false);
});

test('stock movement rows keep their historical available stock snapshot', function () {
    $user = User::factory()->superAdmin()->create(['is_active' => true]);
    $catalog = Catalog::factory()->create();
    $batch = CatalogBatch::factory()->create(['catalog_id' => $catalog->id, 'available_stock' => 13]);

    $incoming = StockMovement::query()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'movement_type' => 'incoming',
        'quantity' => 20,
        'performed_by' => $user->id,
        'created_at' => now()->subMinutes(2),
        'updated_at' => now()->subMinutes(2),
    ]);
    $firstOut = StockMovement::query()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'movement_type' => 'outgoing',
        'quantity' => 2,
        'performed_by' => $user->id,
        'created_at' => now()->subMinute(),
        'updated_at' => now()->subMinute(),
    ]);
    $secondOut = StockMovement::query()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'movement_type' => 'outgoing',
        'quantity' => 5,
        'performed_by' => $user->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $response = $this->actingAs($user)
        ->getJson(route('stock-movements.data', ['per_page' => 10]))
        ->assertSuccessful();

    $rows = collect($response->json('data'))->keyBy('id');

    expect($rows[$incoming->id]['available_stock'])->toBe(20)
        ->and($rows[$firstOut->id]['available_stock'])->toBe(18)
        ->and($rows[$secondOut->id]['available_stock'])->toBe(13);
});

test('stock movements index page displays godown stock before available stock', function () {
    $user = User::factory()->create(['is_active' => true]);

    $response = $this->actingAs($user)
        ->get(route('stock-movements.index'))
        ->assertSuccessful()
        ->assertSee('Godown Stock', false)
        ->assertSee('Available Stock', false)
        ->assertSee('movement.godown_stock', false);

    $html = $response->getContent();
    $godownPos = strpos($html, '<th class="hidden px-3 py-2.5 xl:table-cell">Godown Stock</th>');
    $availPos = strpos($html, '<th class="hidden px-3 py-2.5 xl:table-cell">Available Stock</th>');
    expect($godownPos)->toBeLessThan($availPos);
});

test('allocating stock creates an allocated stock movement with correct godown and available stock', function () {
    $user = User::factory()->superAdmin()->create(['is_active' => true]);
    $branch = Branch::factory()->create();
    $salesmanUser = User::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'branch_id' => $branch->id,
    ]);
    $catalog = Catalog::factory()->create();
    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'available_stock' => 50,
        'allocated_stock' => 0,
    ]);

    // Initial incoming movement
    $incoming = StockMovement::query()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'movement_type' => 'incoming',
        'quantity' => 50,
        'performed_by' => $user->id,
        'created_at' => now()->subMinutes(5),
    ]);

    $allocRepo = app(CatalogAllocationRepository::class);
    $allocRepo->createMany($batch, [
        [
            'salesman_id' => $salesman->id,
            'quantity' => 15,
            'notes' => 'Allocated for demo',
        ],
    ], $user->id);

    $movement = StockMovement::query()
        ->where('movement_type', 'allocated')
        ->where('catalog_batch_id', $batch->id)
        ->first();

    expect($movement)->not->toBeNull()
        ->and($movement->quantity)->toBe(15)
        ->and($movement->salesman_id)->toBe($salesman->id);

    $response = $this->actingAs($user)
        ->getJson(route('stock-movements.data', ['catalog_id' => $catalog->id]))
        ->assertSuccessful();

    $rows = collect($response->json('data'))->keyBy('id');

    // For the incoming movement: godown was 50, available was 50
    expect($rows[$incoming->id]['godown_stock'])->toBe(50)
        ->and($rows[$incoming->id]['available_stock'])->toBe(50);

    // For the allocated movement: godown stock reduced to 35, available stock remains 50
    expect($rows[$movement->id]['godown_stock'])->toBe(35)
        ->and($rows[$movement->id]['available_stock'])->toBe(50)
        ->and($rows[$movement->id]['movement_type'])->toBe('allocated');
});
