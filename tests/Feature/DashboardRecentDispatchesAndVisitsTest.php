<?php

use App\Models\Branch;
use App\Models\Catalog;
use App\Models\CatalogBatch;
use App\Models\CatalogDispatch;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Salesman;
use App\Models\User;
use App\Models\Visit;
use App\Services\DashboardService;
use App\Support\RolesBootstrap;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('dashboard recent dispatches and visits display customer shop_name and local time attributes', function () {
    RolesBootstrap::ensureSeeded();

    $branch = Branch::factory()->create(['is_active' => true]);
    $admin = User::factory()->superAdmin()->create(['is_active' => true, 'branch_id' => $branch->id]);
    $admin->branches()->sync([$branch->id]);

    $salesmanUser = User::factory()->create(['name' => 'John Salesman', 'branch_id' => $branch->id]);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'branch_id' => $branch->id,
        'is_active' => true,
    ]);

    $group = CustomerGroup::factory()->create();
    $customer1 = Customer::factory()->create([
        'name' => 'Personal Name 1',
        'shop_name' => 'Grand Supermarket',
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'customer_group_id' => $group->id,
    ]);

    $customer2 = Customer::factory()->create([
        'name' => 'Personal Name 2',
        'shop_name' => null,
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'customer_group_id' => $group->id,
    ]);

    $catalog = Catalog::factory()->create(['name' => 'Summer Brochure 2026']);
    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'available_stock' => 100,
        'allocated_stock' => 50,
    ]);

    $visit1 = Visit::factory()->create([
        'salesman_id' => $salesman->id,
        'customer_id' => $customer1->id,
        'visit_date' => now()->subHours(2),
    ]);

    $visit2 = Visit::factory()->create([
        'salesman_id' => $salesman->id,
        'customer_id' => $customer2->id,
        'visit_date' => now()->subHour(),
    ]);

    $dispatch1 = CatalogDispatch::factory()->create([
        'visit_id' => $visit1->id,
        'salesman_id' => $salesman->id,
        'customer_id' => $customer1->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'quantity' => 10,
        'dispatched_at' => now()->subHours(2),
    ]);

    $dispatch2 = CatalogDispatch::factory()->create([
        'visit_id' => $visit2->id,
        'salesman_id' => $salesman->id,
        'customer_id' => $customer2->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'quantity' => 5,
        'dispatched_at' => now()->subHour(),
    ]);

    $dashboardData = app(DashboardService::class)->summary($admin);

    // Verify recentDispatches
    $recentDispatches = collect($dashboardData['recentDispatches']);
    expect($recentDispatches)->toHaveCount(2);

    $foundDispatch1 = $recentDispatches->firstWhere('customer', 'Grand Supermarket');
    expect($foundDispatch1)->not->toBeNull()
        ->and($foundDispatch1['time_iso'])->not->toBeEmpty();

    $foundDispatch2 = $recentDispatches->firstWhere('customer', 'Personal Name 2');
    expect($foundDispatch2)->not->toBeNull()
        ->and($foundDispatch2['time_iso'])->not->toBeEmpty();

    // Verify recentVisits
    $recentVisits = collect($dashboardData['recentVisits']);
    expect($recentVisits)->toHaveCount(2);

    $foundVisit1 = $recentVisits->firstWhere('customer', 'Grand Supermarket');
    expect($foundVisit1)->not->toBeNull()
        ->and($foundVisit1['time_iso'])->not->toBeEmpty();

    $foundVisit2 = $recentVisits->firstWhere('customer', 'Personal Name 2');
    expect($foundVisit2)->not->toBeNull()
        ->and($foundVisit2['time_iso'])->not->toBeEmpty();

    // Verify Dashboard Web view HTML rendering
    $response = $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertSuccessful()
        ->assertSee('Grand Supermarket')
        ->assertSee('Personal Name 2')
        ->assertSee('data-local-datetime', false);
});
