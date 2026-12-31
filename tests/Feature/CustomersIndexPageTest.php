<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected from the customers index page', function () {
    $this->get(route('customers.index'))
        ->assertRedirect(route('login'));
});

test('authenticated users can view the compact customers index page', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get(route('customers.index'))
        ->assertSuccessful()
        ->assertSee('customers-app', false)
        ->assertSee('space-y-4', false)
        ->assertSee('All Customers', false)
        ->assertSee('stats.total', false)
        ->assertSee('stats.active', false)
        ->assertSee('stats.inactive', false)
        ->assertSee('data-data-url', false)
        ->assertSee(route('customers.data'), false)
        ->assertSee('v-on:click="openCreateModal"', false)
        ->assertSee('v-on:click="toggleAdvancedFilters"', false)
        ->assertSee('v-model="search"', false)
        ->assertSee('v-model="statusFilter"', false)
        ->assertSee('hover:bg-brand-gold/[0.04]', false)
        ->assertDontSee('<?php', false);
});

test('customers index keeps row expand filters and modal bindings', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get(route('customers.index'))
        ->assertSuccessful()
        ->assertSee('toggleRow(customer.id)', false)
        ->assertSee('isRowExpanded(customer.id)', false)
        ->assertSee('showAdvancedFilters', false)
        ->assertSee('activeFilterCount', false)
        ->assertSee('openEditModal(customer)', false)
        ->assertSee('handleDelete(customer)', false)
        ->assertSee('v-if="showModal"', false)
        ->assertSee('v-model="form.name"', false);
});
