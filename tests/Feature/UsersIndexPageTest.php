<?php

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Country;
use App\Models\User;
use App\Support\RolesBootstrap;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    RolesBootstrap::ensureSeeded();
});

test('guests are redirected from the users index page', function () {
    $this->get(route('users.index'))
        ->assertRedirect(route('login'));
});

test('users index does not offer SalesMen role for create or filter', function () {
    $user = User::factory()->admin()->create([
        'is_active' => true,
    ]);

    $response = $this->actingAs($user)
        ->get(route('users.index'))
        ->assertSuccessful()
        ->assertSee('users-app', false)
        ->assertSee('v-on:click="openCreateModal"', false)
        ->assertSee('v-model="form.role"', false)
        ->assertSee('v-model="roleFilter"', false);

    $roles = $response->viewData('roles');

    expect($roles)
        ->toContain(UserRole::Admin->value)
        ->toContain(UserRole::Manager->value)
        ->toContain(UserRole::Warehouse->value)
        ->toContain(UserRole::Director->value)
        ->not->toContain(UserRole::Salesman->value)
        ->not->toContain(UserRole::SuperAdmin->value);
});

test('users data endpoint excludes SalesMen users from the list and stats', function () {
    $superAdmin = User::factory()->superAdmin()->create([
        'is_active' => true,
    ]);

    User::factory()->create([
        'is_active' => true,
        'role' => UserRole::Manager->value,
        'name' => 'Staff Manager',
    ]);

    User::factory()->create([
        'is_active' => true,
        'role' => UserRole::Salesman->value,
        'name' => 'Hidden Salesman',
        'email' => 'hidden.salesman@example.com',
    ]);

    $response = $this->actingAs($superAdmin)
        ->getJson(route('users.data'))
        ->assertSuccessful();

    $names = collect($response->json('data'))->pluck('name')->all();
    $roles = collect($response->json('data'))->pluck('role')->all();

    expect($names)->toContain('Staff Manager')
        ->and($names)->not->toContain('Hidden Salesman')
        ->and($roles)->not->toContain(UserRole::Salesman->value)
        ->and($response->json('stats.total'))->toBe(2);
});

test('cannot create a SalesMen user from the users store endpoint', function () {
    $superAdmin = User::factory()->superAdmin()->create([
        'is_active' => true,
    ]);

    $country = Country::factory()->create();
    $branch = Branch::factory()->create(['country_id' => $country->id]);

    $this->actingAs($superAdmin)
        ->postJson(route('users.store'), [
            'name' => 'Field Rep',
            'email' => 'salesmen.user@example.com',
            'phone' => '+971501234567',
            'role' => UserRole::Salesman->value,
            'country_id' => $country->id,
            'branch_ids' => [$branch->id],
            'password' => 'password',
            'password_confirmation' => 'password',
            'is_active' => true,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['role']);

    expect(User::query()->where('email', 'salesmen.user@example.com')->exists())->toBeFalse();
});

test('super admin users cannot be updated from the users page', function () {
    $actor = User::factory()->superAdmin()->create([
        'is_active' => true,
        'email' => 'actor.super@example.com',
    ]);

    $target = User::factory()->superAdmin()->create([
        'is_active' => true,
        'name' => 'Target Super',
        'email' => 'target.super@example.com',
    ]);

    $country = Country::factory()->create();
    $branch = Branch::factory()->create(['country_id' => $country->id]);

    $this->actingAs($actor)
        ->putJson(route('users.update', $target), [
            'name' => 'Target Super Updated',
            'email' => 'target.super@example.com',
            'phone' => '+971509999999',
            'role' => UserRole::Admin->value,
            'country_id' => $country->id,
            'branch_ids' => [$branch->id],
            'is_active' => true,
        ])
        ->assertForbidden();

    expect($target->fresh()->name)->toBe('Target Super');
});

test('super admin users cannot be toggled from the users page', function () {
    $actor = User::factory()->superAdmin()->create([
        'is_active' => true,
        'email' => 'toggle.actor@example.com',
    ]);

    $target = User::factory()->superAdmin()->create([
        'is_active' => true,
        'email' => 'toggle.target@example.com',
    ]);

    $this->actingAs($actor)
        ->patchJson(route('users.toggle', $target))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['user']);

    expect($target->fresh()->is_active)->toBeTrue();
});

test('super admin users cannot be deleted from the users page', function () {
    $actor = User::factory()->superAdmin()->create([
        'is_active' => true,
        'email' => 'delete.actor@example.com',
    ]);

    $other = User::factory()->superAdmin()->create([
        'is_active' => true,
        'email' => 'delete.target@example.com',
        'name' => 'Other Super',
    ]);

    $this->actingAs($actor)
        ->deleteJson(route('users.destroy', $other))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['user']);

    expect(User::query()->find($other->id))->not->toBeNull();
});

test('users data marks Super Admin users', function () {
    $actor = User::factory()->superAdmin()->create([
        'is_active' => true,
        'name' => 'Current Super',
    ]);

    $response = $this->actingAs($actor)
        ->getJson(route('users.data'))
        ->assertSuccessful();

    $row = collect($response->json('data'))->firstWhere('id', $actor->id);

    expect($row)->not->toBeNull()
        ->and($row['is_super_admin'])->toBeTrue();
});
