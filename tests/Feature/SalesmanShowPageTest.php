<?php

use App\Models\Branch;
use App\Models\Catalog;
use App\Models\CatalogAllocation;
use App\Models\CatalogBatch;
use App\Models\CatalogDispatch;
use App\Models\Country;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Salesman;
use App\Models\User;
use App\Models\Visit;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected from the salesman show page', function () {
    $salesman = Salesman::factory()->create([
        'hire_date' => now()->subYear(),
    ]);

    $this->get(route('salesmen.show', $salesman))
        ->assertRedirect(route('login'));
});

test('authenticated users can view the redesigned salesman show page', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $country = Country::factory()->create(['name' => 'United Arab Emirates']);
    $branch = Branch::factory()->create(['name' => 'Dubai Central']);

    $salesmanUser = User::factory()->create([
        'name' => 'Ahmed Al Mansoori',
        'email' => 'ahmed.sales@example.com',
        'phone' => '+971500000099',
        'is_active' => true,
    ]);

    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'employee_code' => 'EMP-7788',
        'country_id' => $country->id,
        'branch_id' => $branch->id,
        'hire_date' => now()->subYears(2),
        'target_customers' => 40,
        'target_catalogs' => 100,
        'target_visits' => 80,
        'is_active' => true,
    ]);

    $customer = Customer::factory()->create([
        'name' => 'Al Noor Window Gallery',
        'customer_group_id' => CustomerGroup::factory(),
        'salesman_id' => $salesman->id,
    ]);

    Visit::factory()->create([
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'visit_type' => 'distribution',
        'visit_date' => now()->subDays(2),
    ]);

    $this->actingAs($user)
        ->get(route('salesmen.show', $salesman))
        ->assertSuccessful()
        ->assertSee('salesman-show-app', false)
        ->assertSee('Ahmed Al Mansoori', false)
        ->assertSee('EMP-7788', false)
        ->assertSee('Dubai Central', false)
        ->assertSee('United Arab Emirates', false)
        ->assertSee('Targets', false)
        ->assertSee('Tips', false)
        ->assertSee('What to check on this profile', false)
        ->assertSee('Visit history', false)
        ->assertSee('Catalog allocations', false)
        ->assertSee('Assign catalogs', false)
        ->assertSee(route('catalog-allocations.assign', ['salesman_id' => $salesman->id]), false)
        ->assertSee('Assigned customers', false)
        ->assertSee('Active only', false)
        ->assertSee('Visit mix', false)
        ->assertSee('Profile', false)
        ->assertSee('Weekly route assignment', false)
        ->assertSee('Beat plan', false)
        ->assertSee('Today', false)
        ->assertSee('data-visits-url', false)
        ->assertSee('data-salesman-name', false)
        ->assertSee('data-employee-code', false)
        ->assertSee('Share on WhatsApp', false)
        ->assertDontSee('data-visits-pdf-url', false)
        ->assertSee('data-customers-url', false)
        ->assertSee('data-transfer-url', false)
        ->assertSee('data-transfer-salesmen', false)
        ->assertSee('data-transfer-branches', false)
        ->assertSee('data-default-transfer-branch-id', false)
        ->assertSee('data-allocations', false)
        ->assertSee('Transfer to salesman', false)
        ->assertSee('Filter target salesmen by branch', false)
        ->assertSee(route('salesmen.visits.data', $salesman), false)
        ->assertSee(route('salesmen.customers.data', $salesman), false)
        ->assertSee(route('salesmen.customers.transfer', $salesman), false)
        ->assertDontSee('data-weekly-routes-url', false)
        ->assertDontSee('saveWeeklyRoutes', false)
        ->assertDontSee('Pick a route for each day', false)
        ->assertDontSee('All Status', false)
        ->assertDontSee('<?php', false);
});

test('salesman show page lists catalog allocations with quantity and remaining', function () {
    $user = User::factory()->superAdmin()->create([
        'is_active' => true,
    ]);

    $branch = Branch::factory()->create(['name' => 'Sharjah Hub']);

    $salesman = Salesman::factory()->create([
        'hire_date' => now()->subYear(),
        'branch_id' => $branch->id,
        'is_active' => true,
    ]);

    $otherSalesman = Salesman::factory()->create([
        'hire_date' => now()->subMonths(3),
        'branch_id' => $branch->id,
        'is_active' => true,
    ]);

    $catalog = Catalog::factory()->create([
        'name' => 'Heritage Window Booklet',
        'code' => 'CAT-SM-SHOW-01',
    ]);

    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'batch_number' => 'BATCH-SM-01',
        'available_stock' => 100,
        'allocated_stock' => 50,
    ]);

    CatalogAllocation::factory()->create([
        'code' => 'CAT99001',
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
        'quantity' => 50,
        'consumed_quantity' => 20,
        'returned_quantity' => 5,
        'status' => 'active',
        'allocated_by' => $user->id,
        'allocated_at' => now()->subDay(),
    ]);

    CatalogAllocation::factory()->create([
        'code' => 'CAT99099',
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $otherSalesman->id,
        'quantity' => 25,
        'status' => 'active',
        'allocated_by' => $user->id,
    ]);

    $response = $this->actingAs($user)
        ->get(route('salesmen.show', $salesman))
        ->assertSuccessful()
        ->assertSee('Catalog allocations', false)
        ->assertSee('data-allocations', false)
        ->assertSee('Heritage Window Booklet', false)
        ->assertSee('CAT-SM-SHOW-01', false)
        ->assertSee('BATCH-SM-01', false)
        ->assertSee('CAT99001', false)
        ->assertSee('"quantity":50', false)
        ->assertSee('"remaining":25', false)
        ->assertSee('"consumed_quantity":20', false)
        ->assertDontSee('CAT99099', false);

    expect($response->getContent())
        ->toContain(json_encode(route('catalogs.show', $catalog)));
});

test('salesman visits data endpoint returns customer and dispatch payload', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $salesman = Salesman::factory()->create([
        'hire_date' => now()->subMonths(6),
    ]);

    $customer = Customer::factory()->create([
        'name' => 'Gulf Glass Traders',
        'code' => 'CX-SEARCH-01',
        'customer_group_id' => CustomerGroup::factory(),
        'salesman_id' => $salesman->id,
    ]);

    $visit = Visit::factory()->create([
        'code' => 'VST-9001',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'visit_type' => 'follow_up',
        'notes' => 'Discussed restock',
        'visit_date' => now()->subDay(),
    ]);

    $this->actingAs($user)
        ->getJson(route('salesmen.visits.data', $salesman).'?search=Gulf')
        ->assertSuccessful()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.id', $visit->id)
        ->assertJsonPath('data.0.code', 'VST-9001')
        ->assertJsonPath('data.0.customer_name', 'Gulf Glass Traders')
        ->assertJsonPath('data.0.customer_code', 'CX-SEARCH-01')
        ->assertJsonPath('data.0.visit_type', 'follow_up')
        ->assertJsonPath('data.0.dispatches', []);
});

test('salesman dispatches data endpoint returns both dispatch and visit pages', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $salesman = Salesman::factory()->create([
        'hire_date' => now()->subMonths(6),
    ]);

    $customer = Customer::factory()->create([
        'customer_group_id' => CustomerGroup::factory(),
        'salesman_id' => $salesman->id,
    ]);

    $visit = Visit::factory()->create([
        'code' => 'VST-DISPATCH-01',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'visit_type' => 'follow_up',
    ]);

    $catalog = Catalog::factory()->create();
    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
    ]);

    $dispatch = CatalogDispatch::factory()->create([
        'visit_id' => $visit->id,
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
    ]);

    $this->actingAs($user)
        ->getJson(route('salesmen.dispatches.data', $salesman))
        ->assertSuccessful()
        ->assertJsonPath('dispatches.total', 1)
        ->assertJsonPath('dispatches.data.0.id', $dispatch->id)
        ->assertJsonPath('visits.total', 1)
        ->assertJsonPath('visits.data.0.id', $visit->id)
        ->assertJsonPath('visits.data.0.visit_type', 'follow_up');
});

test('salesman history date filters use local calendar days for visits and dispatches', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $salesman = Salesman::factory()->create([
        'hire_date' => now()->subMonths(6),
    ]);

    $customer = Customer::factory()->create([
        'customer_group_id' => CustomerGroup::factory(),
        'salesman_id' => $salesman->id,
    ]);

    $visitBeforeDay = Visit::factory()->create([
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'visit_date' => '2026-11-13 18:29:59',
    ]);
    $visitOnDay = Visit::factory()->create([
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'visit_date' => '2026-11-13 18:30:00',
    ]);

    $catalog = Catalog::factory()->create();
    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
    ]);

    CatalogDispatch::factory()->create([
        'visit_id' => $visitBeforeDay->id,
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'dispatched_at' => '2026-11-13 18:29:59',
    ]);
    $dispatchOnDay = CatalogDispatch::factory()->create([
        'visit_id' => $visitOnDay->id,
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'dispatched_at' => '2026-11-13 18:30:00',
    ]);

    $this->actingAs($user)
        ->getJson(route('salesmen.dispatches.data', [
            'salesman' => $salesman,
            'start_date' => '2026-11-14',
            'end_date' => '2026-11-14',
        ]))
        ->assertSuccessful()
        ->assertJsonPath('dispatches.total', 1)
        ->assertJsonPath('dispatches.data.0.id', $dispatchOnDay->id)
        ->assertJsonPath('visits.total', 1)
        ->assertJsonPath('visits.data.0.id', $visitOnDay->id);
});

test('salesman visit history can be downloaded as a filtered PDF', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $salesman = Salesman::factory()->create([
        'hire_date' => now()->subMonths(6),
    ]);

    $customer = Customer::factory()->create([
        'name' => 'Gulf Glass Traders',
        'code' => 'CX-PDF-01',
        'customer_group_id' => CustomerGroup::factory(),
        'salesman_id' => $salesman->id,
    ]);

    Visit::factory()->create([
        'code' => 'VST-PDF-01',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'visit_date' => '2026-11-05',
    ]);

    $this->actingAs($user)
        ->get(route('salesmen.show', $salesman))
        ->assertSuccessful()
        ->assertSee('Prepare PDF', false)
        ->assertDontSee('data-visits-pdf-url', false);

    $response = $this->actingAs($user)
        ->get(route('salesmen.visits.pdf', [
            'salesman' => $salesman,
            'search' => 'Gulf',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-10',
        ]));

    $response->assertSuccessful()
        ->assertHeader('Content-Type', 'application/pdf');

    expect($response->headers->get('Content-Disposition'))
        ->toStartWith('attachment; filename=salesman_visit_history_'.$salesman->id.'_')
        ->toEndWith('.pdf')
        ->and($response->getContent())->toStartWith('%PDF-');
});

test('salesman activity history can be downloaded as a PDF', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $salesman = Salesman::factory()->create([
        'user_id' => User::factory()->create([
            'name' => 'Sara Salesman',
        ])->id,
        'hire_date' => now()->subMonths(6),
    ]);

    $customer = Customer::factory()->create([
        'name' => 'Gulf Glass Traders',
        'shop_name' => 'Gulf Glass',
        'customer_group_id' => CustomerGroup::factory(),
        'salesman_id' => $salesman->id,
    ]);

    Visit::factory()->create([
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'visit_date' => '2026-11-05 15:14:00',
    ]);

    $response = $this->actingAs($user)
        ->get(route('salesmen.history.pdf', [
            'salesman' => $salesman,
            'start_date' => '2026-11-05',
            'end_date' => '2026-11-05',
        ]));

    $response->assertSuccessful()
        ->assertHeader('Content-Type', 'application/pdf');

    expect($response->headers->get('Content-Disposition'))
        ->toBe('attachment; filename=Visit-History.pdf')
        ->and($response->getContent())->toStartWith('%PDF-');
});

test('salesman activity history PDF shows the first visit and dispatch in the display timezone', function () {
    config(['app.display_timezone' => 'Asia/Kolkata']);

    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $salesman = Salesman::factory()->create([
        'user_id' => User::factory()->create(['name' => 'Sara Salesman'])->id,
        'hire_date' => now()->subMonths(6),
    ]);

    $visitCustomer = Customer::factory()->create([
        'shop_name' => 'Visit Shop',
        'customer_group_id' => CustomerGroup::factory(),
        'salesman_id' => $salesman->id,
    ]);

    Visit::factory()->create([
        'customer_id' => $visitCustomer->id,
        'salesman_id' => $salesman->id,
        'visit_date' => '2026-11-14 00:46:00',
    ]);

    $dispatchCustomer = Customer::factory()->create([
        'shop_name' => 'Dispatch Shop',
        'customer_group_id' => CustomerGroup::factory(),
        'salesman_id' => $salesman->id,
    ]);

    $dispatchVisit = Visit::factory()->create([
        'customer_id' => $dispatchCustomer->id,
        'salesman_id' => $salesman->id,
        'visit_date' => '2026-11-15 00:00:00',
    ]);

    CatalogDispatch::factory()->create([
        'visit_id' => $dispatchVisit->id,
        'customer_id' => $dispatchCustomer->id,
        'salesman_id' => $salesman->id,
        'dispatched_at' => '2026-11-13 17:34:00',
    ]);

    $pdf = Mockery::mock(PDF::class);
    $pdf->shouldReceive('setPaper')->once()->with('a4', 'portrait')->andReturnSelf();
    $pdf->shouldReceive('download')
        ->once()
        ->with(Mockery::type('string'))
        ->andReturn(response('%PDF-', 200, ['Content-Type' => 'application/pdf']));
    $historyData = null;
    Pdf::expects('loadView')
        ->withArgs(function (string $viewName, array $data) use (&$historyData): bool {
            $historyData = $data;

            return $viewName === 'salesmen.pdf.history';
        })
        ->andReturn($pdf);

    $response = $this->actingAs($user)
        ->get(route('salesmen.history.pdf', $salesman));

    $response->assertSuccessful()
        ->assertHeader('Content-Type', 'application/pdf');

    $visitActivity = $historyData['history']->firstWhere('shopName', 'Visit Shop');
    $dispatchActivity = $historyData['history']->firstWhere('shopName', 'Dispatch Shop');

    expect($visitActivity['firstDate']->format('d-m-Y h:i A'))
        ->toBe('14-11-2026 06:16 AM')
        ->and($dispatchActivity['firstDate']->format('d-m-Y h:i A'))
        ->toBe('13-11-2026 11:04 PM')
        ->and($historyData['generatedAt']->timezoneName)
        ->toBe('Asia/Kolkata');
});

test('salesman customers data endpoint returns active assigned customers only', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $salesman = Salesman::factory()->create([
        'hire_date' => now()->subMonths(6),
    ]);

    $otherSalesman = Salesman::factory()->create([
        'hire_date' => now()->subMonths(3),
    ]);

    $group = CustomerGroup::factory()->create(['name' => 'Retail A']);

    $assigned = Customer::factory()->create([
        'name' => 'Al Noor Window Gallery',
        'code' => 'CUS-SM-01',
        'shop_name' => 'Al Noor Shop',
        'contact_person' => 'Hassan',
        'phone' => '+971500011122',
        'city' => 'Dubai',
        'status' => 'active',
        'customer_group_id' => $group->id,
        'salesman_id' => $salesman->id,
        'latitude' => 25.2048,
        'longitude' => 55.2708,
    ]);

    Customer::factory()->create([
        'name' => 'Quiet Corner Store',
        'code' => 'CUS-SM-02',
        'status' => 'inactive',
        'customer_group_id' => $group->id,
        'salesman_id' => $salesman->id,
    ]);

    Customer::factory()->create([
        'name' => 'Other Salesman Shop',
        'code' => 'CUS-OTHER',
        'status' => 'active',
        'customer_group_id' => $group->id,
        'salesman_id' => $otherSalesman->id,
    ]);

    $this->actingAs($user)
        ->getJson(route('salesmen.customers.data', $salesman))
        ->assertSuccessful()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.name', 'Al Noor Window Gallery')
        ->assertJsonPath('data.0.code', 'CUS-SM-01')
        ->assertJsonPath('data.0.shop_name', 'Al Noor Shop')
        ->assertJsonPath('data.0.contact_person', 'Hassan')
        ->assertJsonPath('data.0.phone', '+971500011122')
        ->assertJsonPath('data.0.city', 'Dubai')
        ->assertJsonPath('data.0.status', 'active')
        ->assertJsonPath('data.0.group', 'Retail A')
        ->assertJsonPath('data.0.has_location', true)
        ->assertJsonPath('data.0.show_url', route('customers.show', $assigned))
        ->assertJsonMissing(['name' => 'Quiet Corner Store'])
        ->assertJsonMissing(['name' => 'Other Salesman Shop']);

    $this->actingAs($user)
        ->getJson(route('salesmen.customers.data', $salesman).'?search=Noor')
        ->assertSuccessful()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.id', $assigned->id)
        ->assertJsonPath('data.0.code', 'CUS-SM-01');

    $this->actingAs($user)
        ->getJson(route('salesmen.customers.data', $salesman).'?search=Quiet')
        ->assertSuccessful()
        ->assertJsonPath('total', 0);
});

test('salesman show page includes transfer salesman branch metadata', function () {
    $user = User::factory()->superAdmin()->create([
        'is_active' => true,
    ]);

    $branchA = Branch::factory()->create(['name' => 'Dubai Marina']);
    $branchB = Branch::factory()->create(['name' => 'Abu Dhabi Hub']);

    $from = Salesman::factory()->create([
        'hire_date' => now()->subYear(),
        'is_active' => true,
        'branch_id' => $branchA->id,
    ]);

    $toUser = User::factory()->create([
        'name' => 'Sara Transfer Target',
        'is_active' => true,
    ]);

    Salesman::factory()->create([
        'user_id' => $toUser->id,
        'employee_code' => 'EMP-BRANCH-99',
        'hire_date' => now()->subMonths(2),
        'is_active' => true,
        'branch_id' => $branchB->id,
    ]);

    $this->actingAs($user)
        ->get(route('salesmen.show', $from))
        ->assertSuccessful()
        ->assertSee('data-transfer-branches', false)
        ->assertSee('Dubai Marina', false)
        ->assertSee('Abu Dhabi Hub', false)
        ->assertSee('Sara Transfer Target', false)
        ->assertSee('EMP-BRANCH-99', false)
        ->assertSee((string) $branchA->id, false)
        ->assertSee((string) $branchB->id, false)
        ->assertSee('data-default-transfer-branch-id="'.$branchA->id.'"', false);
});

test('salesman can bulk transfer active customers to another salesman', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $from = Salesman::factory()->create([
        'hire_date' => now()->subYear(),
        'is_active' => true,
    ]);

    $toUser = User::factory()->create([
        'name' => 'Fatima Al Zaabi',
        'is_active' => true,
    ]);

    $to = Salesman::factory()->create([
        'user_id' => $toUser->id,
        'hire_date' => now()->subMonths(4),
        'is_active' => true,
    ]);

    $group = CustomerGroup::factory();

    $keep = Customer::factory()->create([
        'name' => 'Stay With Source',
        'status' => 'active',
        'customer_group_id' => $group,
        'salesman_id' => $from->id,
    ]);

    $moveA = Customer::factory()->create([
        'name' => 'Move Me A',
        'status' => 'active',
        'customer_group_id' => $group,
        'salesman_id' => $from->id,
    ]);

    $moveB = Customer::factory()->create([
        'name' => 'Move Me B',
        'status' => 'active',
        'customer_group_id' => $group,
        'salesman_id' => $from->id,
    ]);

    $inactive = Customer::factory()->create([
        'name' => 'Inactive Stay',
        'status' => 'inactive',
        'customer_group_id' => $group,
        'salesman_id' => $from->id,
    ]);

    $this->actingAs($user)
        ->postJson(route('salesmen.customers.transfer', $from), [
            'customer_ids' => [$moveA->id, $moveB->id],
            'target_salesman_id' => $to->id,
        ])
        ->assertSuccessful()
        ->assertJsonPath('transferred', 2)
        ->assertJsonPath('target_salesman.id', $to->id)
        ->assertJsonPath('target_salesman.name', 'Fatima Al Zaabi');

    expect($moveA->fresh()->salesman_id)->toBe($to->id)
        ->and($moveB->fresh()->salesman_id)->toBe($to->id)
        ->and($keep->fresh()->salesman_id)->toBe($from->id)
        ->and($inactive->fresh()->salesman_id)->toBe($from->id);
});

test('bulk transfer rejects invalid customer or same salesman target', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $from = Salesman::factory()->create([
        'hire_date' => now()->subYear(),
        'is_active' => true,
    ]);

    $other = Salesman::factory()->create([
        'hire_date' => now()->subMonths(2),
        'is_active' => true,
    ]);

    $owned = Customer::factory()->create([
        'status' => 'active',
        'customer_group_id' => CustomerGroup::factory(),
        'salesman_id' => $from->id,
    ]);

    $foreign = Customer::factory()->create([
        'status' => 'active',
        'customer_group_id' => CustomerGroup::factory(),
        'salesman_id' => $other->id,
    ]);

    $this->actingAs($user)
        ->postJson(route('salesmen.customers.transfer', $from), [
            'customer_ids' => [$owned->id],
            'target_salesman_id' => $from->id,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['target_salesman_id']);

    $this->actingAs($user)
        ->postJson(route('salesmen.customers.transfer', $from), [
            'customer_ids' => [$foreign->id],
            'target_salesman_id' => $other->id,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['customer_ids.0']);

    expect($owned->fresh()->salesman_id)->toBe($from->id)
        ->and($foreign->fresh()->salesman_id)->toBe($other->id);
});
