<?php

use App\Models\Salesman;
use App\Models\User;
use App\Models\Visit;
use App\Models\Customer;
use App\Models\CustomerGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('beat planner displays visit times in the application local timezone', function () {
    $user = User::factory()->superAdmin()->create(['is_active' => true]);
    $salesman = Salesman::factory()->create();
    $customer = Customer::factory()->create([
        'customer_group_id' => CustomerGroup::factory(),
        'salesman_id' => $salesman->id,
    ]);

    Visit::factory()->create([
        'salesman_id' => $salesman->id,
        'customer_id' => $customer->id,
        'visit_date' => '2026-09-02 10:04:00',
    ]);

    $this->actingAs($user)
        ->getJson(route('report-beat-planner-data', [
            'salesman_id' => $salesman->id,
            'date' => '2026-09-02',
        ]))
        ->assertSuccessful()
        ->assertJsonPath('stops.0.time', '03:34 PM');
});
