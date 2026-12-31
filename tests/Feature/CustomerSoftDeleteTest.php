<?php

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('deleting a customer soft deletes it and preserves visit history', function () {
    $customer = Customer::factory()->create([
        'customer_group_id' => CustomerGroup::factory(),
    ]);
    $visit = Visit::factory()->create([
        'customer_id' => $customer->id,
    ]);
    $admin = User::factory()->superAdmin()->create(['is_active' => true]);

    $this->actingAs($admin)
        ->deleteJson(route('customers.destroy', $customer))
        ->assertSuccessful()
        ->assertJsonPath('message', 'Customer deleted successfully.');

    expect($customer->fresh()->trashed())->toBeTrue()
        ->and(Visit::find($visit->id)->customer->id)->toBe($customer->id);
});
