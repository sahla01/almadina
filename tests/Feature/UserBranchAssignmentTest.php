<?php

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Country;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Salesman;
use App\Models\User;
use App\Support\BranchAccess;
use App\Support\RolesBootstrap;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    RolesBootstrap::ensureSeeded();
});

test('can assign multiple branches when creating a user', function () {
    $superAdmin = User::factory()->superAdmin()->create(['is_active' => true]);
    $country = Country::factory()->create();
    $branchA = Branch::factory()->create(['country_id' => $country->id, 'name' => 'Branch A']);
    $branchB = Branch::factory()->create(['country_id' => $country->id, 'name' => 'Branch B']);

    $response = $this->actingAs($superAdmin)
        ->postJson(route('users.store'), [
            'name' => 'Multi Branch Manager',
            'email' => 'multi.manager@example.com',
            'phone' => '+971501111111',
            'role' => UserRole::Manager->value,
            'country_id' => $country->id,
            'branch_ids' => [$branchA->id, $branchB->id],
            'password' => 'password',
            'password_confirmation' => 'password',
            'is_active' => true,
        ])
        ->assertCreated();

    $user = User::query()->where('email', 'multi.manager@example.com')->first();

    expect($user)->not->toBeNull()
        ->and($user->branch_id)->toBe($branchA->id)
        ->and($user->branches()->pluck('branches.id')->sort()->values()->all())
        ->toBe(collect([$branchA->id, $branchB->id])->sort()->values()->all())
        ->and($response->json('data.branch_ids') ?? $user->assignedBranchIds())
        ->toEqualCanonicalizing([$branchA->id, $branchB->id]);
});

test('can change a user role without rejecting their existing phone number', function () {
    $superAdmin = User::factory()->superAdmin()->create(['is_active' => true]);
    $country = Country::factory()->create();
    $branch = Branch::factory()->create(['country_id' => $country->id]);
    $user = User::factory()->create([
        'phone' => '+97105550009',
        'role' => UserRole::Director->value,
        'is_active' => true,
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);
    $user->branches()->sync([$branch->id]);

    $this->actingAs($superAdmin)
        ->putJson(route('users.update', $user), [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => UserRole::Manager->value,
            'country_id' => $country->id,
            'branch_ids' => [$branch->id],
            'is_active' => true,
        ])
        ->assertSuccessful()
        ->assertJsonPath('data.phone', '+97105550009')
        ->assertJsonPath('data.role', UserRole::Manager->value);

    expect($user->fresh()->role)->toBe(UserRole::Manager->value);
});

test('manager only sees customers from assigned branches', function () {
    $country = Country::factory()->create();
    $branchA = Branch::factory()->create(['country_id' => $country->id, 'name' => 'Alpha']);
    $branchB = Branch::factory()->create(['country_id' => $country->id, 'name' => 'Beta']);
    $group = CustomerGroup::factory()->create();

    $manager = User::factory()->create([
        'role' => UserRole::Manager->value,
        'is_active' => true,
        'country_id' => $country->id,
        'branch_id' => $branchA->id,
    ]);
    $manager->branches()->sync([$branchA->id]);

    $customerInA = Customer::factory()->create([
        'name' => 'Customer Alpha',
        'branch_id' => $branchA->id,
        'country_id' => $country->id,
        'customer_group_id' => $group->id,
    ]);
    $customerInB = Customer::factory()->create([
        'name' => 'Customer Beta',
        'branch_id' => $branchB->id,
        'country_id' => $country->id,
        'customer_group_id' => $group->id,
    ]);

    $this->actingAs($manager);

    expect(BranchAccess::ids($manager))->toBe([$branchA->id])
        ->and(BranchAccess::allows($branchA->id, $manager))->toBeTrue()
        ->and(BranchAccess::allows($branchB->id, $manager))->toBeFalse();

    $response = $this->getJson(route('customers.data'))
        ->assertSuccessful();

    $names = collect($response->json('data'))->pluck('name')->all();

    expect($names)->toContain($customerInA->name)
        ->and($names)->not->toContain($customerInB->name);
});

test('manager with multiple branches sees salesmen from all assigned branches', function () {
    $country = Country::factory()->create();
    $branchA = Branch::factory()->create(['country_id' => $country->id]);
    $branchB = Branch::factory()->create(['country_id' => $country->id]);
    $branchC = Branch::factory()->create(['country_id' => $country->id]);

    $manager = User::factory()->create([
        'role' => UserRole::Manager->value,
        'is_active' => true,
        'country_id' => $country->id,
        'branch_id' => $branchA->id,
    ]);
    $manager->branches()->sync([$branchA->id, $branchB->id]);

    $salesmanA = Salesman::factory()->create(['branch_id' => $branchA->id, 'country_id' => $country->id, 'is_active' => true]);
    $salesmanB = Salesman::factory()->create(['branch_id' => $branchB->id, 'country_id' => $country->id, 'is_active' => true]);
    $salesmanC = Salesman::factory()->create(['branch_id' => $branchC->id, 'country_id' => $country->id, 'is_active' => true]);

    $response = $this->actingAs($manager)
        ->getJson(route('salesmen.data'))
        ->assertSuccessful();

    $ids = collect($response->json('data'))->pluck('id')->all();

    expect($ids)->toContain($salesmanA->id)
        ->and($ids)->toContain($salesmanB->id)
        ->and($ids)->not->toContain($salesmanC->id);
});

test('only super admin is unrestricted and sees all customers', function () {
    $country = Country::factory()->create();
    $branchA = Branch::factory()->create(['country_id' => $country->id]);
    $branchB = Branch::factory()->create(['country_id' => $country->id]);
    $group = CustomerGroup::factory()->create();

    $superAdmin = User::factory()->superAdmin()->create(['is_active' => true]);
    $admin = User::factory()->admin()->create([
        'is_active' => true,
        'country_id' => $country->id,
        'branch_id' => $branchA->id,
    ]);
    $admin->branches()->sync([$branchA->id]);

    Customer::factory()->create([
        'name' => 'Everywhere A',
        'branch_id' => $branchA->id,
        'country_id' => $country->id,
        'customer_group_id' => $group->id,
    ]);
    Customer::factory()->create([
        'name' => 'Everywhere B',
        'branch_id' => $branchB->id,
        'country_id' => $country->id,
        'customer_group_id' => $group->id,
    ]);

    expect(BranchAccess::ids($superAdmin))->toBeNull()
        ->and(BranchAccess::ids($admin))->toBe([$branchA->id]);

    $superResponse = $this->actingAs($superAdmin)
        ->getJson(route('customers.data'))
        ->assertSuccessful();

    $superNames = collect($superResponse->json('data'))->pluck('name')->all();
    expect($superNames)->toContain('Everywhere A')
        ->and($superNames)->toContain('Everywhere B');

    $adminResponse = $this->actingAs($admin)
        ->getJson(route('customers.data'))
        ->assertSuccessful();

    $adminNames = collect($adminResponse->json('data'))->pluck('name')->all();
    expect($adminNames)->toContain('Everywhere A')
        ->and($adminNames)->not->toContain('Everywhere B');
});

test('staff roles require at least one branch', function () {
    $superAdmin = User::factory()->superAdmin()->create(['is_active' => true]);
    $country = Country::factory()->create();

    $this->actingAs($superAdmin)
        ->postJson(route('users.store'), [
            'name' => 'No Branch Admin',
            'email' => 'no.branch@example.com',
            'role' => UserRole::Admin->value,
            'country_id' => $country->id,
            'branch_ids' => [],
            'password' => 'password',
            'password_confirmation' => 'password',
            'is_active' => true,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['branch_ids']);
});
