<?php

use App\Models\Catalog;
use App\Models\CatalogDispatch;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\OpeningStock;
use App\Models\Salesman;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected from the visit dispatch report page', function () {
    $this->get(route('report-visit-dispatch'))
        ->assertRedirect(route('login'));
});

test('authenticated users can view the visit dispatch report page with vue kpi bindings', function () {
    $user = User::factory()->superAdmin()->create([
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get(route('report-visit-dispatch'))
        ->assertSuccessful()
        ->assertSee('Visit and Dispatch Report', false)
        ->assertSee('visit-dispatch-report-app', false)
        ->assertSee('Total Visits', false)
        ->assertSee('Detailed Visit &amp; Dispatch Log', false)
        ->assertSee('v-text="displayValue(kpis.total_visits.value)"', false)
        ->assertDontSee('<?php echo e(displayValue', false)
        ->assertDontSee("{!! '{{ displayValue", false);
});

test('visit dispatch data endpoint returns kpis for visits in range', function () {
    $user = User::factory()->superAdmin()->create([
        'is_active' => true,
    ]);

    $salesman = Salesman::factory()->create();
    $customer = Customer::factory()->create([
        'customer_group_id' => CustomerGroup::factory(),
        'salesman_id' => $salesman->id,
    ]);

    $visit = Visit::factory()->create([
        'salesman_id' => $salesman->id,
        'customer_id' => $customer->id,
        'visit_date' => now()->subDays(2),
        'visit_type' => 'distribution',
    ]);

    CatalogDispatch::factory()->create([
        'visit_id' => $visit->id,
        'salesman_id' => $salesman->id,
        'customer_id' => $customer->id,
        'quantity' => 5,
        'dispatched_at' => now()->subDays(2),
    ]);

    $response = $this->actingAs($user)
        ->getJson(route('report-visit-dispatch-data', [
            'date_from' => now()->subDays(7)->toDateString(),
            'date_to' => now()->toDateString(),
        ]));

    $response->assertSuccessful()
        ->assertJsonPath('kpis.total_visits.value', 1)
        ->assertJsonPath('kpis.total_dispatches.value', 1)
        ->assertJsonPath('kpis.dispatched_quantity.value', 5)
        ->assertJsonPath('kpis.active_salesmen.value', 1)
        ->assertJsonPath('kpis.customers_reached.value', 1)
        ->assertJsonStructure([
            'kpis' => [
                'total_visits' => ['value', 'delta_pct', 'up'],
                'conversion_rate' => ['value', 'delta_pct', 'up'],
            ],
            'trend' => ['labels', 'visits', 'dispatches'],
            'branches',
            'visit_types',
            'top_salesmen',
            'top_customers',
        ]);
});

test('visit dispatch details endpoint returns paginated visits', function () {
    $user = User::factory()->superAdmin()->create([
        'is_active' => true,
    ]);

    $salesman = Salesman::factory()->create();
    $customer = Customer::factory()->create([
        'customer_group_id' => CustomerGroup::factory(),
        'salesman_id' => $salesman->id,
    ]);

    $visit = Visit::factory()->create([
        'salesman_id' => $salesman->id,
        'customer_id' => $customer->id,
        'visit_date' => now()->subDay(),
        'visit_type' => 'follow_up',
    ]);

    $response = $this->actingAs($user)
        ->getJson(route('report-visit-dispatch-details', [
            'date_from' => now()->subDays(7)->toDateString(),
            'date_to' => now()->toDateString(),
            'page' => 1,
            'per_page' => 10,
        ]));

    $response->assertSuccessful()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.customer', $customer->name)
        ->assertJsonPath('data.0.visit_type', 'follow_up')
        ->assertJsonPath('data.0.visit_date', optional($visit->visit_date)->format('d M Y, h:i A'));
});

test('visit dispatch dispatch details endpoint returns paginated dispatches', function () {
    $user = User::factory()->superAdmin()->create(['is_active' => true]);
    $salesman = Salesman::factory()->create();
    $customer = Customer::factory()->create([
        'customer_group_id' => CustomerGroup::factory(),
        'salesman_id' => $salesman->id,
    ]);
    $visit = Visit::factory()->create([
        'salesman_id' => $salesman->id,
        'customer_id' => $customer->id,
        'visit_date' => now()->subDay(),
    ]);
    $dispatch = CatalogDispatch::factory()->create([
        'visit_id' => $visit->id,
        'salesman_id' => $salesman->id,
        'customer_id' => $customer->id,
        'dispatched_at' => now()->subDay(),
        'quantity' => 7,
        'notes' => 'Delivered to shop',
    ]);

    $this->actingAs($user)
        ->getJson(route('report-visit-dispatch-dispatch-details', [
            'date_from' => now()->subDays(7)->toDateString(),
            'date_to' => now()->toDateString(),
        ]))
        ->assertSuccessful()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.id', $dispatch->id)
        ->assertJsonPath('data.0.customer', $customer->name)
        ->assertJsonPath('data.0.quantity', 7)
        ->assertJsonPath('data.0.notes', 'Delivered to shop')
        ->assertJsonPath('data.0.dispatched_at', optional($dispatch->dispatched_at)->format('d M Y, h:i A'));
});

test('visit and dispatch report details expose timezone-aware timestamps for display', function () {
    $user = User::factory()->superAdmin()->create(['is_active' => true]);
    $salesman = Salesman::factory()->create();
    $customer = Customer::factory()->create([
        'customer_group_id' => CustomerGroup::factory(),
        'salesman_id' => $salesman->id,
    ]);
    $timestamp = now()->subDay()->setTime(8, 15);
    $visit = Visit::factory()->create([
        'salesman_id' => $salesman->id,
        'customer_id' => $customer->id,
        'visit_date' => $timestamp,
    ]);
    $dispatch = CatalogDispatch::factory()->create([
        'visit_id' => $visit->id,
        'salesman_id' => $salesman->id,
        'customer_id' => $customer->id,
        'dispatched_at' => $timestamp,
    ]);

    $this->actingAs($user)
        ->getJson(route('report-visit-dispatch-details', [
            'date_from' => $timestamp->toDateString(),
            'date_to' => $timestamp->toDateString(),
        ]))
        ->assertSuccessful()
        ->assertJsonPath('data.0.visit_date_iso', $visit->fresh()->visit_date->toJSON());

    $this->actingAs($user)
        ->getJson(route('report-visit-dispatch-dispatch-details', [
            'date_from' => $timestamp->toDateString(),
            'date_to' => $timestamp->toDateString(),
        ]))
        ->assertSuccessful()
        ->assertJsonPath('data.0.dispatched_at_iso', $dispatch->fresh()->dispatched_at->toJSON());
});

test('detailed visit log can be exported as excel and pdf', function () {
    $user = User::factory()->superAdmin()->create(['is_active' => true]);
    $salesman = Salesman::factory()->create();
    $customer = Customer::factory()->create([
        'customer_group_id' => CustomerGroup::factory(),
        'salesman_id' => $salesman->id,
        'shop_name' => 'Test Supermarket',
    ]);
    Visit::factory()->create([
        'code' => 'VIS-1001',
        'salesman_id' => $salesman->id,
        'customer_id' => $customer->id,
        'visit_date' => now()->subDay(),
    ]);

    $excelResponse = $this->actingAs($user)
        ->get(route('report-visit-dispatch', [
            'export' => 'excel',
            'export_type' => 'visits',
            'date_from' => now()->subDays(7)->toDateString(),
            'date_to' => now()->toDateString(),
        ]));

    $excelResponse->assertSuccessful()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
        ->assertStreamed();

    $pdfResponse = $this->actingAs($user)
        ->get(route('report-visit-dispatch', [
            'export' => 'pdf',
            'export_type' => 'visits',
            'date_from' => now()->subDays(7)->toDateString(),
            'date_to' => now()->toDateString(),
        ]));

    $pdfResponse->assertSuccessful()
        ->assertHeader('Content-Type', 'application/pdf');
});

test('detailed dispatch log can be exported as excel and pdf', function () {
    $user = User::factory()->superAdmin()->create(['is_active' => true]);
    $salesman = Salesman::factory()->create();
    $customer = Customer::factory()->create([
        'customer_group_id' => CustomerGroup::factory(),
        'salesman_id' => $salesman->id,
        'shop_name' => 'Test Supermarket',
    ]);
    CatalogDispatch::factory()->create([
        'salesman_id' => $salesman->id,
        'customer_id' => $customer->id,
        'dispatched_at' => now()->subDay(),
        'quantity' => 12,
    ]);

    $excelResponse = $this->actingAs($user)
        ->get(route('report-visit-dispatch', [
            'export' => 'excel',
            'export_type' => 'dispatches',
            'date_from' => now()->subDays(7)->toDateString(),
            'date_to' => now()->toDateString(),
        ]));

    $excelResponse->assertSuccessful()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
        ->assertStreamed();

    $pdfResponse = $this->actingAs($user)
        ->get(route('report-visit-dispatch', [
            'export' => 'pdf',
            'export_type' => 'dispatches',
            'date_from' => now()->subDays(7)->toDateString(),
            'date_to' => now()->toDateString(),
        ]));

    $pdfResponse->assertSuccessful()
        ->assertHeader('Content-Type', 'application/pdf');
});

test('visit dispatch report data normalizes visit_type visit to follow_up', function () {
    $user = User::factory()->superAdmin()->create(['is_active' => true]);
    $salesman = Salesman::factory()->create();
    $customer = Customer::factory()->create([
        'customer_group_id' => CustomerGroup::factory(),
        'salesman_id' => $salesman->id,
    ]);

    Visit::factory()->create([
        'salesman_id' => $salesman->id,
        'customer_id' => $customer->id,
        'visit_date' => now()->subDay(),
        'visit_type' => 'follow_up',
    ]);

    // Query with visit_type=visit should normalize to follow_up and return the visit
    $response = $this->actingAs($user)
        ->getJson(route('report-visit-dispatch-data', [
            'salesman_id' => $salesman->id,
            'visit_type' => 'visit',
            'date_from' => now()->subDays(7)->toDateString(),
            'date_to' => now()->toDateString(),
        ]));

    $response->assertSuccessful()
        ->assertJsonPath('kpis.total_visits.value', 1);

    // Query details with visit_type=visit should also return the visit
    $detailsResponse = $this->actingAs($user)
        ->getJson(route('report-visit-dispatch-details', [
            'salesman_id' => $salesman->id,
            'visit_type' => 'visit',
            'date_from' => now()->subDays(7)->toDateString(),
            'date_to' => now()->toDateString(),
        ]));

    $detailsResponse->assertSuccessful()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.visit_type', 'follow_up');
});

test('visit dispatch report includes opening stock in trend graph and pie chart breakdown', function () {
    $user = User::factory()->superAdmin()->create(['is_active' => true]);
    $salesman = Salesman::factory()->create();
    $customer = Customer::factory()->create([
        'customer_group_id' => CustomerGroup::factory(),
        'salesman_id' => $salesman->id,
    ]);

    $catalog = Catalog::factory()->create();

    // 1 Dispatch
    CatalogDispatch::factory()->create([
        'salesman_id' => $salesman->id,
        'customer_id' => $customer->id,
        'catalog_id' => $catalog->id,
        'quantity' => 10,
        'dispatched_at' => now()->subDay(),
    ]);

    // 1 Opening Stock
    OpeningStock::query()->create([
        'code' => 'OS-VD-01',
        'customer_id' => $customer->id,
        'catalog_id' => $catalog->id,
        'quantity' => 5,
        'added_by' => $salesman->user_id,
        'added_at' => now()->subDay(),
    ]);

    $response = $this->actingAs($user)
        ->getJson(route('report-visit-dispatch-data', [
            'date_from' => now()->subDays(3)->toDateString(),
            'date_to' => now()->toDateString(),
        ]));

    $response->assertSuccessful();

    // KPI total dispatches should include opening stock count (1 dispatch + 1 opening stock = 2)
    $response->assertJsonPath('kpis.total_dispatches.value', 2);
    $response->assertJsonPath('kpis.dispatched_quantity.value', 15);

    // Pie chart / visit_types: distribution count should include opening stock count
    $visitTypes = collect($response->json('visit_types'));
    $distribution = $visitTypes->firstWhere('type', 'distribution');
    expect($distribution)->not->toBeNull()
        ->and($distribution['count'])->toBe(2);

    // Trend line: dispatches sum on the trend line should be 2
    $trend = $response->json('trend');
    $totalTrendDispatches = array_sum($trend['dispatches']);
    expect($totalTrendDispatches)->toBe(2);
});

test('visit dispatch report filters by catalog_id', function () {
    $user = User::factory()->superAdmin()->create(['is_active' => true]);
    $salesman = Salesman::factory()->create();
    $customer = Customer::factory()->create([
        'customer_group_id' => CustomerGroup::factory(),
        'salesman_id' => $salesman->id,
    ]);

    $catalogA = Catalog::factory()->create(['name' => 'Catalog Alpha']);
    $catalogB = Catalog::factory()->create(['name' => 'Catalog Beta']);

    // Catalog A dispatch
    CatalogDispatch::factory()->create([
        'salesman_id' => $salesman->id,
        'customer_id' => $customer->id,
        'catalog_id' => $catalogA->id,
        'quantity' => 7,
        'dispatched_at' => now()->subDay(),
    ]);

    // Catalog B dispatch
    CatalogDispatch::factory()->create([
        'salesman_id' => $salesman->id,
        'customer_id' => $customer->id,
        'catalog_id' => $catalogB->id,
        'quantity' => 12,
        'dispatched_at' => now()->subDay(),
    ]);

    // Filter by Catalog A
    $responseA = $this->actingAs($user)
        ->getJson(route('report-visit-dispatch-data', [
            'catalog_id' => $catalogA->id,
            'date_from' => now()->subDays(3)->toDateString(),
            'date_to' => now()->toDateString(),
        ]));

    $responseA->assertSuccessful()
        ->assertJsonPath('kpis.total_dispatches.value', 1)
        ->assertJsonPath('kpis.dispatched_quantity.value', 7);

    // Filter by Catalog B
    $responseB = $this->actingAs($user)
        ->getJson(route('report-visit-dispatch-data', [
            'catalog_id' => $catalogB->id,
            'date_from' => now()->subDays(3)->toDateString(),
            'date_to' => now()->toDateString(),
        ]));

    $responseB->assertSuccessful()
        ->assertJsonPath('kpis.total_dispatches.value', 1)
        ->assertJsonPath('kpis.dispatched_quantity.value', 12);
});
