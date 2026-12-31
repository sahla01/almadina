<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected from the catalogs index page', function () {
    $this->get(route('catalogs.index'))
        ->assertRedirect(route('login'));
});

test('authenticated users can view the compact catalogs index page', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get(route('catalogs.index'))
        ->assertSuccessful()
        ->assertSee('catalogs-app', false)
        ->assertSee('space-y-4', false)
        ->assertSee('Catalog List', false)
        ->assertSee('stats.total', false)
        ->assertSee('stats.active', false)
        ->assertSee('stats.inactive', false)
        ->assertSee('stats.categories', false)
        ->assertSee('data-data-url', false)
        ->assertSee(route('catalogs.data'), false)
        ->assertSee('v-on:click="openCreateModal"', false)
        ->assertSee('v-on:click="toggleAdvancedFilters"', false)
        ->assertSee('v-model="search"', false)
        ->assertSee('v-model="statusFilter"', false)
        ->assertSee('hover:bg-brand-gold/[0.04]', false)
        ->assertDontSee('<?php', false);
});

test('catalogs index keeps row expand filters and modal bindings', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get(route('catalogs.index'))
        ->assertSuccessful()
        ->assertSee('toggleRow(catalog.id)', false)
        ->assertSee('isRowExpanded(catalog.id)', false)
        ->assertSee('showAdvancedFilters', false)
        ->assertSee('activeFilterCount', false)
        ->assertSee('/catalogs/${catalog.id}', false)
        ->assertSee('View details', false)
        ->assertSee('openEditModal(catalog)', false)
        ->assertSee('confirmDeleteCatalog(catalog)', false)
        ->assertSee('v-if="showModal"', false)
        ->assertSee('v-model="form.name"', false)
        ->assertSee('PNG, JPG, WEBP or PDF up to 8MB', false)
        ->assertSee('application/pdf', false)
        ->assertSee('imageIsPdf', false);
});
