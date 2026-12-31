<?php

use App\Models\PasswordResetOtp;
use App\Models\User;
use App\Notifications\PasswordResetOtpNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function () {
    Notification::fake();
});

test('forgot password generates otp and sends notification', function () {
    $user = User::factory()->create([
        'email' => 'user@example.com',
    ]);

    $response = $this->postJson('/api/forgot-password', [
        'email' => 'user@example.com',
    ]);

    $response->assertStatus(200)
        ->assertJson([
            'success' => true,
            'message' => 'OTP sent successfully to your email address.',
        ]);

    $this->assertDatabaseHas('password_reset_otp', [
        'email' => 'user@example.com',
    ]);

    Notification::assertSentTo($user, PasswordResetOtpNotification::class);
});

test('forgot password fails for non existing email', function () {
    $response = $this->postJson('/api/forgot-password', [
        'email' => 'unknown@example.com',
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['email']);
});

test('verify otp verifies correctly', function () {
    $user = User::factory()->create(['email' => 'user@example.com']);
    $otp = '123456';

    PasswordResetOtp::create([
        'email' => 'user@example.com',
        'otp' => Hash::make($otp),
        'expires_at' => now()->addMinutes(10),
    ]);

    $response = $this->postJson('/api/verify-otp', [
        'email' => 'user@example.com',
        'otp' => $otp,
    ]);

    $response->assertStatus(200)
        ->assertJson(['success' => true]);

    $this->assertNotNull(PasswordResetOtp::where('email', 'user@example.com')->first()->verified_at);
});

test('verify otp fails on wrong otp', function () {
    $user = User::factory()->create(['email' => 'user@example.com']);

    PasswordResetOtp::create([
        'email' => 'user@example.com',
        'otp' => Hash::make('123456'),
        'expires_at' => now()->addMinutes(10),
    ]);

    $response = $this->postJson('/api/verify-otp', [
        'email' => 'user@example.com',
        'otp' => '654321',
    ]);

    $response->assertStatus(400)
        ->assertJson(['success' => false, 'message' => 'Invalid OTP code provided.']);
});

test('reset password updates user password and deletes otp record', function () {
    $user = User::factory()->create(['email' => 'user@example.com']);
    $otp = '123456';

    $otpRecord = PasswordResetOtp::create([
        'email' => 'user@example.com',
        'otp' => Hash::make($otp),
        'expires_at' => now()->addMinutes(10),
        'verified_at' => now(),
    ]);

    $response = $this->postJson('/api/reset-password', [
        'email' => 'user@example.com',
        'otp' => $otp,
        'password' => 'Password@123',
        'password_confirmation' => 'Password@123',
    ]);

    $response->assertStatus(200)
        ->assertJson(['success' => true]);

    $user->refresh();
    $this->assertTrue(Hash::check('Password@123', $user->password));
    $this->assertDatabaseMissing('password_reset_otp', ['email' => 'user@example.com']);
});
