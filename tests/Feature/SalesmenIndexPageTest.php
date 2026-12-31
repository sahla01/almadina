<?php

use App\Models\Branch;
use App\Models\Salesman;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected from the salesmen index page', function () {
    $this->get(route('salesmen.index'))
        ->assertRedirect(route('login'));
});

test('authenticated users can view the compact salesmen index page', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get(route('salesmen.index'))
        ->assertSuccessful()
        ->assertSee('salesmen-app', false)
        ->assertSee('space-y-4', false)
        ->assertSee('All Salesmen', false)
        ->assertSee('stats.total', false)
        ->assertSee('stats.active', false)
        ->assertSee('stats.inactive', false)
        ->assertSee('data-data-url', false)
        ->assertSee(route('salesmen.data'), false)
        ->assertSee('v-on:click="openCreateModal"', false)
        ->assertSee('v-on:click="toggleAdvancedFilters"', false)
        ->assertSee('v-model="search"', false)
        ->assertSee('v-model="statusFilter"', false)
        ->assertSee('hover:bg-brand-gold/[0.04]', false)
        ->assertDontSee('<?php', false);
});

test('salesmen index keeps row expand filters and modal bindings', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get(route('salesmen.index'))
        ->assertSuccessful()
        ->assertSee('toggleRow(salesman.id)', false)
        ->assertSee('isRowExpanded(salesman.id)', false)
        ->assertSee('showAdvancedFilters', false)
        ->assertSee('activeFilterCount', false)
        ->assertSee('openEditModal(salesman)', false)
        ->assertSee('confirmDelete(salesman)', false)
        ->assertSee('toggleActive(salesman)', false)
        ->assertSee('v-if="showModal"', false)
        ->assertSee('v-model="form.name"', false)
        ->assertSee('Weekly route assignment', false)
        ->assertSee('filterBranches', false)
        ->assertSee('onCountryFilterChange', false)
        ->assertSee('copyMondayToWeekdays', false);
});

test('salesmen data endpoint can be filtered by branch_id', function () {
    $superAdmin = User::factory()->superAdmin()->create(['is_active' => true]);
    $branchA = Branch::factory()->create(['name' => 'Branch Alpha']);
    $branchB = Branch::factory()->create(['name' => 'Branch Beta']);

    $salesmanA = Salesman::factory()->create([
        'branch_id' => $branchA->id,
    ]);
    $salesmanB = Salesman::factory()->create([
        'branch_id' => $branchB->id,
    ]);

    $this->actingAs($superAdmin)
        ->getJson(route('salesmen.data', ['branch_id' => $branchA->id]))
        ->assertSuccessful()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $salesmanA->id);

    $this->actingAs($superAdmin)
        ->getJson(route('salesmen.data', ['branch_id' => $branchB->id]))
        ->assertSuccessful()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $salesmanB->id);
});
