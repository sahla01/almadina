<?php

use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Salesman;
use App\Models\User;
use App\Models\Visit;
use App\Support\RolesBootstrap;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('director can fetch customers under a salesman using salesman-customers api', function () {
    RolesBootstrap::ensureSeeded();

    $branch = Branch::factory()->create(['is_active' => true]);
    $director = User::factory()->director()->create([
        'is_active' => true,
        'branch_id' => $branch->id,
    ]);
    $director->branches()->sync([$branch->id]);

    $salesmanUser = User::factory()->create([
        'name' => 'SHANA',
        'is_active' => true,
        'branch_id' => $branch->id,
    ]);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'employee_code' => 'EMP00020',
        'branch_id' => $branch->id,
        'is_active' => true,
    ]);

    $customerGroup = CustomerGroup::factory()->create();

    $customer1 = Customer::factory()->create([
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'name' => 'John Customer',
        'shop_name' => 'AL MADINA TEXTILES',
        'code' => 'CUST001',
        'phone' => '9876543210',
        'status' => 'active',
        'customer_group_id' => $customerGroup->id,
    ]);

    $customer2 = Customer::factory()->create([
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'name' => 'Bob Customer',
        'shop_name' => 'ROYAL FASHIONS',
        'code' => 'CUST002',
        'phone' => '9876543211',
        'status' => 'inactive',
        'customer_group_id' => $customerGroup->id,
    ]);

    Visit::factory()->create([
        'customer_id' => $customer1->id,
        'salesman_id' => $salesman->id,
        'visit_date' => now()->subDays(2),
    ]);

    // 1. Fetch by /api/salesman-customers/{id}
    $response = $this->actingAs($director, 'api')
        ->getJson("/api/salesman-customers/{$salesman->id}")
        ->assertSuccessful()
        ->assertJsonPath('status', true)
        ->assertJsonPath('result.salesman.salesman_id', $salesman->id)
        ->assertJsonPath('result.salesman.employee_code', 'EMP00020')
        ->assertJsonPath('result.salesman.name', 'SHANA')
        ->assertJsonPath('result.summary.total_customers', 2)
        ->assertJsonPath('result.summary.active_customers', 1)
        ->assertJsonPath('result.summary.inactive_customers', 1)
        ->assertJsonPath('result.total', 2);

    expect($response->json('result.customers'))->toHaveCount(2);

    // 2. Fetch by route aliases: /api/salesman-details/{id}/customers
    $this->actingAs($director, 'api')
        ->getJson("/api/salesman-details/{$salesman->id}/customers")
        ->assertSuccessful()
        ->assertJsonPath('result.salesman.salesman_id', $salesman->id);

    // 3. Fetch by route aliases: /api/salesman/{id}/customers
    $this->actingAs($director, 'api')
        ->getJson("/api/salesman/{$salesman->id}/customers")
        ->assertSuccessful()
        ->assertJsonPath('result.salesman.salesman_id', $salesman->id);

    // 4. Fetch by director prefix: /api/director/salesman/{id}/customers
    $this->actingAs($director, 'api')
        ->getJson("/api/director/salesman/{$salesman->id}/customers")
        ->assertSuccessful()
        ->assertJsonPath('result.salesman.salesman_id', $salesman->id);

    // 5. Test search filter
    $searchResponse = $this->actingAs($director, 'api')
        ->getJson("/api/salesman-customers/{$salesman->id}?search=ROYAL")
        ->assertSuccessful()
        ->assertJsonPath('result.total', 1)
        ->assertJsonPath('result.customers.0.customer_id', $customer2->id);

    // 6. Test status filter
    $statusResponse = $this->actingAs($director, 'api')
        ->getJson("/api/salesman-customers/{$salesman->id}?status=active")
        ->assertSuccessful()
        ->assertJsonPath('result.total', 1)
        ->assertJsonPath('result.customers.0.customer_id', $customer1->id);

    // 7. Test invalid salesman returns not found
    $this->actingAs($director, 'api')
        ->getJson('/api/salesman-customers/999999')
        ->assertSuccessful()
        ->assertJsonPath('status', false)
        ->assertJsonPath('message', 'Salesman not found.');
});
