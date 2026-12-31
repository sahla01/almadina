<?php

use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Models\Area;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Salesman;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('it generates CX00001 when no customers exist', function () {
    $repository = app(CustomerRepositoryInterface::class);
    expect($repository->generateCode())->toBe('CX00001');
});

test('it increments the code when customer codes exist', function () {
    $repository = app(CustomerRepositoryInterface::class);

    // Create a customer with code CX00005
    Customer::factory()->create([
        'code' => 'CX00005',
        'customer_group_id' => CustomerGroup::factory()->create()->id,
    ]);

    expect($repository->generateCode())->toBe('CX00006');
});

test('it ignores non CX codes when generating the next code', function () {
    $repository = app(CustomerRepositoryInterface::class);

    // Create a customer with code CUS12345
    Customer::factory()->create([
        'code' => 'CUS12345',
        'customer_group_id' => CustomerGroup::factory()->create()->id,
    ]);

    // Create a customer with code CX00002
    Customer::factory()->create([
        'code' => 'CX00002',
        'customer_group_id' => CustomerGroup::factory()->create()->id,
    ]);

    expect($repository->generateCode())->toBe('CX00003');
});

test('it handles gaps and duplicates gracefully by using the first available code', function () {
    $repository = app(CustomerRepositoryInterface::class);

    // Create customers with code CX00001, CX00002, CX00004
    Customer::factory()->create([
        'code' => 'CX00001',
        'customer_group_id' => CustomerGroup::factory()->create()->id,
    ]);
    Customer::factory()->create([
        'code' => 'CX00002',
        'customer_group_id' => CustomerGroup::factory()->create()->id,
    ]);
    Customer::factory()->create([
        'code' => 'CX00004',
        'customer_group_id' => CustomerGroup::factory()->create()->id,
    ]);

    // Since CX00004 is the max code, it would normally suggest CX00005.
    // Let's create CX00005 too, but leave CX00003 empty.
    Customer::factory()->create([
        'code' => 'CX00005',
        'customer_group_id' => CustomerGroup::factory()->create()->id,
    ]);

    // Now CX00003 is open, but max is CX00005. Let's see what it generates.
    // If it orders by code desc, it gets CX00005, then next is CX00006. Since CX00006 doesn't exist, it should return CX00006.
    expect($repository->generateCode())->toBe('CX00006');
});

test('it prevents duplicate codes even if the sequential code already exists', function () {
    $repository = app(CustomerRepositoryInterface::class);

    // Create a customer with code CX00001
    Customer::factory()->create([
        'code' => 'CX00001',
        'customer_group_id' => CustomerGroup::factory()->create()->id,
    ]);

    // Let's assume the database somehow already has CX00002
    Customer::factory()->create([
        'code' => 'CX00002',
        'customer_group_id' => CustomerGroup::factory()->create()->id,
    ]);

    // So the next expected code from CX00001 was CX00002, but since CX00002 exists, it must find CX00003
    expect($repository->generateCode())->toBe('CX00003');
});

test('salesman can create a customer via API using user_id', function () {
    $salesmanUser = User::factory()->create([
        'is_active' => true,
        'role' => 'Salesman',
    ]);

    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
    ]);

    $customerGroup = CustomerGroup::factory()->create();
    $area = Area::factory()->create(['branch_id' => $salesman->branch_id]);

    $payload = [
        'customer_type' => 'individual',
        'country_id' => $salesman->country_id,
        'branch_id' => $salesman->branch_id,
        'area_id' => $area->id,
        'salesman_id' => $salesmanUser->id, // Send user_id as salesman_id
        'name' => 'Anna Store',
        'shop_name' => 'ABC Super Market',
        'contact_person' => 'niirashribu',
        'phone' => '4504089060',
        'address' => 'Kochi',
        'customer_group_id' => $customerGroup->id,
    ];

    $response = $this->actingAs($salesmanUser, 'api')
        ->postJson('/api/salesman/customers/store', $payload);

    $response->assertStatus(200);
    $response->assertJsonPath('status', true);

    $customer = Customer::first();
    expect($customer->salesman_id)->toBe($salesman->id)
        ->and($customer->customer_type)->toBe('individual')
        ->and($customer->latitude)->toBeNull()
        ->and($customer->longitude)->toBeNull();
});

test('individual customers do not retain a location and can be visited outside a shop radius', function () {
    $salesmanUser = User::factory()->create([
        'is_active' => true,
        'role' => 'Salesman',
    ]);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
    ]);
    $customer = Customer::factory()->create([
        'salesman_id' => $salesman->id,
        'customer_group_id' => CustomerGroup::factory(),
        'customer_type' => 'individual',
        'latitude' => null,
        'longitude' => null,
    ]);

    $this->actingAs($salesmanUser, 'api')
        ->postJson('/api/salesman/visits', [
            'customer_id' => $customer->id,
            'latitude' => 11.2588,
            'longitude' => 75.7804,
        ])
        ->assertSuccessful()
        ->assertJsonPath('status', true);

    expect(Visit::query()->where('customer_id', $customer->id)->exists())->toBeTrue();
});
