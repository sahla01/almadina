<?php

use App\Models\Branch;
use App\Models\Catalog;
use App\Models\CatalogAllocation;
use App\Models\CatalogBatch;
use App\Models\CatalogDispatch;
use App\Models\Country;
use App\Models\Customer;
use App\Models\CustomerCatalogDamage;
use App\Models\CustomerCatalogReturn;
use App\Models\CustomerGroup;
use App\Models\Salesman;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('customer returns can be reassigned to another customer and remaining salesman stock can return to godown', function () {
    $country = Country::factory()->create();
    $branch = Branch::factory()->create(['country_id' => $country->id]);
    $user = User::factory()->create([
        'role' => 'SalesMen',
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);
    $customerGroup = CustomerGroup::factory()->create();
    $salesman = Salesman::factory()->create([
        'user_id' => $user->id,
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);
    $customer = Customer::factory()->create([
        'salesman_id' => $salesman->id,
        'branch_id' => $branch->id,
        'customer_group_id' => $customerGroup->id,
    ]);
    $newCustomer = Customer::factory()->create([
        'salesman_id' => $salesman->id,
        'branch_id' => $branch->id,
        'customer_type' => 'individual',
        'latitude' => null,
        'longitude' => null,
        'customer_group_id' => $customerGroup->id,
    ]);
    $catalog = Catalog::factory()->create();
    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'available_stock' => 100,
        'allocated_stock' => 10,
    ]);
    $allocation = CatalogAllocation::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
        'quantity' => 10,
        'consumed_quantity' => 3,
    ]);
    $dispatch = CatalogDispatch::factory()->create([
        'visit_id' => null,
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'catalog_allocation_id' => $allocation->id,
        'quantity' => 3,
    ]);

    $this->actingAs($user, 'api')
        ->getJson("/api/customer/history-details/dispatch/{$dispatch->id}")
        ->assertSuccessful()
        ->assertJsonPath('result.catalog_allocation_id', $allocation->id);

    $this->actingAs($user, 'api')
        ->getJson('/api/catalog-batches')
        ->assertSuccessful()
        ->assertJsonPath('result.0.batches.0.allocations.0.catalog_allocation_id', $allocation->id);

    $this->actingAs($user, 'api')
        ->getJson('/api/salesman/stock')
        ->assertSuccessful()
        ->assertJsonPath('result.products.0.allocations.0.catalog_allocation_id', $allocation->id);

    $this->actingAs($user, 'api')
        ->postJson('/api/customer/catalog-return', [
            'customer_id' => $customer->id,
            'catalog_id' => $catalog->id,
            'catalog_allocation_id' => $allocation->id,
            'quantity' => 1,
        ])
        ->assertCreated();

    expect($allocation->fresh()->consumed_quantity)->toBe(2)
        ->and(StockMovement::query()->where('movement_type', 'return')->count())->toBe(1);

    $admin = User::factory()->superAdmin()->create(['is_active' => true]);
    $this->actingAs($admin)
        ->getJson(route('report-customer-catalog-returns-data', ['kind' => 'return']))
        ->assertSuccessful()
        ->assertJsonPath('totals.total_quantity', 1)
        ->assertJsonPath('data.data.0.customer.id', $customer->id)
        ->assertJsonPath('data.data.0.salesman.id', $salesman->id);

    $this->actingAs($user, 'api')
        ->getJson("/api/salesman/customers/{$customer->id}")
        ->assertSuccessful()
        ->assertJsonPath('result.total_catalogues', 2);

    $this->actingAs($user, 'api')
        ->postJson('/api/catalog-dispatch', [
            'customer_id' => $newCustomer->id,
            'items' => [
                ['catalog_id' => $catalog->id, 'quantity' => 1],
            ],
        ])
        ->assertSuccessful();

    expect(CatalogDispatch::query()
        ->where('customer_id', $newCustomer->id)
        ->where('catalog_allocation_id', $allocation->id)
        ->sum('quantity'))->toBe(1)
        ->and($allocation->fresh()->consumed_quantity)->toBe(3);

    $this->actingAs($user, 'api')
        ->postJson('/api/salesman/catalog-return', [
            'catalog_id' => $catalog->id,
            'catalog_allocation_id' => $allocation->id,
            'quantity' => 2,
        ])
        ->assertCreated();

    expect($allocation->fresh()->returned_quantity)->toBe(2)
        ->and($batch->fresh()->available_stock)->toBe(100)
        ->and($batch->fresh()->allocated_stock)->toBe(8)
        ->and(StockMovement::query()->where('movement_type', 'outgoing')->count())->toBe(1)
        ->and(StockMovement::query()->where('movement_type', 'return')->count())->toBe(2)
        ->and(CustomerCatalogReturn::query()->sum('quantity'))->toBe(1);

    $this->actingAs($admin)->getJson(route('report-customer-catalog-returns-data', ['kind' => 'godown-return']))
        ->assertSuccessful()
        ->assertJsonPath('totals.total_quantity', 2)
        ->assertJsonPath('data.data.0.salesman.id', $salesman->id);
});

test('customer damage and loss reduce customer and saleable stock and are recorded for management handover', function () {
    $country = Country::factory()->create();
    $branch = Branch::factory()->create(['country_id' => $country->id]);
    $user = User::factory()->create([
        'role' => 'SalesMen',
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);
    $customerGroup = CustomerGroup::factory()->create();
    $salesman = Salesman::factory()->create([
        'user_id' => $user->id,
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);
    $customer = Customer::factory()->create([
        'salesman_id' => $salesman->id,
        'branch_id' => $branch->id,
        'customer_group_id' => $customerGroup->id,
    ]);
    $catalog = Catalog::factory()->create();
    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'available_stock' => 100,
        'allocated_stock' => 10,
    ]);
    $allocation = CatalogAllocation::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
        'quantity' => 10,
        'consumed_quantity' => 3,
    ]);
    CatalogDispatch::factory()->create([
        'visit_id' => null,
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'catalog_allocation_id' => $allocation->id,
        'quantity' => 3,
    ]);

    $response = $this->actingAs($user, 'api')
        ->postJson('/api/customer/catalog-damage', [
            'customer_id' => $customer->id,
            'catalog_id' => $catalog->id,
            'catalog_allocation_id' => $allocation->id,
            'type' => 'lost',
            'quantity' => 1,
        ])
        ->assertCreated()
        ->assertJsonPath('result.status', 'handed_over')
        ->assertJsonPath('result.type', 'lost');

    $damageId = $response->json('result.id');

    expect($allocation->fresh()->consumed_quantity)->toBe(2)
        ->and($allocation->fresh()->damaged_quantity)->toBe(1)
        ->and($batch->fresh()->available_stock)->toBe(99)
        ->and($batch->fresh()->allocated_stock)->toBe(9)
        ->and(CustomerCatalogDamage::query()->where('type', 'lost')->sum('quantity'))->toBe(1)
        ->and(StockMovement::query()->where('movement_type', 'damage')->sum('quantity'))->toBe(1);

    $this->actingAs($user, 'api')
        ->getJson("/api/salesman/customers/{$customer->id}")
        ->assertSuccessful()
        ->assertJsonPath('result.total_catalogues', 2);

    $director = User::factory()->director()->create([
        'country_id' => $country->id,
    ]);

    $this->actingAs($director, 'api')
        ->getJson('/api/director/customer-catalog-damages')
        ->assertSuccessful()
        ->assertJsonPath('totals.lost_quantity', 1)
        ->assertJsonPath('totals.total_quantity', 1);

    $this->actingAs($director, 'api')
        ->postJson("/api/director/customer-catalog-damages/{$damageId}/handover")
        ->assertSuccessful()
        ->assertJsonPath('result.status', 'handed_over')
        ->assertJsonPath('result.handed_over_to', $director->id);
});

test('customer profile catalog balance excludes returned and damaged quantities', function () {
    $user = User::factory()->create(['is_active' => true]);
    $customerGroup = CustomerGroup::factory()->create();
    $salesman = Salesman::factory()->create();
    $customer = Customer::factory()->create([
        'salesman_id' => $salesman->id,
        'customer_group_id' => $customerGroup->id,
    ]);
    $catalog = Catalog::factory()->create();
    $batch = CatalogBatch::factory()->create(['catalog_id' => $catalog->id]);
    $allocation = CatalogAllocation::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
        'quantity' => 5,
        'consumed_quantity' => 5,
    ]);

    CatalogDispatch::factory()->create([
        'visit_id' => null,
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'catalog_allocation_id' => $allocation->id,
        'quantity' => 5,
    ]);

    CustomerCatalogReturn::query()->create([
        'code' => 'RET-PROFILE-1',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'catalog_allocation_id' => $allocation->id,
        'quantity' => 1,
    ]);

    CustomerCatalogDamage::query()->create([
        'code' => 'DMG-PROFILE-1',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'catalog_allocation_id' => $allocation->id,
        'type' => 'damaged',
        'quantity' => 2,
    ]);

    $this->actingAs($user)
        ->get(route('customers.show', $customer))
        ->assertSuccessful()
        ->assertViewHas('customerCatalogSummary', fn ($summary): bool => $summary->first()['count'] === 2);
});

test('damaged catalog reports accept optional photos and show customer and salesman in management reports', function () {
    Storage::fake('public');

    $country = Country::factory()->create();
    $branch = Branch::factory()->create(['country_id' => $country->id]);
    $salesmanUser = User::factory()->create([
        'role' => 'SalesMen',
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);
    $customerGroup = CustomerGroup::factory()->create();
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'country_id' => $country->id,
        'branch_id' => $branch->id,
    ]);
    $customer = Customer::factory()->create([
        'name' => 'Report Customer',
        'salesman_id' => $salesman->id,
        'branch_id' => $branch->id,
        'customer_group_id' => $customerGroup->id,
    ]);
    $catalog = Catalog::factory()->create();
    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'available_stock' => 20,
        'allocated_stock' => 5,
    ]);
    $allocation = CatalogAllocation::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
        'quantity' => 5,
        'consumed_quantity' => 1,
    ]);
    CatalogDispatch::factory()->create([
        'visit_id' => null,
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'catalog_allocation_id' => $allocation->id,
        'quantity' => 1,
    ]);

    $endpoint = '/api/customer/catalog-damage';
    $payload = [
        'customer_id' => $customer->id,
        'catalog_id' => $catalog->id,
        'catalog_allocation_id' => $allocation->id,
        'type' => 'damaged',
        'quantity' => 1,
    ];

    $onePixelPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jL1sAAAAASUVORK5CYII=');

    $response = $this->actingAs($salesmanUser, 'api')
        ->post($endpoint, [
            ...$payload,
            'image' => UploadedFile::fake()->createWithContent('evidence.png', $onePixelPng),
        ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('result.customer_id', $customer->id)
        ->assertJsonPath('result.salesman_id', $salesman->id);

    $damage = CustomerCatalogDamage::query()->findOrFail($response->json('result.id'));
    expect($damage->image_path)->not->toBeNull()
        ->and(Storage::disk('public')->exists($damage->image_path))->toBeTrue();

    $admin = User::factory()->superAdmin()->create(['is_active' => true]);

    $this->actingAs($admin)
        ->get(route('report-customer-catalog-activity'))
        ->assertSuccessful()
        ->assertSee('customer-catalog-activity-app', false)
        ->assertSee('Catalog Damage / Loss', false)
        ->assertSee('Catalog damage and loss report', false);

    $this->get(route('report-customer-catalog-returns'))
        ->assertSuccessful()
        ->assertSee('Catalog Returns', false)
        ->assertSee('data-kind="return"', false)
        ->assertSee(route('report-customer-catalog-returns-data'), false);

    $this->getJson(route('report-customer-catalog-activity-data', [
        'kind' => 'damage',
        'search' => 'Report Customer',
    ]))
        ->assertSuccessful()
        ->assertJsonPath('totals.damaged_quantity', 1)
        ->assertJsonPath('data.data.0.customer.id', $customer->id)
        ->assertJsonPath('data.data.0.salesman.id', $salesman->id)
        ->assertJsonPath('data.data.0.image_url', Storage::disk('public')->url($damage->image_path));

    $this->getJson(route('report-customer-catalog-returns-data', ['kind' => 'damage']))
        ->assertSuccessful()
        ->assertJsonPath('totals.damaged_quantity', 1);

    $this->postJson(route('report-customer-catalog-activity-handover', $damage))
        ->assertSuccessful()
        ->assertJsonPath('result.status', 'handed_over');
});
