<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected from the catalog categories index page', function () {
    $this->get(route('catalog-categories.index'))
        ->assertRedirect(route('login'));
});

test('authenticated users can view the compact catalog categories index page', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get(route('catalog-categories.index'))
        ->assertSuccessful()
        ->assertSee('catalog-categories-app', false)
        ->assertSee('space-y-4', false)
        ->assertSee('Category Tree', false)
        ->assertSee('stats.total', false)
        ->assertSee('stats.active', false)
        ->assertSee('stats.inactive', false)
        ->assertSee('stats.roots', false)
        ->assertSee('data-data-url', false)
        ->assertSee(route('catalog-categories.data'), false)
        ->assertSee('v-on:click="openCreateModal(null)"', false)
        ->assertSee('v-model="search"', false)
        ->assertSee('v-model="statusFilter"', false)
        ->assertSee('hover:bg-brand-gold/[0.04]', false)
        ->assertDontSee('<?php', false);
});

test('catalog categories index keeps tree expand filters and modal bindings', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get(route('catalog-categories.index'))
        ->assertSuccessful()
        ->assertSee('toggleRowDetails(row.node.id)', false)
        ->assertSee('isRowDetailsOpen(row.node.id)', false)
        ->assertSee('toggleExpand(row.node.id)', false)
        ->assertSee('expandAll', false)
        ->assertSee('collapseAll', false)
        ->assertSee('openEditModal(row.node)', false)
        ->assertSee('confirmDelete(row.node)', false)
        ->assertSee('v-if="showModal"', false)
        ->assertSee('v-model="form.name"', false);
});
