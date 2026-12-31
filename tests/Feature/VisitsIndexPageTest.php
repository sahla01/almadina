<?php

use App\Models\CatalogDispatch;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Salesman;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected from the visits index page', function () {
    $this->get(route('visits.index'))
        ->assertRedirect(route('login'));
});

test('authenticated users can view the compact visits index page', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get(route('visits.index'))
        ->assertSuccessful()
        ->assertSee('visits-dispatches-app', false)
        ->assertSee('overview.total_visits', false)
        ->assertSee('overview.total_dispatches', false)
        ->assertSee('overview.dispatched_quantity', false)
        ->assertSee('overview.customers_reached', false)
        ->assertSee('data-overview-url', false)
        ->assertSee('data-visits-url', false)
        ->assertSee('data-dispatches-url', false)
        ->assertSee(route('visits.overview'), false)
        ->assertSee(route('visits.data'), false)
        ->assertSee(route('visits.dispatches.data'), false)
        ->assertSee('v-on:click="switchTab(\'visits\')"', false)
        ->assertSee('v-on:click="switchTab(\'dispatches\')"', false)
        ->assertSee('toggleVisitRow(visit.id)', false)
        ->assertSee('jumpToVisit(dispatch.visit_code)', false)
        ->assertDontSee('Field activity', false)
        ->assertDontSee('<?php', false);
});

test('visits index keeps expandable rows and advanced filters', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get(route('visits.index'))
        ->assertSuccessful()
        ->assertSee('isVisitRowExpanded(visit.id)', false)
        ->assertSee('visits.showAdvancedFilters', false)
        ->assertSee('dispatches.showAdvancedFilters', false)
        ->assertSee('Catalogs dispatched', false)
        ->assertSee('visitsActiveFilterCount', false)
        ->assertSee('dispatchesActiveFilterCount', false);
});

test('visits and dispatches data expose timezone-aware timestamps for display', function () {
    $user = User::factory()->superAdmin()->create(['is_active' => true]);
    $salesman = Salesman::factory()->create();
    $customer = Customer::factory()->create([
        'customer_group_id' => CustomerGroup::factory(),
        'salesman_id' => $salesman->id,
    ]);
    $timestamp = now()->subDay()->setTime(8, 15);
    $visit = Visit::factory()->create([
        'salesman_id' => $salesman->id,
        'customer_id' => $customer->id,
        'visit_date' => $timestamp,
    ]);
    $dispatch = CatalogDispatch::factory()->create([
        'visit_id' => $visit->id,
        'salesman_id' => $salesman->id,
        'customer_id' => $customer->id,
        'dispatched_at' => $timestamp,
    ]);

    $this->actingAs($user)
        ->getJson(route('visits.data'))
        ->assertSuccessful()
        ->assertJsonPath('data.0.visit_date_iso', $visit->fresh()->visit_date->toJSON());

    $this->actingAs($user)
        ->getJson(route('visits.dispatches.data'))
        ->assertSuccessful()
        ->assertJsonPath('data.0.dispatched_at_iso', $dispatch->fresh()->dispatched_at->toJSON());
});
