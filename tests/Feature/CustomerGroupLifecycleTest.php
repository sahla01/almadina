<?php

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function customerGroupManager(): User
{
    return User::factory()->superAdmin()->create(['is_active' => true]);
}

test('customer groups with customers cannot be deleted', function () {
    $group = CustomerGroup::factory()->create();
    $customer = Customer::factory()->create([
        'customer_group_id' => $group->id,
    ]);

    $this->actingAs(customerGroupManager())
        ->deleteJson(route('customer-groups.destroy', $group))
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Cannot delete customer group because it has customers assigned. Transfer these customers to another group before deleting the group.');

    $this->assertModelExists($group);
    $this->assertModelExists($customer);
});

test('deactivating a customer group also deactivates its customers', function () {
    $group = CustomerGroup::factory()->create(['is_active' => true]);
    $customers = Customer::factory()->count(2)->create([
        'customer_group_id' => $group->id,
        'status' => 'active',
    ]);

    $this->actingAs(customerGroupManager())
        ->putJson(route('customer-groups.update', $group), [
            'name' => $group->name,
            'description' => $group->description,
            'is_active' => false,
        ])
        ->assertSuccessful()
        ->assertJsonPath('message', 'Customer group deactivated and 2 customer(s) were also made inactive.');

    expect($group->fresh()->is_active)->toBeFalse();
    expect($customers->fresh()->pluck('status')->all())->toBe(['inactive', 'inactive']);
});

test('customer group data includes customer counts for warnings', function () {
    $group = CustomerGroup::factory()->create();
    Customer::factory()->create(['customer_group_id' => $group->id]);

    $this->actingAs(customerGroupManager())
        ->getJson(route('customer-groups.data'))
        ->assertSuccessful()
        ->assertJsonPath('data.0.id', $group->id)
        ->assertJsonPath('data.0.customers_count', 1);
});
