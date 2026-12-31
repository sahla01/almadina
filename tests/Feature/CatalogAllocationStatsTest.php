<?php

use App\Models\CatalogBatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('catalog allocation data returns non-negative remaining stock totals', function () {
    CatalogBatch::factory()->create([
        'available_stock' => 10,
        'allocated_stock' => 3,
    ]);
    CatalogBatch::factory()->create([
        'available_stock' => 2,
        'allocated_stock' => 5,
    ]);

    $user = User::factory()->superAdmin()->create(['is_active' => true]);

    $this->actingAs($user)
        ->getJson(route('catalog-allocations.data'))
        ->assertSuccessful()
        ->assertJsonPath('stats.total_batches', 2)
        ->assertJsonPath('stats.total_available', 12)
        ->assertJsonPath('stats.total_allocated', 8)
        ->assertJsonPath('stats.total_remaining', 7);
});
