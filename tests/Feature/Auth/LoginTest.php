<?php

use App\Models\Salesman;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;

uses(RefreshDatabase::class);

test('login page can be rendered', function () {
    $this->get(route('login'))
        ->assertSuccessful()
        ->assertSee('Salesmen Tracker')
        ->assertSee('Sign In')
        ->assertSee('login-form', false)
        ->assertSee('Command your sales force', false)
        ->assertSee('Live Visits', false);
});

test('users can authenticate with valid credentials', function () {
    $user = User::factory()->create([
        'email' => 'admin@almadinagroup.ae',
        'password' => 'password',
        'is_active' => true,
    ]);

    $response = $this->postJson(route('login.store'), [
        'email' => 'admin@almadinagroup.ae',
        'password' => 'password',
    ]);

    $response->assertSuccessful()
        ->assertJson([
            'redirect' => route('dashboard'),
        ]);

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->last_login_at)->not->toBeNull();
});

test('users cannot authenticate with invalid credentials', function () {
    User::factory()->create([
        'email' => 'admin@almadinagroup.ae',
        'password' => 'password',
    ]);

    $this->postJson(route('login.store'), [
        'email' => 'admin@almadinagroup.ae',
        'password' => 'wrong-password',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);

    $this->assertGuest();
});

test('inactive users cannot authenticate', function () {
    User::factory()->create([
        'email' => 'inactive@almadinagroup.ae',
        'password' => 'password',
        'is_active' => false,
    ]);

    $this->postJson(route('login.store'), [
        'email' => 'inactive@almadinagroup.ae',
        'password' => 'password',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);

    $this->assertGuest();
});

test('salesmen cannot authenticate through the web login', function () {
    $user = User::factory()->create([
        'email' => 'salesman@almadinagroup.ae',
        'password' => 'password',
        'role' => 'SalesMen',
        'is_active' => true,
    ]);

    $this->postJson(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors([
            'email' => 'You are not allowed to log in to the admin portal. Please use the mobile app.',
        ]);

    $this->assertGuest();
});

test('authenticated users can access dashboard', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertSuccessful()
        ->assertSee($user->name);
});

test('guests are redirected to login when accessing dashboard', function () {
    $this->get(route('dashboard'))
        ->assertRedirect(route('login'));
});

test('authenticated users can logout', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('logout'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

test('login requires valid input', function () {
    $this->postJson(route('login.store'), [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email', 'password']);
});

test('web login email is case sensitive and must match database casing', function () {
    $user = User::factory()->create([
        'email' => 'admin@almadinagroup.ae',
        'password' => 'password',
        'is_active' => true,
    ]);

    // Matching exact case works
    $this->postJson(route('login.store'), [
        'email' => 'admin@almadinagroup.ae',
        'password' => 'password',
    ])->assertSuccessful();

    $this->assertAuthenticatedAs($user);

    $this->post(route('logout'));
    $this->assertGuest();

    // Mismatched uppercase fails
    $this->postJson(route('login.store'), [
        'email' => 'ADMIN@ALMADINAGROUP.AE',
        'password' => 'password',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);

    $this->assertGuest();

    // Mismatched capitalized fails
    $this->postJson(route('login.store'), [
        'email' => 'Admin@almadinagroup.ae',
        'password' => 'password',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);

    $this->assertGuest();
});

test('web login succeeds with exact uppercase email if stored uppercase in database', function () {
    $user = User::factory()->create([
        'email' => 'Admin@AlMadinaGroup.ae',
        'password' => 'password',
        'is_active' => true,
    ]);

    // Lowercase fails
    $this->postJson(route('login.store'), [
        'email' => 'admin@almadinagroup.ae',
        'password' => 'password',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);

    $this->assertGuest();

    // Exact case succeeds
    $this->postJson(route('login.store'), [
        'email' => 'Admin@AlMadinaGroup.ae',
        'password' => 'password',
    ])->assertSuccessful();

    $this->assertAuthenticatedAs($user);
});

test('app login email is case sensitive and must match database casing', function () {
    Artisan::call('passport:client', [
        '--personal' => true,
        '--name' => 'Salesman Tracker',
        '--no-interaction' => true,
    ]);

    $user = User::factory()->create([
        'email' => 'salesman@almadinagroup.ae',
        'password' => 'password',
        'role' => 'SalesMen',
        'is_active' => true,
    ]);

    Salesman::factory()->create([
        'user_id' => $user->id,
        'is_active' => true,
    ]);

    // Mismatched uppercase fails
    $this->postJson('/api/login', [
        'email' => 'SALESMAN@ALMADINAGROUP.AE',
        'password' => 'password',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['identifier']);

    // Mismatched Capitalized fails
    $this->postJson('/api/login', [
        'email' => 'Salesman@almadinagroup.ae',
        'password' => 'password',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['identifier']);

    // Matching exact case succeeds
    $this->postJson('/api/login', [
        'email' => 'salesman@almadinagroup.ae',
        'password' => 'password',
    ])->assertSuccessful()
        ->assertJsonPath('status', true)
        ->assertJsonPath('result.email', 'salesman@almadinagroup.ae');
});
