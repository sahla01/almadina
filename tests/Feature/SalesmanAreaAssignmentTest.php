<?php

use App\Models\Area;
use App\Models\Branch;
use App\Models\Country;
use App\Models\CustomerGroup;
use App\Models\Role;
use App\Models\Salesman;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function createSalesmanTestUser(): User
{
    $role = Role::firstOrCreate(
        ['slug' => Role::SUPER_ADMIN_SLUG],
        ['name' => 'Super Admin', 'is_system' => true, 'is_active' => true]
    );

    return User::factory()->create([
        'is_active' => true,
        'role' => 'Super Admin',
        'role_id' => $role->id,
    ]);
}

test('salesmen index page exposes areas dataset and area selection field', function () {
    $user = createSalesmanTestUser();
    $branch = Branch::factory()->create();
    Area::factory()->create(['branch_id' => $branch->id, 'name' => 'Downtown Area', 'is_active' => true]);

    $this->actingAs($user)
        ->get(route('salesmen.index'))
        ->assertSuccessful()
        ->assertSee('data-areas=', false)
        ->assertSee('Areas', false);
});

test('store salesman saves assigned area_ids in area_salesman pivot table', function () {
    $user = createSalesmanTestUser();
    $country = Country::factory()->create(['is_active' => true]);
    $branch = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true]);
    $area1 = Area::factory()->create(['branch_id' => $branch->id, 'country_id' => $country->id, 'is_active' => true]);
    $area2 = Area::factory()->create(['branch_id' => $branch->id, 'country_id' => $country->id, 'is_active' => true]);

    $payload = [
        'name' => 'Test Salesman',
        'email' => 'salesman_test@example.com',
        'phone' => '1234567890',
        'country_id' => $country->id,
        'branch_id' => $branch->id,
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
        'hire_date' => now()->toDateString(),
        'target_customers' => 10,
        'target_catalogs' => 20,
        'target_visits' => 30,
        'is_active' => true,
        'area_ids' => [$area1->id, $area2->id],
    ];

    $response = $this->actingAs($user)->postJson(route('salesmen.store'), $payload);
    $response->assertCreated();

    $salesman = Salesman::query()->where('employee_code', $response->json('data.employee_code'))->firstOrFail();

    expect($salesman->areas)->toHaveCount(2);
    expect($salesman->areas->pluck('id')->all())->toEqualCanonicalizing([$area1->id, $area2->id]);

    $this->assertDatabaseHas('area_salesman', [
        'salesman_id' => $salesman->id,
        'area_id' => $area1->id,
    ]);
    $this->assertDatabaseHas('area_salesman', [
        'salesman_id' => $salesman->id,
        'area_id' => $area2->id,
    ]);
});

test('update salesman syncs assigned area_ids in area_salesman pivot table', function () {
    $user = createSalesmanTestUser();
    $country = Country::factory()->create(['is_active' => true]);
    $branch = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true]);
    $area1 = Area::factory()->create(['branch_id' => $branch->id, 'country_id' => $country->id, 'is_active' => true]);
    $area2 = Area::factory()->create(['branch_id' => $branch->id, 'country_id' => $country->id, 'is_active' => true]);
    $area3 = Area::factory()->create(['branch_id' => $branch->id, 'country_id' => $country->id, 'is_active' => true]);

    $salesmanUser = User::factory()->create(['is_active' => true]);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);
    $salesman->areas()->sync([$area1->id, $area2->id]);

    $payload = [
        'name' => $salesmanUser->name,
        'email' => $salesmanUser->email,
        'phone' => '9876543210',
        'country_id' => $country->id,
        'branch_id' => $branch->id,
        'is_active' => true,
        'area_ids' => [$area2->id, $area3->id],
    ];

    $response = $this->actingAs($user)->putJson(route('salesmen.update', $salesman), $payload);
    $response->assertOk();

    $salesman->refresh();
    expect($salesman->areas)->toHaveCount(2);
    expect($salesman->areas->pluck('id')->all())->toEqualCanonicalizing([$area2->id, $area3->id]);

    $this->assertDatabaseMissing('area_salesman', [
        'salesman_id' => $salesman->id,
        'area_id' => $area1->id,
    ]);
    $this->assertDatabaseHas('area_salesman', [
        'salesman_id' => $salesman->id,
        'area_id' => $area3->id,
    ]);
});

test('salesman data endpoint returns area_ids and areas', function () {
    $user = createSalesmanTestUser();
    $country = Country::factory()->create(['is_active' => true]);
    $branch = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true]);
    $area = Area::factory()->create(['branch_id' => $branch->id, 'country_id' => $country->id, 'is_active' => true]);

    $salesmanUser = User::factory()->create(['is_active' => true]);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);
    $salesman->areas()->sync([$area->id]);

    $response = $this->actingAs($user)->getJson(route('salesmen.data'));
    $response->assertOk();

    $item = collect($response->json('data'))->firstWhere('id', $salesman->id);
    expect($item)->not->toBeNull();
    expect($item['area_ids'])->toBe([$area->id]);
    expect($item['areas'])->toHaveCount(1);
    expect($item['areas'][0]['id'])->toBe($area->id);
});

test('salesman data endpoint filters by assigned area', function () {
    $user = createSalesmanTestUser();
    $country = Country::factory()->create(['is_active' => true]);
    $branch = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true]);
    $areaA = Area::factory()->create(['branch_id' => $branch->id, 'country_id' => $country->id, 'is_active' => true, 'name' => 'Area A']);
    $areaB = Area::factory()->create(['branch_id' => $branch->id, 'country_id' => $country->id, 'is_active' => true, 'name' => 'Area B']);

    $salesmanUserA = User::factory()->create(['is_active' => true]);
    $salesmanA = Salesman::factory()->create([
        'user_id' => $salesmanUserA->id,
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);
    $salesmanA->areas()->sync([$areaA->id]);

    $salesmanUserB = User::factory()->create(['is_active' => true]);
    $salesmanB = Salesman::factory()->create([
        'user_id' => $salesmanUserB->id,
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);
    $salesmanB->areas()->sync([$areaB->id]);

    $response = $this->actingAs($user)->getJson(route('salesmen.data', ['area_id' => $areaA->id]));

    $response->assertOk();
    $ids = collect($response->json('data'))->pluck('id')->all();
    expect($ids)->toContain($salesmanA->id)
        ->and($ids)->not->toContain($salesmanB->id);
});

test('salesman show page displays assigned areas', function () {
    $user = createSalesmanTestUser();
    $country = Country::factory()->create(['is_active' => true]);
    $branch = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true]);
    $area = Area::factory()->create(['branch_id' => $branch->id, 'country_id' => $country->id, 'name' => 'Al Barsha Area', 'is_active' => true]);

    $salesmanUser = User::factory()->create(['is_active' => true]);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);
    $salesman->areas()->sync([$area->id]);

    $this->actingAs($user)
        ->get(route('salesmen.show', $salesman))
        ->assertSuccessful()
        ->assertSee('Areas', false)
        ->assertSee('Al Barsha Area', false);
});

test('salesman only sees assigned areas when querying areas or customer-areas APIs', function () {
    $country = Country::factory()->create(['is_active' => true]);
    $branch = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true]);
    $assignedArea = Area::factory()->create(['branch_id' => $branch->id, 'country_id' => $country->id, 'name' => 'Assigned Area', 'is_active' => true]);
    $unassignedArea = Area::factory()->create(['branch_id' => $branch->id, 'country_id' => $country->id, 'name' => 'Unassigned Area', 'is_active' => true]);

    $salesmanUser = User::factory()->create(['role' => 'SalesMen', 'is_active' => true]);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);
    $salesman->areas()->sync([$assignedArea->id]);

    // 1. /api/areas API
    $response1 = $this->actingAs($salesmanUser, 'api')
        ->getJson('/api/areas?branch_id='.$branch->id);

    $response1->assertSuccessful();
    $areaIds1 = collect($response1->json('data'))->pluck('id')->all();
    expect($areaIds1)->toContain($assignedArea->id)
        ->and($areaIds1)->not->toContain($unassignedArea->id);

    // 2. /api/salesman/customer-areas API
    $response2 = $this->actingAs($salesmanUser, 'api')
        ->getJson('/api/salesman/customer-areas');

    $response2->assertSuccessful();
    $areaIds2 = collect($response2->json('data'))->pluck('id')->all();
    expect($areaIds2)->toContain($assignedArea->id)
        ->and($areaIds2)->not->toContain($unassignedArea->id);
});

test('salesman can only create customer in their assigned areas', function () {
    $country = Country::factory()->create(['is_active' => true]);
    $branch = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true]);
    $assignedArea = Area::factory()->create(['branch_id' => $branch->id, 'country_id' => $country->id, 'name' => 'Assigned Area', 'is_active' => true]);
    $unassignedArea = Area::factory()->create(['branch_id' => $branch->id, 'country_id' => $country->id, 'name' => 'Unassigned Area', 'is_active' => true]);
    $customerGroup = CustomerGroup::factory()->create();

    $salesmanUser = User::factory()->create(['role' => 'SalesMen', 'is_active' => true]);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);
    $salesman->areas()->sync([$assignedArea->id]);

    // 1. Attempt with unassigned area -> should fail validation (422)
    $this->actingAs($salesmanUser, 'api')
        ->postJson('/api/salesman/customers/store', [
            'country_id' => $country->id,
            'branch_id' => $branch->id,
            'area_id' => $unassignedArea->id,
            'customer_type' => 'individual',
            'name' => 'Unauthorized Customer',
            'shop_name' => 'Unauthorized Shop',
            'phone' => '9998887771',
            'address' => 'Test Address 1',
            'customer_group_id' => $customerGroup->id,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['area_id']);

    // 2. Attempt with assigned area -> should succeed
    $response = $this->actingAs($salesmanUser, 'api')
        ->postJson('/api/salesman/customers/store', [
            'country_id' => $country->id,
            'branch_id' => $branch->id,
            'area_id' => $assignedArea->id,
            'customer_type' => 'individual',
            'name' => 'Authorized Customer',
            'shop_name' => 'Authorized Shop',
            'phone' => '9998887772',
            'address' => 'Test Address 2',
            'customer_group_id' => $customerGroup->id,
        ]);

    $response->assertSuccessful();

    $this->assertDatabaseHas('customers', [
        'phone' => '9998887772',
        'area_id' => $assignedArea->id,
        'salesman_id' => $salesman->id,
    ]);
});

test('customers index page passes salesman area_ids and /api/areas supports salesman_id', function () {
    $user = createSalesmanTestUser();
    $country = Country::factory()->create(['is_active' => true]);
    $branch = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true]);
    $assignedArea = Area::factory()->create(['branch_id' => $branch->id, 'country_id' => $country->id, 'name' => 'Assigned Area', 'is_active' => true]);
    $unassignedArea = Area::factory()->create(['branch_id' => $branch->id, 'country_id' => $country->id, 'name' => 'Unassigned Area', 'is_active' => true]);

    $salesmanUser = User::factory()->create(['is_active' => true]);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);
    $salesman->areas()->sync([$assignedArea->id]);

    // 1. Web customer index page has area_ids in salesmen array
    $response = $this->actingAs($user)->get(route('customers.index'));
    $response->assertSuccessful();
    $salesmenData = $response->viewData('salesmen');
    $matchedSalesman = collect($salesmenData)->firstWhere('id', $salesman->id);
    expect($matchedSalesman)->not->toBeNull()
        ->and($matchedSalesman['area_ids'])->toEqual([$assignedArea->id]);

    // 2. /api/areas?branch_id=...&salesman_id=...
    $apiResponse = $this->actingAs($user, 'api')->getJson('/api/areas?branch_id='.$branch->id.'&salesman_id='.$salesman->id);
    $apiResponse->assertSuccessful();
    $returnedAreaIds = collect($apiResponse->json('data'))->pluck('id')->all();
    expect($returnedAreaIds)->toContain($assignedArea->id)
        ->and($returnedAreaIds)->not->toContain($unassignedArea->id);
});

test('admin customer create and update validate salesman assigned areas', function () {
    $user = createSalesmanTestUser();
    $country = Country::factory()->create(['is_active' => true]);
    $branch = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true]);
    $assignedArea = Area::factory()->create(['branch_id' => $branch->id, 'country_id' => $country->id, 'name' => 'Assigned Area', 'is_active' => true]);
    $unassignedArea = Area::factory()->create(['branch_id' => $branch->id, 'country_id' => $country->id, 'name' => 'Unassigned Area', 'is_active' => true]);
    $customerGroup = CustomerGroup::factory()->create();

    $salesmanUser = User::factory()->create(['is_active' => true]);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);
    $salesman->areas()->sync([$assignedArea->id]);

    // 1. Admin store with unassigned area for this salesman should fail validation
    $storePayload = [
        'customer_type' => 'shop',
        'shop_name' => 'Admin Test Shop',
        'phone' => '+971501234567',
        'address' => 'Dubai Street 1',
        'country_id' => $country->id,
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'area_id' => $unassignedArea->id,
        'customer_group_id' => $customerGroup->id,
        'status' => 'active',
        'latitude' => 25.2048,
        'longitude' => 55.2708,
    ];

    $this->actingAs($user)
        ->postJson(route('customers.store'), $storePayload)
        ->assertStatus(422)
        ->assertJsonValidationErrors(['area_id']);

    // 2. Admin store with assigned area should succeed
    $storePayload['area_id'] = $assignedArea->id;
    $response = $this->actingAs($user)->postJson(route('customers.store'), $storePayload);
    $response->assertCreated();
    $customerId = $response->json('data.id');

    // 3. Admin update with unassigned area for this salesman should fail validation
    $updatePayload = array_merge($storePayload, [
        'area_id' => $unassignedArea->id,
    ]);

    $this->actingAs($user)
        ->putJson(route('customers.update', $customerId), $updatePayload)
        ->assertStatus(422)
        ->assertJsonValidationErrors(['area_id']);
});
