<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('authenticated users get a responsive admin shell tuned for scaled desktops', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertSuccessful()
        ->assertSee('id="admin-app"', false)
        ->assertSee('id="sidebar"', false)
        ->assertSee('id="sidebar-toggle"', false)
        ->assertSee('id="sidebar-backdrop"', false)
        // Permanent sidebar only from Tailwind 2xl (1536px+); drawer below that
        // so 1920×1080 @ 150% scale (~1280 CSS px) keeps full content width.
        ->assertSee('2xl:static', false)
        ->assertSee('2xl:translate-x-0', false)
        ->assertSee('2xl:hidden', false)
        ->assertSee('min-w-0 flex-1', false)
        ->assertSee('overflow-x-hidden', false)
        ->assertSee('overscroll-y-contain', false)
        ->assertSee('aria-controls="sidebar"', false)
        ->assertDontSee('placeholder="Search…"', false)
        ->assertDontSee('id="notifications-button"', false)
        ->assertDontSee('lg:static lg:translate-x-0', false);
});

test('admin layout includes viewport meta for device-width scaling', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertSuccessful()
        ->assertSee('name="viewport"', false)
        ->assertSee('width=device-width, initial-scale=1', false);
});
