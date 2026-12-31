<?php

use App\Models\Area;
use App\Models\Branch;
use App\Models\CatalogDispatch;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Salesman;
use App\Models\User;
use App\Models\Visit;
use App\Services\CustomerPerformanceReportService;
use App\Support\RolesBootstrap;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('customer performance report includes all customers needing attention with 15+ days or never visited', function () {
    RolesBootstrap::ensureSeeded();

    $admin = User::factory()->superAdmin()->create(['is_active' => true]);
    $branch = Branch::factory()->create();
    $area = Area::factory()->create([
        'country_id' => $branch->country_id,
        'branch_id' => $branch->id,
        'name' => 'Deira Market',
    ]);
    $salesmanUser = User::factory()->create(['name' => 'John Representative']);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'branch_id' => $branch->id,
    ]);
    $group = CustomerGroup::factory()->create();

    // Customer 1: Never visited -> Needs attention
    $cNever = Customer::factory()->create([
        'branch_id' => $branch->id,
        'area_id' => $area->id,
        'salesman_id' => $salesman->id,
        'shop_name' => 'NEVER VISITED SHOP',
        'code' => 'CUST-NEVER',
        'status' => 'active',
        'customer_group_id' => $group->id,
        'created_at' => now()->subDays(40),
    ]);

    // Customer 2: Visited 30 days ago -> Needs attention
    $cOld = Customer::factory()->create([
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'shop_name' => 'OLD VISIT SHOP',
        'code' => 'CUST-OLD',
        'status' => 'active',
        'customer_group_id' => $group->id,
    ]);
    Visit::factory()->create([
        'customer_id' => $cOld->id,
        'salesman_id' => $salesman->id,
        'visit_date' => now()->subDays(30),
    ]);

    // Customer 3: Visited 2 days ago -> Up to date (does NOT need attention)
    $cRecent = Customer::factory()->create([
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'shop_name' => 'RECENT VISIT SHOP',
        'code' => 'CUST-RECENT',
        'status' => 'active',
        'customer_group_id' => $group->id,
    ]);
    Visit::factory()->create([
        'customer_id' => $cRecent->id,
        'salesman_id' => $salesman->id,
        'visit_date' => now()->subDays(2),
    ]);

    // Customer 4: Dispatched 3 days ago -> Up to date (must be excluded from needs attention)
    $cRecentDispatch = Customer::factory()->create([
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'shop_name' => 'RECENT DISPATCH SHOP',
        'code' => 'CUST-REC-DISP',
        'status' => 'active',
        'customer_group_id' => $group->id,
        'created_at' => now()->subDays(60),
    ]);
    CatalogDispatch::factory()->create([
        'customer_id' => $cRecentDispatch->id,
        'salesman_id' => $salesman->id,
        'visit_id' => null,
        'dispatched_at' => now()->subDays(3),
    ]);

    // Customer 5: Dispatched 25 days ago and never visited -> Needs attention, days_since = 25
    $cOldDispatch = Customer::factory()->create([
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'shop_name' => 'OLD DISPATCH SHOP',
        'code' => 'CUST-OLD-DISP',
        'status' => 'active',
        'customer_group_id' => $group->id,
        'created_at' => now()->subDays(60),
    ]);
    CatalogDispatch::factory()->create([
        'customer_id' => $cOldDispatch->id,
        'salesman_id' => $salesman->id,
        'visit_id' => null,
        'dispatched_at' => now()->subDays(25),
    ]);

    $summary = app(CustomerPerformanceReportService::class)->summary([
        'date_from' => now()->subMonth()->toDateString(),
        'date_to' => now()->toDateString(),
        'branch_id' => null,
        'salesman_id' => null,
        'customer_id' => null,
        'customer_group_id' => null,
        'catalog_id' => null,
        'status' => 'all',
    ]);

    $attentionIds = collect($summary['needs_attention'])->pluck('customer_id')->all();

    expect($attentionIds)
        ->toContain($cNever->id)
        ->toContain($cOld->id)
        ->toContain($cOldDispatch->id)
        ->not->toContain($cRecent->id)
        ->not->toContain($cRecentDispatch->id);

    $neverRow = collect($summary['needs_attention'])->firstWhere('customer_id', $cNever->id);
    expect($neverRow['formatted_days'])->toBe('40 days')
        ->and($neverRow['days_since'])->toBe(40)
        ->and($neverRow['area'])->toBe('Deira Market');

    $oldDispatchRow = collect($summary['needs_attention'])->firstWhere('customer_id', $cOldDispatch->id);
    expect($oldDispatchRow['days_since'])->toBe(25)
        ->and($oldDispatchRow['formatted_days'])->toBe('25 days')
        ->and($oldDispatchRow['area'])->toBeNull();

    // Verify page renders search, pagination, and View All button/modal
    $this->actingAs($admin)
        ->get(route('report-customer-performance'))
        ->assertSuccessful()
        ->assertSee('Not visited recently', false)
        ->assertSee('View All', false)
        ->assertSee('Search Customers / Salesman', false)
        ->assertSee('goToAttentionPage', false)
        ->assertSee('openAttentionModal', false)
        ->assertSee('showAttentionModal', false);
});
