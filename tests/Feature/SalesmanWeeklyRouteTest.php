<?php

use App\Models\Branch;
use App\Models\Country;
use App\Models\Route;
use App\Models\Salesman;
use App\Models\SalesmanWeeklyRoute;
use App\Models\User;
use App\Repositories\SalesmanRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function createRouteForBranch(Branch $branch, string $name = 'Douglas Meadow Route'): Route
{
    return Route::query()->create([
        'branch_id' => $branch->id,
        'name' => $name,
        'description' => 'Test route',
        'is_active' => true,
    ]);
}

test('salesmen index page exposes routes for weekly assignment', function () {
    $user = User::factory()->create(['is_active' => true]);
    $branch = Branch::factory()->create();
    createRouteForBranch($branch, 'Gussie Village Route');

    $this->actingAs($user)
        ->get(route('salesmen.index'))
        ->assertSuccessful()
        ->assertSee('data-routes=', false)
        ->assertSee('Weekly route assignment', false)
        ->assertSee('Copy Mon → Fri', false)
        ->assertSee('form.weekly_routes', false);
});

test('salesman show page lists weekly routes read-only and highlights today', function () {
    $user = User::factory()->create(['is_active' => true]);
    $country = Country::factory()->create();
    $branch = Branch::factory()->create(['country_id' => $country->id]);
    $route = createRouteForBranch($branch, 'Kacey Branch Route');

    $salesmanUser = User::factory()->create(['is_active' => true]);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'country_id' => $country->id,
        'branch_id' => $branch->id,
        'hire_date' => now()->subYear(),
    ]);

    $todayIso = (int) now()->dayOfWeekIso;

    SalesmanWeeklyRoute::query()->create([
        'salesman_id' => $salesman->id,
        'day_of_week' => $todayIso,
        'route_id' => $route->id,
    ]);

    $this->actingAs($user)
        ->get(route('salesmen.show', $salesman))
        ->assertSuccessful()
        ->assertSee('Weekly route assignment', false)
        ->assertSee('Beat plan', false)
        ->assertSee('Today', false)
        ->assertSee('Kacey Branch Route', false)
        ->assertSee(route('routes.show', $route), false)
        ->assertDontSee('data-weekly-routes-url', false)
        ->assertDontSee('saveWeeklyRoutes', false)
        ->assertDontSee('Copy Mon → Fri', false)
        ->assertDontSee('Pick a route for each day', false);
});

test('creating a salesman stores weekly route assignments', function () {
    $user = User::factory()->superAdmin()->create(['is_active' => true]);
    $country = Country::factory()->create();
    $branch = Branch::factory()->create(['country_id' => $country->id]);
    $monday = createRouteForBranch($branch, 'Monday Route');
    $friday = createRouteForBranch($branch, 'Friday Route');

    $response = $this->actingAs($user)->post(route('salesmen.store'), [
        'name' => 'Weekly Salesman',
        'email' => 'weekly.sales@example.com',
        'phone' => '971500001111',
        'country_id' => $country->id,
        'branch_id' => $branch->id,
        'password' => 'Password1!',
        'password_confirmation' => 'Password1!',
        'hire_date' => now()->toDateString(),
        'target_customers' => 10,
        'target_catalogs' => 20,
        'target_visits' => 30,
        'is_active' => 1,
        'weekly_routes' => [
            1 => $monday->id,
            2 => null,
            3 => null,
            4 => null,
            5 => $friday->id,
            6 => '',
            7 => null,
        ],
    ]);

    $response->assertCreated();

    $salesman = Salesman::query()->where('employee_code', 'like', 'EMP%')->latest('id')->first();

    expect($salesman)->not->toBeNull();
    expect($salesman->weeklyRoutes)->toHaveCount(2);
    expect($salesman->weeklyRoutes->pluck('route_id', 'day_of_week')->all())->toMatchArray([
        1 => $monday->id,
        5 => $friday->id,
    ]);
});

test('generated employee codes remain unique when ids and codes are out of sequence', function () {
    Salesman::factory()->create(['employee_code' => 'EMP00022']);
    Salesman::factory()->create(['employee_code' => 'EMP00021']);

    expect(app(SalesmanRepository::class)->generateEmployeeCode())->toBe('EMP00023');
});

test('updating salesman weekly routes replaces previous assignments', function () {
    $user = User::factory()->create(['is_active' => true]);
    $country = Country::factory()->create();
    $branch = Branch::factory()->create(['country_id' => $country->id]);
    $oldRoute = createRouteForBranch($branch, 'Old Route');
    $newRoute = createRouteForBranch($branch, 'New Route');

    $salesmanUser = User::factory()->create([
        'name' => 'Route Owner',
        'email' => 'route.owner@example.com',
        'is_active' => true,
    ]);

    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'country_id' => $country->id,
        'branch_id' => $branch->id,
        'hire_date' => now()->subMonths(3),
    ]);

    SalesmanWeeklyRoute::query()->create([
        'salesman_id' => $salesman->id,
        'day_of_week' => 1,
        'route_id' => $oldRoute->id,
    ]);

    $this->actingAs($user)
        ->putJson(route('salesmen.weekly-routes.update', $salesman), [
            'weekly_routes' => [
                1 => null,
                2 => $newRoute->id,
                3 => $newRoute->id,
                4 => null,
                5 => null,
                6 => null,
                7 => null,
            ],
        ])
        ->assertSuccessful()
        ->assertJsonPath('data.weekly_route_map.2', $newRoute->id)
        ->assertJsonPath('data.weekly_route_map.3', $newRoute->id)
        ->assertJsonPath('data.weekly_route_map.1', null);

    expect($salesman->fresh()->weeklyRoutes)->toHaveCount(2);
    expect($salesman->weeklyRoutes()->where('route_id', $oldRoute->id)->exists())->toBeFalse();
});

test('salesmen data endpoint includes weekly_route_map', function () {
    $user = User::factory()->superAdmin()->create(['is_active' => true]);
    $branch = Branch::factory()->create();
    $route = createRouteForBranch($branch, 'Mapped Route');

    $salesman = Salesman::factory()->create([
        'branch_id' => $branch->id,
        'hire_date' => now()->subMonth(),
    ]);

    SalesmanWeeklyRoute::query()->create([
        'salesman_id' => $salesman->id,
        'day_of_week' => 4,
        'route_id' => $route->id,
    ]);

    $this->actingAs($user)
        ->getJson(route('salesmen.data'))
        ->assertSuccessful()
        ->assertJsonPath('data.0.id', $salesman->id)
        ->assertJsonPath('data.0.weekly_route_map.4', $route->id)
        ->assertJsonPath('data.0.weekly_route_map.1', null);
});
