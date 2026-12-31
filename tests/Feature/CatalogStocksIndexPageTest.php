<?php

use App\Models\Branch;
use App\Models\Catalog;
use App\Models\CatalogBatch;
use App\Models\CatalogStock;
use App\Models\Country;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected from the catalog stocks index page', function () {
    $this->get(route('catalog-stocks.index'))
        ->assertRedirect(route('login'));
});

test('authenticated users can view the compact catalog stocks index page', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get(route('catalog-stocks.index'))
        ->assertSuccessful()
        ->assertSee('catalog-stocks-app', false)
        ->assertSee('space-y-4', false)
        ->assertSee('Stock Receipts', false)
        ->assertSee('stats.total_stocks', false)
        ->assertSee('stats.total_available', false)
        ->assertSee('stats.catalogs_tracked', false)
        ->assertSee('data-data-url', false)
        ->assertSee(route('catalog-stocks.data'), false)
        ->assertSee('v-on:click="openCreateModal"', false)
        ->assertSee('v-on:click="toggleAdvancedFilters"', false)
        ->assertSee('v-model="search"', false)
        ->assertSee('v-model="catalogFilter"', false)
        ->assertSee('hover:bg-brand-gold/[0.04]', false)
        ->assertDontSee('<?php', false);
});

test('catalog stocks index keeps row expand filters and modal bindings', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get(route('catalog-stocks.index'))
        ->assertSuccessful()
        ->assertSee('toggleRow(stock.id)', false)
        ->assertSee('isRowExpanded(stock.id)', false)
        ->assertSee('showAdvancedFilters', false)
        ->assertSee('activeFilterCount', false)
        ->assertSee('openEditModal(stock)', false)
        ->assertSee('confirmDeleteStock(stock)', false)
        ->assertSee('v-if="showModal"', false)
        ->assertSee('v-model="form.branch_id"', false)
        ->assertSee('item.catalog', false)
        ->assertSee('item.quantity', false);
});

test('authenticated users can create a catalog stock with multiple item lines', function () {
    $country = Country::factory()->create();
    $branch = Branch::factory()->create([
        'country_id' => $country->id,
        'is_active' => true,
    ]);
    $user = User::factory()->create([
        'is_active' => true,
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);
    $user->branches()->sync([$branch->id]);
    $catalogOne = Catalog::factory()->create();
    $catalogTwo = Catalog::factory()->create();

    $payload = [
        'branch_id' => $branch->id,
        'distribution_date' => '2026-08-11',
        'notes' => 'Multi catalog stock',
        'items' => [
            ['catalog_id' => $catalogOne->id, 'quantity' => 15],
            ['catalog_id' => $catalogTwo->id, 'quantity' => 22],
        ],
    ];

    $this->actingAs($user)
        ->postJson(route('catalog-stocks.store'), $payload)
        ->assertCreated()
        ->assertJsonPath('data.branch_id', $branch->id)
        ->assertJsonPath('data.catalogs_count', 2)
        ->assertJsonPath('data.total_available', 37)
        ->assertJsonCount(2, 'data.items');

    expect(CatalogStock::query()->count())->toBe(1)
        ->and(CatalogBatch::query()->count())->toBe(2);

    $stock = CatalogStock::query()->first();
    $items = $stock->items()->orderBy('catalog_id')->get();

    expect($stock->notes)->toBe('Multi catalog stock')
        ->and($stock->distribution_date->format('Y-m-d'))->toBe('2026-08-11')
        ->and($items->pluck('available_stock')->all())->toBe([15, 22])
        ->and($items->pluck('batch_number')->unique()->all())->toBe([$stock->stock_number])
        ->and($items->pluck('catalog_stock_id')->unique()->all())->toBe([$stock->id]);
});

test('authenticated users can update a catalog stock header and items', function () {
    $country = Country::factory()->create();
    $branch = Branch::factory()->create([
        'country_id' => $country->id,
        'is_active' => true,
    ]);
    $user = User::factory()->create([
        'is_active' => true,
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);
    $user->branches()->sync([$branch->id]);
    $catalogOne = Catalog::factory()->create();
    $catalogTwo = Catalog::factory()->create();

    $this->actingAs($user)
        ->postJson(route('catalog-stocks.store'), [
            'branch_id' => $branch->id,
            'distribution_date' => '2026-08-11',
            'notes' => 'Original',
            'items' => [
                ['catalog_id' => $catalogOne->id, 'quantity' => 10],
            ],
        ])
        ->assertCreated();

    $stock = CatalogStock::query()->first();
    $item = $stock->items()->first();

    $this->actingAs($user)
        ->putJson(route('catalog-stocks.update', $stock), [
            'distribution_date' => '2026-08-18',
            'notes' => 'Updated receipt',
            'items' => [
                ['id' => $item->id, 'catalog_id' => $catalogOne->id, 'quantity' => 18],
                ['catalog_id' => $catalogTwo->id, 'quantity' => 7],
            ],
        ])
        ->assertSuccessful()
        ->assertJsonPath('data.total_available', 25)
        ->assertJsonCount(2, 'data.items');

    expect($stock->fresh()->notes)->toBe('Updated receipt')
        ->and($stock->fresh()->distribution_date->format('Y-m-d'))->toBe('2026-08-18')
        ->and($stock->items()->count())->toBe(2);
});

test('catalog stock data endpoint returns header rows with nested items', function () {
    $country = Country::factory()->create();
    $branch = Branch::factory()->create([
        'country_id' => $country->id,
        'is_active' => true,
    ]);
    $user = User::factory()->create([
        'is_active' => true,
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);
    $user->branches()->sync([$branch->id]);
    $catalog = Catalog::factory()->create(['name' => 'Window Cartoons']);

    $this->actingAs($user)
        ->postJson(route('catalog-stocks.store'), [
            'branch_id' => $branch->id,
            'distribution_date' => '2026-08-11',
            'items' => [
                ['catalog_id' => $catalog->id, 'quantity' => 40],
            ],
        ])
        ->assertCreated();

    $this->actingAs($user)
        ->getJson(route('catalog-stocks.data'))
        ->assertSuccessful()
        ->assertJsonPath('data.0.catalogs_count', 1)
        ->assertJsonPath('data.0.total_available', 40)
        ->assertJsonPath('data.0.items.0.catalog', 'Window Cartoons')
        ->assertJsonPath('data.0.items.0.quantity', 40)
        ->assertJsonPath('stats.total_stocks', 1)
        ->assertJsonPath('stats.total_available', 40)
        ->assertJsonPath('stats.catalogs_tracked', 1);
});

test('catalog stock quantity remains the received quantity after allocation and dispatch', function () {
    $country = Country::factory()->create();
    $branch = Branch::factory()->create(['country_id' => $country->id]);
    $user = User::factory()->create([
        'is_active' => true,
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);
    $user->branches()->sync([$branch->id]);
    $catalog = Catalog::factory()->create();
    $stock = CatalogStock::factory()->create(['branch_id' => $branch->id, 'created_by' => $user->id]);
    $batch = CatalogBatch::factory()->create([
        'catalog_stock_id' => $stock->id,
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'available_stock' => 90,
        'allocated_stock' => 10,
    ]);
    StockMovement::query()->create([
        'catalog_batch_id' => $batch->id,
        'catalog_id' => $catalog->id,
        'movement_type' => 'incoming',
        'quantity' => 100,
        'reference_type' => CatalogStock::class,
        'reference_id' => $stock->id,
        'performed_by' => $user->id,
    ]);

    $this->actingAs($user)
        ->getJson(route('catalog-stocks.data'))
        ->assertSuccessful()
        ->assertJsonPath('data.0.items.0.quantity', 100)
        ->assertJsonPath('data.0.total_available', 100);
});

test('authenticated users can delete a catalog stock and its items', function () {
    $country = Country::factory()->create();
    $branch = Branch::factory()->create([
        'country_id' => $country->id,
        'is_active' => true,
    ]);
    $user = User::factory()->create([
        'is_active' => true,
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);
    $user->branches()->sync([$branch->id]);
    $catalog = Catalog::factory()->create();

    $this->actingAs($user)
        ->postJson(route('catalog-stocks.store'), [
            'branch_id' => $branch->id,
            'distribution_date' => '2026-08-11',
            'items' => [
                ['catalog_id' => $catalog->id, 'quantity' => 12],
            ],
        ])
        ->assertCreated();

    $stock = CatalogStock::query()->first();

    $this->actingAs($user)
        ->deleteJson(route('catalog-stocks.destroy', $stock))
        ->assertSuccessful();

    expect(CatalogStock::query()->count())->toBe(0)
        ->and(CatalogBatch::query()->count())->toBe(0);
});

test('catalog stock item quantity cannot drop below allocated stock', function () {
    $country = Country::factory()->create();
    $branch = Branch::factory()->create([
        'country_id' => $country->id,
        'is_active' => true,
    ]);
    $user = User::factory()->create([
        'is_active' => true,
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);
    $user->branches()->sync([$branch->id]);
    $catalog = Catalog::factory()->create();

    $this->actingAs($user)
        ->postJson(route('catalog-stocks.store'), [
            'branch_id' => $branch->id,
            'distribution_date' => '2026-08-11',
            'items' => [
                ['catalog_id' => $catalog->id, 'quantity' => 20],
            ],
        ])
        ->assertCreated();

    $stock = CatalogStock::query()->first();
    $item = $stock->items()->first();
    $item->update(['allocated_stock' => 8]);

    $this->actingAs($user)
        ->putJson(route('catalog-stocks.update', $stock), [
            'distribution_date' => '2026-08-11',
            'items' => [
                ['id' => $item->id, 'catalog_id' => $catalog->id, 'quantity' => 5],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['items.0.quantity']);
});
