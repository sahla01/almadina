<?php

use App\Models\Country;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Salesman;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('customers can share a VAT number when created', function () {
    $user = User::factory()->superAdmin()->create(['is_active' => true]);
    CustomerGroup::factory()->create();
    $existingCustomer = Customer::factory()->create([
        'vat_number' => 'VAT12345678',
    ]);

    $this->actingAs($user)
        ->postJson(route('customers.store'), [
            'customer_type' => 'individual',
            'name' => 'Second Shop',
            'shop_name' => 'Second Shop',
            'phone' => '971501234567',
            'vat_number' => $existingCustomer->vat_number,
            'address' => 'Main Street',
            'country_id' => Country::factory()->create()->id,
            'salesman_id' => Salesman::factory()->create()->id,
            'customer_group_id' => CustomerGroup::factory()->create()->id,
            'status' => 'active',
        ])
        ->assertCreated()
        ->assertJsonPath('data.vat_number', $existingCustomer->vat_number);

    expect(Customer::query()->where('vat_number', $existingCustomer->vat_number)->count())->toBe(2);
});

test('customers can share a VAT number when updated', function () {
    $user = User::factory()->superAdmin()->create(['is_active' => true]);
    CustomerGroup::factory()->create();
    $existingCustomer = Customer::factory()->create([
        'vat_number' => 'VAT12345678',
    ]);
    $customer = Customer::factory()->create([
        'vat_number' => 'VAT87654321',
    ]);

    $this->actingAs($user)
        ->putJson(route('customers.update', $customer), [
            'customer_type' => 'individual',
            'name' => $customer->name,
            'shop_name' => $customer->shop_name,
            'phone' => '971501234568',
            'vat_number' => $existingCustomer->vat_number,
            'address' => $customer->address,
            'country_id' => $customer->country_id,
            'salesman_id' => $customer->salesman_id,
            'customer_group_id' => $customer->customer_group_id,
            'status' => $customer->status,
        ])
        ->assertSuccessful()
        ->assertJsonPath('data.vat_number', $existingCustomer->vat_number);
});
