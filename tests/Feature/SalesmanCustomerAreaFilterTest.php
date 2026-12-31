<?php

use App\Models\Area;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Salesman;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('salesman customer list filters by area id and supports area name fallback', function () {
    $user = User::factory()->create(['role' => 'SalesMen']);
    $salesman = Salesman::factory()->create(['user_id' => $user->id]);
    $customerGroup = CustomerGroup::factory()->create();
    $targetArea = Area::factory()->create(['name' => 'AL BARSHA']);
    $otherArea = Area::factory()->create(['name' => 'AL QOUZ']);

    $targetCustomer = Customer::factory()->create([
        'salesman_id' => $salesman->id,
        'area_id' => $targetArea->id,
        'customer_group_id' => $customerGroup->id,
    ]);
    Customer::factory()->create([
        'salesman_id' => $salesman->id,
        'area_id' => $otherArea->id,
        'customer_group_id' => $customerGroup->id,
    ]);

    $this->actingAs($user, 'api')
        ->getJson('/api/salesman/customers?area_id='.$targetArea->id.'&area=AL%20BARSHA&page=1')
        ->assertSuccessful()
        ->assertJsonPath('result.total_customers', 1)
        ->assertJsonPath('result.customers.0.customer_id', $targetCustomer->id);

    $this->actingAs($user, 'api')
        ->getJson('/api/salesman/customers?area=AL%20QOUZ&page=1')
        ->assertSuccessful()
        ->assertJsonPath('result.total_customers', 1)
        ->assertJsonPath('result.customers.0.area', 'AL QOUZ');
});

test('salesman customer list returns all customers in the requested area regardless of salesman_id', function () {
    $user = User::factory()->create(['role' => 'SalesMen']);
    $salesman = Salesman::factory()->create(['user_id' => $user->id]);
    $otherSalesman = Salesman::factory()->create();

    $area = Area::factory()->create(['name' => 'DEIRA']);
    $salesman->areas()->attach($area->id);
    $customerGroup = CustomerGroup::factory()->create();

    $cust1 = Customer::factory()->create([
        'salesman_id' => $salesman->id,
        'area_id' => $area->id,
        'customer_group_id' => $customerGroup->id,
    ]);
    $cust2 = Customer::factory()->create([
        'salesman_id' => $otherSalesman->id,
        'area_id' => $area->id,
        'customer_group_id' => $customerGroup->id,
    ]);
    $cust3 = Customer::factory()->create([
        'salesman_id' => null,
        'area_id' => $area->id,
        'customer_group_id' => $customerGroup->id,
    ]);

    $response = $this->actingAs($user, 'api')
        ->getJson('/api/salesman/customers?area_id='.$area->id)
        ->assertSuccessful();

    $response->assertJsonPath('result.total_customers', 3);
    $customerIds = collect($response->json('result.customers'))->pluck('customer_id')->all();
    expect($customerIds)->toEqualCanonicalizing([$cust1->id, $cust2->id, $cust3->id]);
});

test('salesman customer list returns customers in assigned areas when no area filter is provided', function () {
    $user = User::factory()->create(['role' => 'SalesMen']);
    $salesman = Salesman::factory()->create(['user_id' => $user->id]);
    $otherSalesman = Salesman::factory()->create();

    $assignedArea = Area::factory()->create(['name' => 'JUMEIRAH']);
    $unassignedArea = Area::factory()->create(['name' => 'BUR DUBAI']);
    $customerGroup = CustomerGroup::factory()->create();

    $salesman->areas()->attach($assignedArea->id);

    // Customer in assigned area belonging to another salesman
    $custInAssignedArea = Customer::factory()->create([
        'salesman_id' => $otherSalesman->id,
        'area_id' => $assignedArea->id,
        'customer_group_id' => $customerGroup->id,
    ]);

    // Customer directly assigned to this salesman in unassigned area
    $custDirect = Customer::factory()->create([
        'salesman_id' => $salesman->id,
        'area_id' => $unassignedArea->id,
        'customer_group_id' => $customerGroup->id,
    ]);

    // Customer in unassigned area belonging to someone else
    Customer::factory()->create([
        'salesman_id' => $otherSalesman->id,
        'area_id' => $unassignedArea->id,
        'customer_group_id' => $customerGroup->id,
    ]);

    $response = $this->actingAs($user, 'api')
        ->getJson('/api/salesman/customers')
        ->assertSuccessful();

    $response->assertJsonPath('result.total_customers', 2);
    $customerIds = collect($response->json('result.customers'))->pluck('customer_id')->all();
    expect($customerIds)->toEqualCanonicalizing([$custInAssignedArea->id, $custDirect->id]);
});

test('customer areas endpoint includes assigned areas from pivot table', function () {
    $user = User::factory()->create(['role' => 'SalesMen']);
    $salesman = Salesman::factory()->create(['user_id' => $user->id]);
    $assignedArea = Area::factory()->create(['name' => 'ASSIGNED AREA', 'is_active' => true]);

    $salesman->areas()->attach($assignedArea->id);

    $response = $this->actingAs($user, 'api')
        ->getJson('/api/salesman/customer-areas')
        ->assertSuccessful();

    $areaIds = collect($response->json('data'))->pluck('id')->all();
    expect($areaIds)->toContain($assignedArea->id);
});
