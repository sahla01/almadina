<?php

use App\Models\Branch;
use App\Models\Country;
use App\Models\Customer;
use App\Models\Salesman;
use App\Models\User;
use App\Models\Visit;
use App\Support\RolesBootstrap;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('director customers api returns customer_type, latitude, and longitude', function () {
    RolesBootstrap::ensureSeeded();

    $country = Country::factory()->create();
    $branch = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true]);

    $directorUser = User::factory()->director()->create([
        'country_id' => $country->id,
        'is_active' => true,
    ]);
    $directorUser->branches()->sync([$branch->id]);

    $salesmanUser = User::factory()->create(['name' => 'John Rep', 'is_active' => true]);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'branch_id' => $branch->id,
        'country_id' => $country->id,
    ]);

    // Customer 1: Has latitude and longitude directly on customer, shop type
    $customerWithCoords = Customer::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'customer_type' => 'shop',
        'latitude' => '25.20484930',
        'longitude' => '55.27078280',
    ]);

    // Customer 2: Has no direct latitude/longitude, individual type, but has a visit with coordinates
    $customerWithVisitCoords = Customer::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'customer_type' => 'individual',
        'latitude' => null,
        'longitude' => null,
    ]);

    Visit::factory()->create([
        'customer_id' => $customerWithVisitCoords->id,
        'salesman_id' => $salesman->id,
        'latitude' => '24.45388400',
        'longitude' => '54.37734380',
        'visit_date' => now(),
    ]);

    // Customer 3: No coordinates at all
    $customerWithoutCoords = Customer::factory()->create([
        'country_id' => $country->id,
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'customer_type' => 'shop',
        'latitude' => null,
        'longitude' => null,
    ]);

    // Test GET /api/director/customers
    $response = $this->actingAs($directorUser, 'api')
        ->getJson('/api/director/customers?period=all')
        ->assertSuccessful();

    $customers = collect($response->json('result.customers'));

    $c1 = $customers->firstWhere('customer_id', $customerWithCoords->id);
    expect($c1)->not->toBeNull()
        ->and($c1['customer_type'])->toBe('shop')
        ->and($c1['latitude'])->toBe(25.2048493)
        ->and($c1['longitude'])->toBe(55.2707828);

    $c2 = $customers->firstWhere('customer_id', $customerWithVisitCoords->id);
    expect($c2)->not->toBeNull()
        ->and($c2['customer_type'])->toBe('individual')
        ->and($c2['latitude'])->toBe(24.453884)
        ->and($c2['longitude'])->toBe(54.3773438);

    $c3 = $customers->firstWhere('customer_id', $customerWithoutCoords->id);
    expect($c3)->not->toBeNull()
        ->and($c3['customer_type'])->toBe('shop')
        ->and($c3['latitude'])->toBeNull()
        ->and($c3['longitude'])->toBeNull();

    // Test filter by customer_type=individual
    $responseIndividual = $this->actingAs($directorUser, 'api')
        ->getJson('/api/director/customers?period=all&customer_type=individual')
        ->assertSuccessful();

    $individualCustomers = collect($responseIndividual->json('result.customers'));
    expect($individualCustomers)->toHaveCount(1)
        ->and($individualCustomers->first()['customer_id'])->toBe($customerWithVisitCoords->id);

    // Test customer details endpoint GET /api/director/customer-details/{customerId}
    $responseDetails = $this->actingAs($directorUser, 'api')
        ->getJson('/api/director/customer-details/'.$customerWithCoords->id)
        ->assertSuccessful();

    expect($responseDetails->json('result.customer.customer_type'))->toBe('shop')
        ->and($responseDetails->json('result.customer.latitude'))->toBe(25.2048493)
        ->and($responseDetails->json('result.customer.longitude'))->toBe(55.2707828)
        ->and($responseDetails->json('result.shop_information.latitude'))->toBe(25.2048493)
        ->and($responseDetails->json('result.shop_information.longitude'))->toBe(55.2707828);
});
