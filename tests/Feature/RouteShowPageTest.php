<?php

use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Route;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected from the route show page', function () {
    $branch = Branch::factory()->create();
    $route = Route::query()->create([
        'branch_id' => $branch->id,
        'name' => 'Downtown Route',
        'description' => 'Central shops',
        'is_active' => true,
    ]);

    $this->get(route('routes.show', $route))
        ->assertRedirect(route('login'));
});

test('authenticated users can view the route directions page', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $branch = Branch::factory()->create(['name' => 'Dubai Central']);
    $group = CustomerGroup::factory()->create(['name' => 'Premium Retail']);

    $route = Route::query()->create([
        'branch_id' => $branch->id,
        'name' => 'Kacey Branch Route',
        'description' => 'Primary city coverage',
        'is_active' => true,
    ]);

    Customer::factory()->create([
        'name' => 'Batz LLC',
        'code' => 'CUS-15281',
        'route_id' => $route->id,
        'customer_group_id' => $group->id,
        'status' => 'active',
        'latitude' => 25.20480000,
        'longitude' => 55.27080000,
        'phone' => '538443022',
        'contact_person' => 'Alex Batz',
        'city' => 'Dubai',
    ]);

    Customer::factory()->create([
        'name' => 'Herzog OHara',
        'code' => 'CUS-30705',
        'route_id' => $route->id,
        'customer_group_id' => $group->id,
        'status' => 'inactive',
        'latitude' => null,
        'longitude' => null,
    ]);

    $this->actingAs($user)
        ->get(route('routes.show', $route))
        ->assertSuccessful()
        ->assertSee('route-show-app', false)
        ->assertSee('Kacey Branch Route', false)
        ->assertSee('Dubai Central', false)
        ->assertSee('Route directions', false)
        ->assertSee('Route customers', false)
        ->assertSee('Batz LLC', false)
        ->assertSee('CUS-15281', false)
        ->assertDontSee('Herzog OHara', false)
        ->assertSee('Open in Google Maps', false)
        ->assertSee('id="route-directions-map"', false)
        ->assertSee('data-customers=', false)
        ->assertDontSee('<?php', false);
});

test('route show page excludes inactive customers from the customer list', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $branch = Branch::factory()->create();
    $route = Route::query()->create([
        'branch_id' => $branch->id,
        'name' => 'Active Only Route',
        'is_active' => true,
    ]);

    Customer::factory()->create([
        'name' => 'Visible Active Shop',
        'code' => 'ACT-001',
        'route_id' => $route->id,
        'customer_group_id' => CustomerGroup::factory(),
        'status' => 'active',
    ]);

    Customer::factory()->create([
        'name' => 'Hidden Inactive Shop',
        'code' => 'INA-001',
        'route_id' => $route->id,
        'customer_group_id' => CustomerGroup::factory(),
        'status' => 'inactive',
    ]);

    $this->actingAs($user)
        ->get(route('routes.show', $route))
        ->assertSuccessful()
        ->assertSee('Visible Active Shop', false)
        ->assertSee('ACT-001', false)
        ->assertDontSee('Hidden Inactive Shop', false)
        ->assertDontSee('INA-001', false);
});

test('route show page includes mapped customer coordinates for directions', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $branch = Branch::factory()->create();
    $route = Route::query()->create([
        'branch_id' => $branch->id,
        'name' => 'Mapped Route',
        'is_active' => true,
    ]);

    Customer::factory()->create([
        'name' => 'Geo Shop',
        'code' => 'GEO-001',
        'route_id' => $route->id,
        'customer_group_id' => CustomerGroup::factory(),
        'latitude' => 25.19720000,
        'longitude' => 55.27440000,
        'status' => 'active',
    ]);

    $response = $this->actingAs($user)
        ->get(route('routes.show', $route))
        ->assertSuccessful();

    $response->assertSee('Geo Shop', false);
    $response->assertSee('25.1972', false);
    $response->assertSee('55.2744', false);
});
