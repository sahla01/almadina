<?php

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Salesman;
use App\Models\User;
use App\Models\Visit;
use App\Services\CustomerService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('customer performance report retains previous salesman until next entry occurs', function () {
    $admin = User::factory()->superAdmin()->create([
        'is_active' => true,
    ]);

    $salesmanAUser = User::factory()->create(['name' => 'JAWAD', 'is_active' => true]);
    $salesmanA = Salesman::factory()->create(['user_id' => $salesmanAUser->id]);

    $salesmanBUser = User::factory()->create(['name' => 'Playstore Tester', 'is_active' => true]);
    $salesmanB = Salesman::factory()->create(['user_id' => $salesmanBUser->id]);

    $customerGroup = CustomerGroup::factory()->create();

    // 1. Customer created with Salesman A
    $customerService = app(CustomerService::class);
    $customer = $customerService->create([
        'country_id' => $salesmanA->country_id,
        'branch_id' => $salesmanA->branch_id,
        'customer_group_id' => $customerGroup->id,
        'salesman_id' => $salesmanA->id,
        'name' => 'NEETHU',
        'shop_name' => 'NEETHU SHOP',
        'phone' => '8368686883',
        'address' => 'Test Address',
    ], $admin->id);

    expect($customer->salesman_id)->toBe($salesmanA->id);
    expect($customer->last_entry_salesman_id)->toBe($salesmanA->id);

    // Initial check in Customer Performance Report: Salesman is JAWAD
    $response = $this->actingAs($admin)
        ->getJson(route('report-customer-performance-details', [
            'customer_id' => $customer->id,
        ]))
        ->assertSuccessful();

    $items = $response->json('data');
    expect($items)->toHaveCount(1);
    expect($items[0]['salesman'])->toBe('JAWAD');

    // 2. Admin edits customer and changes salesman to Salesman B (Playstore Tester)
    $customerService->update($customer, [
        'country_id' => $customer->country_id,
        'branch_id' => $customer->branch_id,
        'customer_group_id' => $customerGroup->id,
        'salesman_id' => $salesmanB->id,
        'name' => 'NEETHU',
        'shop_name' => 'NEETHU SHOP',
        'phone' => '8368686883',
        'address' => 'Test Address',
    ]);

    $customer->refresh();
    // In customers table, salesman_id is now Salesman B so Salesman B sees it in their app
    expect($customer->salesman_id)->toBe($salesmanB->id);
    // But last_entry_salesman_id is still Salesman A
    expect($customer->last_entry_salesman_id)->toBe($salesmanA->id);

    // In Customer Performance Report, salesman MUST STILL BE JAWAD!
    $responseAfterUpdate = $this->actingAs($admin)
        ->getJson(route('report-customer-performance-details', [
            'customer_id' => $customer->id,
        ]))
        ->assertSuccessful();

    $itemsAfterUpdate = $responseAfterUpdate->json('data');
    expect($itemsAfterUpdate[0]['salesman'])->toBe('JAWAD');

    // 3. Next entry comes: Salesman B visits the customer
    Visit::factory()->create([
        'customer_id' => $customer->id,
        'salesman_id' => $salesmanB->id,
        'visit_date' => now(),
    ]);
    $customer->recordSalesmanEntry($salesmanB->id);

    $customer->refresh();
    expect($customer->last_entry_salesman_id)->toBe($salesmanB->id);

    // Now Customer Performance Report changes to Salesman B (Playstore Tester)!
    $responseAfterVisit = $this->actingAs($admin)
        ->getJson(route('report-customer-performance-details', [
            'customer_id' => $customer->id,
        ]))
        ->assertSuccessful();

    $itemsAfterVisit = $responseAfterVisit->json('data');
    expect($itemsAfterVisit[0]['salesman'])->toBe('Playstore Tester');
    expect($itemsAfterVisit[0]['visits_count'])->toBe(1);
});
