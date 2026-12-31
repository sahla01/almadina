<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('app stylesheet defines the maroon brand palette and larger type scale', function () {
    $css = file_get_contents(resource_path('css/app.css'));

    expect($css)
        ->toContain("--color-brand-dark: #5c1630")
        ->toContain("--color-brand-darker: #451124")
        ->toContain("--color-brand-maroon: #7a2848")
        ->toContain("--color-brand-sidebar: #1a0a10")
        ->toContain("--color-brand-soft: #f5f0f2")
        ->toContain("--color-brand-rose: #eadfe4")
        ->toContain("--color-brand-ink: #2a1520")
        ->toContain("--font-sans: 'Inter'")
        ->toContain('--text-xs: 0.8125rem')
        ->toContain('--text-sm: 0.9375rem')
        ->toContain('--text-base: 1.0625rem')
        ->toContain('font-size: 16.5px');
});

test('login page uses the brand surface, ink, and Inter font', function () {
    $this->get(route('login'))
        ->assertSuccessful()
        ->assertSee('family=inter:400,500,600,700,800', false)
        ->assertSee('bg-brand-soft', false)
        ->assertSee('text-brand-ink', false)
        ->assertSee('from-brand-sidebar via-brand-dark to-brand-maroon', false)
        ->assertSee('Sign in to continue', false)
        ->assertSee('font-sans', false);
});

test('authenticated admin shell uses dark sidebar layout with brand theme', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertSuccessful()
        ->assertSee('bg-brand-sidebar', false)
        ->assertSee('bg-brand-soft', false)
        ->assertSee('text-brand-ink', false)
        ->assertSee('Main Menu', false)
        ->assertSee('Configuration', false)
        ->assertSee('Admin Panel', false)
        ->assertSee('from-brand-sidebar via-brand-dark to-brand-maroon', false)
        ->assertSee('family=inter:400,500,600,700,800', false)
        ->assertSee('bg-brand-maroon', false);
});
