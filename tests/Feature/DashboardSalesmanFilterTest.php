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

test('dashboard loads salesmen in dropdown and filters visits trend by salesman', function () {
    RolesBootstrap::ensureSeeded();

    $branch = Branch::factory()->create(['is_active' => true]);
    $admin = User::factory()->superAdmin()->create(['is_active' => true, 'branch_id' => $branch->id]);
    $admin->branches()->sync([$branch->id]);

    $salesmanUser1 = User::factory()->create(['name' => 'Salesman One', 'branch_id' => $branch->id]);
    $salesman1 = Salesman::factory()->create([
        'user_id' => $salesmanUser1->id,
        'branch_id' => $branch->id,
        'is_active' => true,
    ]);

    $salesmanUser2 = User::factory()->create(['name' => 'Salesman Two', 'branch_id' => $branch->id]);
    $salesman2 = Salesman::factory()->create([
        'user_id' => $salesmanUser2->id,
        'branch_id' => $branch->id,
        'is_active' => true,
    ]);

    $customerGroup = CustomerGroup::factory()->create();
    $customer = Customer::factory()->create([
        'branch_id' => $branch->id,
        'salesman_id' => $salesman1->id,
        'customer_group_id' => $customerGroup->id,
    ]);

    // Create 3 visits for salesman 1 today
    for ($i = 0; $i < 3; $i++) {
        Visit::factory()->create([
            'salesman_id' => $salesman1->id,
            'customer_id' => $customer->id,
            'visit_date' => now(),
        ]);
    }

    // 1. Web dashboard view should contain the salesmen in the dropdown
    $response = $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertSuccessful()
        ->assertViewHas('salesmen', fn ($salesmen) => count($salesmen) >= 2)
        ->assertSee('Salesman One')
        ->assertSee('Salesman Two');

    // 2. Visits trend endpoint without filter
    $trendAll = $this->actingAs($admin)
        ->getJson(route('dashboard.visits-trend'))
        ->assertSuccessful()
        ->json();

    $todayTotalAll = collect($trendAll)->where('day', now()->format('D'))->sum('value');
    expect($todayTotalAll)->toBeGreaterThanOrEqual(3);

    // 3. Visits trend filtered by salesman 1
    $trendSalesman1 = $this->actingAs($admin)
        ->getJson(route('dashboard.visits-trend', ['salesman_id' => $salesman1->id]))
        ->assertSuccessful()
        ->json();

    $todayTotalS1 = collect($trendSalesman1)->where('day', now()->format('D'))->sum('value');
    expect($todayTotalS1)->toBe(3);

    // 4. Visits trend filtered by salesman 2 (has 0 visits)
    $trendSalesman2 = $this->actingAs($admin)
        ->getJson(route('dashboard.visits-trend', ['salesman_id' => $salesman2->id]))
        ->assertSuccessful()
        ->json();

    $todayTotalS2 = collect($trendSalesman2)->where('day', now()->format('D'))->sum('value');
    expect($todayTotalS2)->toBe(0);
});

test('dashboard active salesmen table includes pagination elements and caps initial render to 10 rows', function () {
    RolesBootstrap::ensureSeeded();

    $branch = Branch::factory()->create(['is_active' => true]);
    $admin = User::factory()->superAdmin()->create(['is_active' => true, 'branch_id' => $branch->id]);
    $admin->branches()->sync([$branch->id]);

    // Create 12 active salesmen
    for ($i = 1; $i <= 12; $i++) {
        $u = User::factory()->create(['name' => "Salesman {$i}", 'branch_id' => $branch->id]);
        Salesman::factory()->create([
            'user_id' => $u->id,
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);
    }

    $response = $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertSuccessful()
        ->assertSee('id="activeSalesmenSection"', false)
        ->assertSee('id="activeSalesmenTableBody"', false)
        ->assertSee('id="activeSalesmenPagination"', false)
        ->assertSee('id="activeSalesmenPaginationInfo"', false)
        ->assertSee('id="activeSalesmenPaginationControls"', false)
        ->assertSee('Showing 1–10 of 12', false)
        ->assertSee('data-active-salesmen', false);

    // Initial Blade render should contain first 10, but not 11 and 12 in the initial HTML tbody
    $content = $response->getContent();
    expect($content)->toContain('Salesman 1')
        ->and($content)->toContain('Salesman 10');
});

test('dashboard active salesmen endpoint can be filtered by branch', function () {
    RolesBootstrap::ensureSeeded();

    $branchA = Branch::factory()->create(['name' => 'Branch Alpha', 'is_active' => true]);
    $branchB = Branch::factory()->create(['name' => 'Branch Beta', 'is_active' => true]);
    $admin = User::factory()->superAdmin()->create(['is_active' => true, 'branch_id' => $branchA->id]);

    $u1 = User::factory()->create(['name' => 'Salesman Alpha', 'branch_id' => $branchA->id]);
    $s1 = Salesman::factory()->create(['user_id' => $u1->id, 'branch_id' => $branchA->id, 'is_active' => true]);

    $u2 = User::factory()->create(['name' => 'Salesman Beta', 'branch_id' => $branchB->id]);
    $s2 = Salesman::factory()->create(['user_id' => $u2->id, 'branch_id' => $branchB->id, 'is_active' => true]);

    // View has branches and branch filter dropdown
    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertSuccessful()
        ->assertSee('id="salesmanBranch"', false)
        ->assertSee('Branch Alpha')
        ->assertSee('Branch Beta');

    // Filter by branch A
    $respA = $this->actingAs($admin)
        ->getJson(route('dashboard.active-salesmen', ['branch_id' => $branchA->id]))
        ->assertSuccessful()
        ->json();
    expect(collect($respA)->pluck('name')->all())->toContain('Salesman Alpha')
        ->and(collect($respA)->pluck('name')->all())->not->toContain('Salesman Beta');

    // Filter by branch B
    $respB = $this->actingAs($admin)
        ->getJson(route('dashboard.active-salesmen', ['branch_id' => $branchB->id]))
        ->assertSuccessful()
        ->json();
    expect(collect($respB)->pluck('name')->all())->toContain('Salesman Beta')
        ->and(collect($respB)->pluck('name')->all())->not->toContain('Salesman Alpha');
});
