<?php

use App\Models\Branch;
use App\Models\Catalog;
use App\Models\CatalogBatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected from the stock transfer report page', function () {
    $this->get(route('report-stock-transfer'))
        ->assertRedirect(route('login'));
});

test('authenticated users can view the stock transfer report page with vue kpi bindings', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get(route('report-stock-transfer'))
        ->assertSuccessful()
        ->assertSee('Stock Transfer Report', false)
        ->assertSee('stock-transfer-report-app', false)
        ->assertSee('v-text="displayValue(kpis.total_transfers.value)"', false)
        ->assertSee('v-text="displayValue(kpis.total_quantity.value)"', false)
        ->assertSee('Transfer Corridors', false)
        ->assertSee('Transfer Lines', false)
        ->assertDontSee('<?php', false);
});

test('stock transfer report data only includes confirmed received transfers', function () {
    $user = User::factory()->superAdmin()->create([
        'is_active' => true,
    ]);
    $from = Branch::factory()->create(['is_active' => true]);
    $to = Branch::factory()->create(['is_active' => true]);
    $catalog = Catalog::factory()->create();

    CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $from->id,
        'available_stock' => 40,
        'allocated_stock' => 0,
    ]);

    $response = $this->actingAs($user)
        ->postJson(route('catalog-stock-transfers.store'), [
            'from_branch_id' => $from->id,
            'to_branch_id' => $to->id,
            'transfer_date' => now()->toDateString(),
            'items' => [
                ['catalog_id' => $catalog->id, 'quantity' => 12],
            ],
        ])
        ->assertCreated();

    $transferId = $response->json('data.id');

    $this->actingAs($user)
        ->getJson(route('report-stock-transfer-data', [
            'date_from' => now()->subDays(7)->toDateString(),
            'date_to' => now()->toDateString(),
            'status' => 'in_transit',
        ]))
        ->assertSuccessful()
        ->assertJsonPath('kpis.total_transfers.value', 1)
        ->assertJsonPath('kpis.total_quantity.value', 12);

    // While transfer is in-transit, report should NOT include it
    $this->actingAs($user)
        ->getJson(route('report-stock-transfer-data', [
            'date_from' => now()->subDays(7)->toDateString(),
            'date_to' => now()->toDateString(),
        ]))
        ->assertSuccessful()
        ->assertJsonPath('kpis.total_transfers.value', 0)
        ->assertJsonPath('kpis.total_quantity.value', 0)
        ->assertJsonPath('kpis.catalogs_moved.value', 0)
        ->assertJsonCount(0, 'corridors');

    $this->actingAs($user)
        ->getJson(route('report-stock-transfer-details', [
            'date_from' => now()->subDays(7)->toDateString(),
            'date_to' => now()->toDateString(),
        ]))
        ->assertSuccessful()
        ->assertJsonPath('total', 0);

    // Confirm receive the transfer
    $this->actingAs($user)
        ->postJson(route('catalog-stock-transfers.receive', $transferId))
        ->assertSuccessful();

    // Now it must appear in the report
    $this->actingAs($user)
        ->getJson(route('report-stock-transfer-data', [
            'date_from' => now()->subDays(7)->toDateString(),
            'date_to' => now()->toDateString(),
        ]))
        ->assertSuccessful()
        ->assertJsonPath('kpis.total_transfers.value', 1)
        ->assertJsonPath('kpis.total_quantity.value', 12)
        ->assertJsonPath('kpis.catalogs_moved.value', 1)
        ->assertJsonPath('corridors.0.quantity', 12);

    $this->actingAs($user)
        ->getJson(route('report-stock-transfer-details', [
            'date_from' => now()->subDays(7)->toDateString(),
            'date_to' => now()->toDateString(),
        ]))
        ->assertSuccessful()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.quantity', 12)
        ->assertJsonPath('data.0.catalog', $catalog->name);
});
