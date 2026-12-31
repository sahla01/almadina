<?php

use App\Models\Catalog;
use App\Models\CatalogActivity;
use App\Models\CatalogAllocation;
use App\Models\CatalogBatch;
use App\Models\CatalogDispatch;
use App\Models\Customer;
use App\Models\CustomerCatalogDamage;
use App\Models\CustomerCatalogReturn;
use App\Models\CustomerGroup;
use App\Models\Notification;
use App\Models\OpeningStock;
use App\Models\Role;
use App\Models\Salesman;
use App\Models\SalesmanCatalogReturn;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Visit;
use App\Services\SalesmanService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function catalogActivityContext(int $issuedQuantity = 0): array
{
    $user = User::factory()->create(['is_active' => true]);
    $salesman = Salesman::factory()->create(['user_id' => $user->id]);
    $customerGroup = CustomerGroup::factory()->create();
    $customer = Customer::factory()->create([
        'salesman_id' => $salesman->id,
        'customer_group_id' => $customerGroup->id,
    ]);
    $catalog = Catalog::factory()->create();
    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'available_stock' => 10,
        'allocated_stock' => 10,
    ]);
    $allocation = CatalogAllocation::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
        'quantity' => 10,
        'consumed_quantity' => $issuedQuantity,
        'returned_quantity' => 0,
        'damaged_quantity' => 0,
        'status' => 'active',
    ]);

    if ($issuedQuantity > 0) {
        CatalogDispatch::factory()->create([
            'customer_id' => $customer->id,
            'salesman_id' => $salesman->id,
            'catalog_id' => $catalog->id,
            'catalog_batch_id' => $batch->id,
            'catalog_allocation_id' => $allocation->id,
            'quantity' => $issuedQuantity,
        ]);
    }

    return compact('user', 'salesman', 'customer', 'catalog', 'batch', 'allocation');
}

test('catalog activity API records customer returns damage and loss as arrays without requiring damage images', function () {
    $context = catalogActivityContext(4);

    $this->actingAs($context['user'], 'api')
        ->postJson('/api/return-damage-store', [
            'source' => 'customer',
            'customer_id' => $context['customer']->id,
            'return' => [[
                'catalog_id' => $context['catalog']->id,
                'catalog_allocation_id' => $context['allocation']->id,
                'quantity' => 1,
            ]],
            'damage' => [[
                'catalog_id' => $context['catalog']->id,
                'catalog_allocation_id' => $context['allocation']->id,
                'quantity' => 1,
            ]],
            'loss' => [[
                'catalog_id' => $context['catalog']->id,
                'catalog_allocation_id' => $context['allocation']->id,
                'quantity' => 1,
            ]],
        ])
        ->assertCreated()
        ->assertJsonCount(1, 'result.return')
        ->assertJsonCount(1, 'result.damage')
        ->assertJsonCount(1, 'result.loss')
        ->assertJsonPath('result.damage.0.image_path', null)
        ->assertJsonPath('result.loss.0.type', 'lost');

    expect(CustomerCatalogDamage::query()->count())->toBe(2)
        ->and($context['allocation']->fresh()->consumed_quantity)->toBe(1);
});

test('customer catalog options only include catalogs with a remaining customer balance', function () {
    $context = catalogActivityContext(3);

    $this->actingAs($context['user'], 'api')
        ->getJson('/api/customer/'.$context['customer']->id.'/catalogs')
        ->assertSuccessful()
        ->assertJsonPath('data.0.catalog_id', $context['catalog']->id)
        ->assertJsonPath('data.0.available_quantity', 3);
});

test('customer catalog return activities and notifications use the shop name', function () {
    $context = catalogActivityContext(2);
    $context['customer']->update([
        'name' => 'Customer Contact Name',
        'shop_name' => 'Al Madina Shop',
    ]);

    $this->actingAs($context['user'], 'api')
        ->postJson('/api/customer/catalog-return', [
            'customer_id' => $context['customer']->id,
            'catalog_id' => $context['catalog']->id,
            'catalog_allocation_id' => $context['allocation']->id,
            'quantity' => 1,
        ])
        ->assertCreated();

    expect(Notification::query()
        ->where('type', 'customer_catalog_return')
        ->value('message'))->toContain('Al Madina Shop')
        ->not->toContain('Customer Contact Name');

    $activities = app(SalesmanService::class)->recentActivities($context['user']);
    $returnActivity = collect($activities['result']['data'])->firstWhere('type', 'return');

    expect($returnActivity['title'])->toContain('Al Madina Shop')
        ->not->toContain('Customer Contact Name');
});

test('salesman activity endpoints return current visits dispatches and normalized notifications', function () {
    $context = catalogActivityContext(2);
    Visit::factory()->create([
        'customer_id' => $context['customer']->id,
        'salesman_id' => $context['salesman']->id,
    ]);

    $visitNotification = Notification::query()->create([
        'user_id' => $context['user']->id,
        'salesman_id' => $context['salesman']->id,
        'title' => 'Visit completed',
        'message' => 'A visit was completed.',
        'type' => 'visit_completed',
        'reference_type' => Visit::class,
        'reference_id' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    Notification::query()->create([
        'user_id' => $context['user']->id,
        'salesman_id' => $context['salesman']->id,
        'title' => 'Catalog dispatched',
        'message' => 'Catalogs were dispatched.',
        'type' => 'catalog_dispatch',
        'reference_type' => CatalogDispatch::class,
        'reference_id' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($context['user'], 'api')
        ->getJson('/api/salesman/dashboard')
        ->assertSuccessful()
        ->assertJsonPath('status', true)
        ->assertJsonPath('result.notification_count', 2)
        ->assertJsonFragment(['type' => 'visit'])
        ->assertJsonFragment(['type' => 'dispatch']);

    $this->actingAs($context['user'], 'api')
        ->getJson('/api/salesman/recent-activities')
        ->assertSuccessful()
        ->assertJsonFragment(['type' => 'visit'])
        ->assertJsonFragment(['type' => 'dispatch']);

    $this->actingAs($context['user'], 'api')
        ->getJson('/api/notifications')
        ->assertSuccessful()
        ->assertJsonPath('result.data.0.activity_type', 'dispatch')
        ->assertJsonPath('result.data.1.activity_type', 'visit');

    expect($visitNotification->refresh()->activity_type)->toBe('visit');
});

test('opening stock returns are allocated to the salesman while remaining customer stock is updated', function () {
    $context = catalogActivityContext();

    $allocationCount = CatalogAllocation::query()->count();
    $movementCount = StockMovement::query()->count();

    $this->actingAs($context['user'], 'api')
        ->postJson('/api/opening-stock', [
            'customer_id' => $context['customer']->id,
            'items' => [[
                'catalog_id' => $context['catalog']->id,
                'quantity' => 5,
            ]],
        ])
        ->assertSuccessful()
        ->assertJsonPath('success', true);

    expect(OpeningStock::query()->where('customer_id', $context['customer']->id)->sum('quantity'))->toBe(5)
        ->and(CatalogAllocation::query()->count())->toBe($allocationCount)
        ->and(StockMovement::query()->count())->toBe($movementCount)
        ->and(CatalogDispatch::query()->count())->toBe(0);

    $this->actingAs($context['user'], 'api')
        ->getJson('/api/customer/'.$context['customer']->id.'/catalogs')
        ->assertSuccessful()
        ->assertJsonPath('data.0.catalog_id', $context['catalog']->id)
        ->assertJsonPath('data.0.available_quantity', 5)
        ->assertJsonPath('data.0.is_opening_stock', true);

    $this->actingAs($context['user'], 'api')
        ->postJson('/api/return-damage-store', [
            'source' => 'customer',
            'customer_id' => $context['customer']->id,
            'return' => [[
                'catalog_id' => $context['catalog']->id,
                'quantity' => 2,
            ]],
            'damage' => [[
                'catalog_id' => $context['catalog']->id,
                'quantity' => 1,
            ]],
        ])
        ->assertCreated();

    expect(CustomerCatalogReturn::query()->value('catalog_allocation_id'))->not->toBeNull()
        ->and(CustomerCatalogDamage::query()->value('catalog_allocation_id'))->toBeNull()
        ->and($context['batch']->fresh()->available_stock)->toBe(10)
        ->and($context['batch']->fresh()->allocated_stock)->toBe(10);

    $openingReturnBatch = CatalogBatch::query()
        ->where('batch_number', 'like', 'OPENING-RETURN-%')
        ->firstOrFail();

    expect($openingReturnBatch->available_stock)->toBe(2)
        ->and($openingReturnBatch->allocated_stock)->toBe(2)
        ->and(CatalogAllocation::query()
            ->where('source_type', 'opening_return')
            ->where('salesman_id', $context['salesman']->id)
            ->value('quantity'))->toBe(2);

    $this->actingAs($context['user'], 'api')
        ->getJson('/api/customer/'.$context['customer']->id.'/catalogs')
        ->assertSuccessful()
        ->assertJsonPath('data.0.available_quantity', 2);
});

test('opening stock return creates a salesman allocation when the salesman has no other allocation', function () {
    $context = catalogActivityContext();
    $context['allocation']->delete();

    OpeningStock::query()->create([
        'code' => 'OS-OPENING-RETURN-01',
        'catalog_id' => $context['catalog']->id,
        'customer_id' => $context['customer']->id,
        'quantity' => 4,
        'added_by' => $context['user']->id,
        'added_at' => now(),
    ]);

    $this->actingAs($context['user'], 'api')
        ->postJson('/api/return-damage-store', [
            'source' => 'customer',
            'customer_id' => $context['customer']->id,
            'return' => [[
                'catalog_id' => $context['catalog']->id,
                'quantity' => 2,
            ]],
        ])
        ->assertCreated();

    expect(CatalogAllocation::query()
        ->where('source_type', 'opening_return')
        ->where('salesman_id', $context['salesman']->id)
        ->value('quantity'))->toBe(2)
        ->and(CatalogBatch::query()
            ->where('batch_number', 'like', 'OPENING-RETURN-%')
            ->where('catalog_id', $context['catalog']->id)
            ->value('allocated_stock'))->toBe(2);
});

test('customer details only lists the remaining opening stock balance', function () {
    $context = catalogActivityContext();

    OpeningStock::query()->create([
        'code' => 'OS-CUSTOMER-DETAIL-01',
        'catalog_id' => $context['catalog']->id,
        'customer_id' => $context['customer']->id,
        'quantity' => 5,
        'added_by' => $context['user']->id,
        'added_at' => now(),
    ]);

    CustomerCatalogReturn::query()->create([
        'code' => 'CRET-CUSTOMER-DETAIL-01',
        'customer_id' => $context['customer']->id,
        'salesman_id' => $context['salesman']->id,
        'catalog_id' => $context['catalog']->id,
        'quantity' => 2,
        'returned_at' => now(),
        'created_by' => $context['user']->id,
    ]);

    $this->actingAs($context['user'], 'api')
        ->getJson('/api/salesman/customers/'.$context['customer']->id)
        ->assertSuccessful()
        ->assertJsonPath('result.opening_stocks.0.quantity', 3);

    CustomerCatalogReturn::query()->create([
        'code' => 'CRET-CUSTOMER-DETAIL-02',
        'customer_id' => $context['customer']->id,
        'salesman_id' => $context['salesman']->id,
        'catalog_id' => $context['catalog']->id,
        'quantity' => 3,
        'returned_at' => now(),
        'created_by' => $context['user']->id,
    ]);

    $this->actingAs($context['user'], 'api')
        ->getJson('/api/salesman/customers/'.$context['customer']->id)
        ->assertSuccessful()
        ->assertJsonCount(0, 'result.opening_stocks');
});

test('updating opening stock with another catalog does not apply prior returns again', function () {
    $context = catalogActivityContext();
    $catalogB = Catalog::factory()->create();
    $catalogC = Catalog::factory()->create();

    $this->actingAs($context['user'], 'api')
        ->postJson('/api/opening-stock', [
            'customer_id' => $context['customer']->id,
            'items' => [[
                'catalog_id' => $context['catalog']->id,
                'quantity' => 5,
            ]],
        ])
        ->assertSuccessful();

    $this->actingAs($context['user'], 'api')
        ->postJson('/api/return-damage-store', [
            'source' => 'customer',
            'customer_id' => $context['customer']->id,
            'return' => [[
                'catalog_id' => $context['catalog']->id,
                'quantity' => 1,
            ]],
        ])
        ->assertCreated();

    $this->actingAs($context['user'], 'api')
        ->putJson('/api/opening-stock', [
            'customer_id' => $context['customer']->id,
            'items' => [
                ['catalog_id' => $context['catalog']->id, 'quantity' => 4],
                ['catalog_id' => $catalogB->id, 'quantity' => 5],
            ],
        ])
        ->assertSuccessful()
        ->assertJsonPath('success', true);

    $catalogsAfterFirstUpdate = collect($this->actingAs($context['user'], 'api')
        ->getJson("/api/customer/{$context['customer']->id}/catalogs")
        ->assertSuccessful()
        ->json('data'))->keyBy('catalog_id');

    expect($catalogsAfterFirstUpdate->get($context['catalog']->id)['available_quantity'])->toBe(4)
        ->and($catalogsAfterFirstUpdate->get($catalogB->id)['available_quantity'])->toBe(5);

    $this->actingAs($context['user'], 'api')
        ->postJson('/api/return-damage-store', [
            'source' => 'customer',
            'customer_id' => $context['customer']->id,
            'return' => [[
                'catalog_id' => $catalogB->id,
                'quantity' => 1,
            ]],
        ])
        ->assertCreated();

    $this->actingAs($context['user'], 'api')
        ->putJson('/api/opening-stock', [
            'customer_id' => $context['customer']->id,
            'items' => [
                ['catalog_id' => $context['catalog']->id, 'quantity' => 4],
                ['catalog_id' => $catalogB->id, 'quantity' => 4],
                ['catalog_id' => $catalogC->id, 'quantity' => 5],
            ],
        ])
        ->assertSuccessful()
        ->assertJsonPath('success', true);

    $catalogsAfterSecondUpdate = collect($this->actingAs($context['user'], 'api')
        ->getJson("/api/customer/{$context['customer']->id}/catalogs")
        ->assertSuccessful()
        ->json('data'))->keyBy('catalog_id');

    expect($catalogsAfterSecondUpdate->get($context['catalog']->id)['available_quantity'])->toBe(4)
        ->and($catalogsAfterSecondUpdate->get($catalogB->id)['available_quantity'])->toBe(4)
        ->and($catalogsAfterSecondUpdate->get($catalogC->id)['available_quantity'])->toBe(5);
});

test('customer return automatically uses dispatched allocations first and then opening stock', function () {
    $context = catalogActivityContext();
    $context['allocation']->update(['consumed_quantity' => 2]);

    CatalogDispatch::factory()->create([
        'customer_id' => $context['customer']->id,
        'salesman_id' => $context['salesman']->id,
        'catalog_id' => $context['catalog']->id,
        'catalog_batch_id' => $context['batch']->id,
        'catalog_allocation_id' => $context['allocation']->id,
        'quantity' => 2,
    ]);

    $secondBatch = CatalogBatch::factory()->create([
        'catalog_id' => $context['catalog']->id,
        'available_stock' => 10,
        'allocated_stock' => 10,
    ]);
    $secondAllocation = CatalogAllocation::factory()->create([
        'catalog_id' => $context['catalog']->id,
        'catalog_batch_id' => $secondBatch->id,
        'salesman_id' => $context['salesman']->id,
        'quantity' => 10,
        'consumed_quantity' => 8,
        'returned_quantity' => 0,
        'damaged_quantity' => 0,
        'status' => 'active',
    ]);
    CatalogDispatch::factory()->create([
        'customer_id' => $context['customer']->id,
        'salesman_id' => $context['salesman']->id,
        'catalog_id' => $context['catalog']->id,
        'catalog_batch_id' => $secondBatch->id,
        'catalog_allocation_id' => $secondAllocation->id,
        'quantity' => 8,
    ]);
    OpeningStock::query()->create([
        'code' => 'OS-FIFO-01',
        'catalog_id' => $context['catalog']->id,
        'customer_id' => $context['customer']->id,
        'quantity' => 10,
        'added_by' => $context['user']->id,
        'added_at' => now(),
    ]);

    $response = $this->actingAs($context['user'], 'api')
        ->postJson('/api/return-damage-store', [
            'source' => 'customer',
            'customer_id' => $context['customer']->id,
            'return' => [[
                'catalog_id' => $context['catalog']->id,
                'quantity' => 13,
            ]],
        ])
        ->assertCreated()
        ->assertJsonCount(3, 'result.return');

    expect($response->json('result.return.0.catalog_allocation_id'))->toBe($context['allocation']->id)
        ->and($response->json('result.return.0.quantity'))->toBe(2)
        ->and($response->json('result.return.1.catalog_allocation_id'))->toBe($secondAllocation->id)
        ->and($response->json('result.return.1.quantity'))->toBe(8)
        ->and($response->json('result.return.2.catalog_allocation_id'))->not->toBeNull()
        ->and($response->json('result.return.2.quantity'))->toBe(3)
        ->and($context['allocation']->fresh()->consumed_quantity)->toBe(0)
        ->and(CatalogBatch::query()
            ->where('batch_number', 'like', 'OPENING-RETURN-%')
            ->value('available_stock'))->toBe(3)
        ->and(CatalogBatch::query()
            ->where('batch_number', 'like', 'OPENING-RETURN-%')
            ->value('allocated_stock'))->toBe(3)
        ->and($secondAllocation->fresh()->quantity)->toBe(10)
        ->and(StockMovement::query()->where('movement_type', 'return')->sum('quantity'))->toBe(13);
});

test('customer catalog options aggregate allocations so each catalog appears once', function () {
    $context = catalogActivityContext(3);
    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $context['catalog']->id,
        'available_stock' => 10,
        'allocated_stock' => 10,
    ]);
    $allocation = CatalogAllocation::factory()->create([
        'catalog_id' => $context['catalog']->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $context['salesman']->id,
        'quantity' => 10,
        'consumed_quantity' => 4,
        'returned_quantity' => 0,
        'damaged_quantity' => 0,
        'status' => 'active',
    ]);
    CatalogDispatch::factory()->create([
        'customer_id' => $context['customer']->id,
        'salesman_id' => $context['salesman']->id,
        'catalog_id' => $context['catalog']->id,
        'catalog_batch_id' => $batch->id,
        'catalog_allocation_id' => $allocation->id,
        'quantity' => 4,
    ]);

    $this->actingAs($context['user'], 'api')
        ->getJson('/api/customer/'.$context['customer']->id.'/catalogs')
        ->assertSuccessful()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.catalog_id', $context['catalog']->id)
        ->assertJsonPath('data.0.dispatched_quantity', 7)
        ->assertJsonPath('data.0.available_quantity', 7)
        ->assertJsonCount(2, 'data.0.allocations')
        ->assertJsonPath('data.0.allocations.1.catalog_allocation_id', $allocation->id);
});

test('existing customer damage API accepts a damaged catalog without an image', function () {
    $context = catalogActivityContext(1);

    $this->actingAs($context['user'], 'api')
        ->postJson('/api/return-damage-store', [
            'source' => 'customer',
            'customer_id' => $context['customer']->id,
            'damage' => [[
                'catalog_id' => $context['catalog']->id,
                'catalog_allocation_id' => $context['allocation']->id,
                'quantity' => 1,
            ]],
        ])
        ->assertCreated()
        ->assertJsonPath('result.damage.0.image_path', null);
});

test('salesman catalog activity returns stock to godown and records damaged and lost quantities against the salesman', function () {
    $context = catalogActivityContext();

    $this->actingAs($context['user'], 'api')
        ->postJson('/api/return-damage-store', [
            'source' => 'my_stock',
            'return' => [[
                'catalog_id' => $context['catalog']->id,
                'catalog_allocation_id' => $context['allocation']->id,
                'quantity' => 2,
            ]],
            'damage' => [[
                'catalog_id' => $context['catalog']->id,
                'catalog_allocation_id' => $context['allocation']->id,
                'quantity' => 1,
            ]],
            'loss' => [[
                'catalog_id' => $context['catalog']->id,
                'catalog_allocation_id' => $context['allocation']->id,
                'quantity' => 1,
            ]],
        ])
        ->assertCreated()
        ->assertJsonCount(1, 'result.return')
        ->assertJsonCount(1, 'result.damage')
        ->assertJsonCount(1, 'result.loss')
        ->assertJsonPath('result.damage.0.customer_id', null)
        ->assertJsonPath('result.damage.0.salesman_id', $context['salesman']->id);

    expect($context['allocation']->fresh()->returned_quantity)->toBe(2)
        ->and($context['allocation']->fresh()->damaged_quantity)->toBe(2)
        ->and($context['batch']->fresh()->allocated_stock)->toBe(6)
        ->and(StockMovement::query()->where('movement_type', 'outgoing')->count())->toBe(0)
        ->and(StockMovement::query()->where('movement_type', 'return')->count())->toBe(1)
        ->and(StockMovement::query()->where('movement_type', 'damage')->count())->toBe(2);

    $admin = User::factory()->superAdmin()->create(['is_active' => true]);
    $this->actingAs($admin)
        ->getJson('/reports/customer-catalog-activity/data?kind=damage')
        ->assertSuccessful()
        ->assertJsonPath('totals.total_quantity', 2)
        ->assertJsonFragment([
            'customer_id' => null,
            'salesman_id' => $context['salesman']->id,
        ]);

    $salesmanDamage = CustomerCatalogDamage::query()->whereNull('customer_id')->firstOrFail();
    $this->postJson('/reports/customer-catalog-activity/damages/'.$salesmanDamage->id.'/handover')
        ->assertSuccessful()
        ->assertJsonPath('result.status', 'handed_over');
});

test('catalog activity rejects damage images on loss entries', function () {
    $context = catalogActivityContext(1);

    $this->actingAs($context['user'], 'api')
        ->postJson('/api/return-damage-store', [
            'source' => 'customer',
            'customer_id' => $context['customer']->id,
            'loss' => [[
                'catalog_id' => $context['catalog']->id,
                'catalog_allocation_id' => $context['allocation']->id,
                'quantity' => 1,
                'image' => 'not-allowed.jpg',
            ]],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['loss.0.image']);
});

test('customer damage and return automatically select allocation with available stock when multiple allocations exist', function () {
    $user = User::factory()->create(['is_active' => true]);
    $salesman = Salesman::factory()->create(['user_id' => $user->id]);
    $customerGroup = CustomerGroup::factory()->create();
    $customer = Customer::factory()->create([
        'salesman_id' => $salesman->id,
        'customer_group_id' => $customerGroup->id,
    ]);
    $catalog = Catalog::factory()->create();

    $batch1 = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'available_stock' => 10,
        'allocated_stock' => 10,
    ]);
    $allocation1 = CatalogAllocation::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch1->id,
        'salesman_id' => $salesman->id,
        'quantity' => 10,
        'consumed_quantity' => 2,
        'status' => 'active',
    ]);
    CatalogDispatch::factory()->create([
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch1->id,
        'catalog_allocation_id' => $allocation1->id,
        'quantity' => 2,
    ]);
    // Customer returned 2, so allocation1 has available customer balance = 0!
    CustomerCatalogReturn::query()->create([
        'code' => 'CRET-00001',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch1->id,
        'catalog_allocation_id' => $allocation1->id,
        'quantity' => 2,
        'returned_at' => now(),
        'created_by' => $user->id,
    ]);

    $batch2 = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'available_stock' => 10,
        'allocated_stock' => 10,
    ]);
    $allocation2 = CatalogAllocation::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch2->id,
        'salesman_id' => $salesman->id,
        'quantity' => 10,
        'consumed_quantity' => 3,
        'status' => 'active',
    ]);
    CatalogDispatch::factory()->create([
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch2->id,
        'catalog_allocation_id' => $allocation2->id,
        'quantity' => 3,
    ]);
    // Allocation 2 has available customer balance = 3!

    // Salesman reports customer damage with quantity 1, passing allocation1 (which has 0 available)
    $this->actingAs($user, 'api')
        ->postJson('/api/return-damage-store', [
            'source' => 'customer',
            'customer_id' => $customer->id,
            'damage' => [[
                'catalog_id' => $catalog->id,
                'catalog_allocation_id' => $allocation1->id,
                'quantity' => 1,
            ]],
            'loss' => [[
                'catalog_id' => $catalog->id,
                'catalog_allocation_id' => $allocation1->id,
                'quantity' => 1,
            ]],
        ])
        ->assertCreated()
        ->assertJsonPath('result.damage.0.catalog_allocation_id', $allocation2->id)
        ->assertJsonPath('result.loss.0.catalog_allocation_id', $allocation2->id);

    expect($allocation2->fresh()->consumed_quantity)->toBe(1)
        ->and($allocation2->fresh()->damaged_quantity)->toBe(2);

    // Salesman reports customer return with quantity 1, passing allocation1 (which still has 0 available)
    $this->actingAs($user, 'api')
        ->postJson('/api/return-damage-store', [
            'source' => 'customer',
            'customer_id' => $customer->id,
            'return' => [[
                'catalog_id' => $catalog->id,
                'catalog_allocation_id' => $allocation1->id,
                'quantity' => 1,
            ]],
        ])
        ->assertCreated()
        ->assertJsonPath('result.return.0.catalog_allocation_id', $allocation2->id);

    expect($allocation2->fresh()->consumed_quantity)->toBe(0);

    // The customer's balance is now empty after 3 dispatched, 1 damaged, 1 lost, and 1 returned.
    $this->actingAs($user, 'api')
        ->postJson('/api/return-damage-store', [
            'source' => 'customer',
            'customer_id' => $customer->id,
            'return' => [[
                'catalog_id' => $catalog->id,
                'catalog_allocation_id' => $allocation1->id,
                'quantity' => 5,
            ]],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['quantity']);
});

test('return-damage details fetches specific return entry by return_id for customer without merging other returns or damages', function () {
    $context = catalogActivityContext(5);
    $user = $context['user'];
    $salesman = $context['salesman'];
    $customer = $context['customer'];
    $catalog = $context['catalog'];
    $batch = $context['batch'];
    $allocation = $context['allocation'];

    $return1 = CustomerCatalogReturn::query()->create([
        'code' => 'CRET-00101',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'catalog_allocation_id' => $allocation->id,
        'quantity' => 2,
        'returned_at' => now()->subDay(),
        'notes' => 'First return entry',
        'created_by' => $user->id,
    ]);

    $return2 = CustomerCatalogReturn::query()->create([
        'code' => 'CRET-00102',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'catalog_allocation_id' => $allocation->id,
        'quantity' => 3,
        'returned_at' => now(),
        'notes' => 'Second return entry',
        'created_by' => $user->id,
    ]);

    // Also create damage for the customer to ensure it is not included when fetching return details by return_id
    CustomerCatalogDamage::query()->create([
        'code' => 'CDAM-00101',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'catalog_allocation_id' => $allocation->id,
        'quantity' => 1,
        'type' => 'damaged',
        'reported_at' => now(),
        'created_by' => $user->id,
    ]);

    // Fetch details of return 1 by return_id
    $response1 = $this->actingAs($user, 'api')
        ->getJson('/api/salesman/return-damage/details?source=customer&return_id='.$return1->id)
        ->assertSuccessful()
        ->assertJsonPath('result.return_id', $return1->id)
        ->assertJsonPath('result.return_code', 'CRET-00101')
        ->assertJsonPath('result.customer.id', $customer->id)
        ->assertJsonPath('result.summary.return', 2)
        ->assertJsonPath('result.summary.damage', 0)
        ->assertJsonPath('result.catalogs.0.return_quantity', 2)
        ->assertJsonPath('result.catalogs.0.damage_quantity', 0)
        ->assertJsonPath('result.catalogs.0.remark', 'First return entry');

    // Fetch details of return 2 by return_id
    $response2 = $this->actingAs($user, 'api')
        ->getJson('/api/salesman/return-damage/details?source=customer&return_id='.$return2->id)
        ->assertSuccessful()
        ->assertJsonPath('result.return_id', $return2->id)
        ->assertJsonPath('result.return_code', 'CRET-00102')
        ->assertJsonPath('result.summary.return', 3)
        ->assertJsonPath('result.summary.damage', 0)
        ->assertJsonPath('result.catalogs.0.return_quantity', 3)
        ->assertJsonPath('result.catalogs.0.remark', 'Second return entry');
});

test('return-damage details fetches specific return entry by return_id for my_stock', function () {
    $context = catalogActivityContext(0);
    $user = $context['user'];
    $salesman = $context['salesman'];
    $catalog = $context['catalog'];
    $batch = $context['batch'];
    $allocation = $context['allocation'];

    $myReturn1 = SalesmanCatalogReturn::query()->create([
        'code' => 'SRET-00101',
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'catalog_allocation_id' => $allocation->id,
        'quantity' => 1,
        'returned_at' => now()->subDay(),
        'notes' => 'My stock return entry 1',
        'created_by' => $user->id,
    ]);

    $myReturn2 = SalesmanCatalogReturn::query()->create([
        'code' => 'SRET-00102',
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'catalog_allocation_id' => $allocation->id,
        'quantity' => 4,
        'returned_at' => now(),
        'notes' => 'My stock return entry 2',
        'created_by' => $user->id,
    ]);

    // Fetch details of myReturn 1 by return_id
    $this->actingAs($user, 'api')
        ->getJson('/api/salesman/return-damage/details?source=my_stock&return_id='.$myReturn1->id)
        ->assertSuccessful()
        ->assertJsonPath('result.return_id', $myReturn1->id)
        ->assertJsonPath('result.return_code', 'SRET-00101')
        ->assertJsonPath('result.summary.return', 1)
        ->assertJsonPath('result.catalogs.0.return_quantity', 1)
        ->assertJsonPath('result.catalogs.0.remark', 'My stock return entry 1');

    // Fetch details of myReturn 2 by return_id
    $this->actingAs($user, 'api')
        ->getJson('/api/salesman/return-damage/details?source=my_stock&return_id='.$myReturn2->id)
        ->assertSuccessful()
        ->assertJsonPath('result.return_id', $myReturn2->id)
        ->assertJsonPath('result.return_code', 'SRET-00102')
        ->assertJsonPath('result.summary.return', 4)
        ->assertJsonPath('result.catalogs.0.return_quantity', 4)
        ->assertJsonPath('result.catalogs.0.remark', 'My stock return entry 2');
});

test('return-damage details handles customer_id fallback and returns 404 for invalid return_id', function () {
    $context = catalogActivityContext(3);
    $user = $context['user'];
    $salesman = $context['salesman'];
    $customer = $context['customer'];
    $catalog = $context['catalog'];
    $batch = $context['batch'];
    $allocation = $context['allocation'];

    CustomerCatalogReturn::query()->create([
        'code' => 'CRET-00201',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'catalog_allocation_id' => $allocation->id,
        'quantity' => 1,
        'returned_at' => now(),
        'created_by' => $user->id,
    ]);

    // Fetching by customer_id without return_id works as summary
    $this->actingAs($user, 'api')
        ->getJson('/api/salesman/return-damage/details?source=customer&customer_id='.$customer->id)
        ->assertSuccessful()
        ->assertJsonPath('result.customer.id', $customer->id)
        ->assertJsonPath('result.summary.return', 1);

    // Fetching with non-existent return_id returns 404
    $this->actingAs($user, 'api')
        ->getJson('/api/salesman/return-damage/details?source=customer&return_id=999999')
        ->assertNotFound();

    $this->actingAs($user, 'api')
        ->getJson('/api/salesman/return-damage/details?source=my_stock&return_id=999999')
        ->assertNotFound();
});

test('return-damage details works with source and id parameters', function () {
    $context = catalogActivityContext(5);
    $user = $context['user'];
    $salesman = $context['salesman'];
    $customer = $context['customer'];
    $catalog = $context['catalog'];
    $allocation = $context['allocation'];

    // Create a CatalogActivity via store API
    $response = $this->actingAs($user, 'api')
        ->postJson('/api/return-damage-store', [
            'source' => 'customer',
            'customer_id' => $customer->id,
            'return' => [[
                'catalog_id' => $catalog->id,
                'catalog_allocation_id' => $allocation->id,
                'quantity' => 2,
                'notes' => 'Customer returned 2 units',
            ]],
            'damage' => [[
                'catalog_id' => $catalog->id,
                'catalog_allocation_id' => $allocation->id,
                'quantity' => 1,
                'notes' => 'Damaged by customer',
            ]],
        ])
        ->assertCreated();

    $activity = CatalogActivity::query()->where('salesman_id', $salesman->id)->latest('id')->firstOrFail();

    // Call details with ?source=customer&id=124 (user request scenario)
    $this->actingAs($user, 'api')
        ->getJson('/api/salesman/return-damage/details?source=customer&id='.$activity->id)
        ->assertSuccessful()
        ->assertJsonPath('result.id', $activity->id)
        ->assertJsonPath('result.source', 'customer')
        ->assertJsonPath('result.customer.id', $customer->id)
        ->assertJsonPath('result.summary.return', 2)
        ->assertJsonPath('result.summary.damage', 1);

    // Call details with just ?id=124
    $this->actingAs($user, 'api')
        ->getJson('/api/salesman/return-damage/details?id='.$activity->id)
        ->assertSuccessful()
        ->assertJsonPath('result.id', $activity->id)
        ->assertJsonPath('result.source', 'customer');

    // Call details with invalid id returns 404
    $this->actingAs($user, 'api')
        ->getJson('/api/salesman/return-damage/details?source=customer&id=999999')
        ->assertNotFound();

    // Fallback: if id is a CustomerCatalogReturn id, it resolves correctly
    $customerReturn = CustomerCatalogReturn::query()->where('customer_id', $customer->id)->firstOrFail();
    $this->actingAs($user, 'api')
        ->getJson('/api/salesman/return-damage/details?source=customer&return_id='.$customerReturn->id)
        ->assertSuccessful()
        ->assertJsonPath('result.return_id', $customerReturn->id);
});

test('reassigned customer catalogs can be seen and returned by the new salesman', function () {
    $sanuUser = User::factory()->create(['is_active' => true]);
    $sanu = Salesman::factory()->create(['user_id' => $sanuUser->id]);

    $rahulUser = User::factory()->create(['is_active' => true]);
    $rahul = Salesman::factory()->create(['user_id' => $rahulUser->id]);

    $customerGroup = CustomerGroup::factory()->create();
    $customer = Customer::factory()->create([
        'salesman_id' => $sanu->id,
        'customer_group_id' => $customerGroup->id,
    ]);

    $catalog = Catalog::factory()->create();
    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'available_stock' => 10,
        'allocated_stock' => 10,
    ]);

    $sanuAllocation = CatalogAllocation::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $sanu->id,
        'quantity' => 10,
        'consumed_quantity' => 4,
        'returned_quantity' => 0,
        'damaged_quantity' => 0,
        'status' => 'active',
    ]);

    CatalogDispatch::factory()->create([
        'customer_id' => $customer->id,
        'salesman_id' => $sanu->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'catalog_allocation_id' => $sanuAllocation->id,
        'quantity' => 4,
    ]);

    // Customer is now reassigned to Rahul
    $customer->update(['salesman_id' => $rahul->id]);

    // Rahul can see the customer's catalog in customer/{id}/catalogs
    $this->actingAs($rahulUser, 'api')
        ->getJson('/api/customer/'.$customer->id.'/catalogs')
        ->assertSuccessful()
        ->assertJsonPath('data.0.catalog_id', $catalog->id)
        ->assertJsonPath('data.0.available_quantity', 4);

    // Rahul can return the catalog on behalf of the customer
    $this->actingAs($rahulUser, 'api')
        ->postJson('/api/return-damage-store', [
            'source' => 'customer',
            'customer_id' => $customer->id,
            'return' => [[
                'catalog_id' => $catalog->id,
                'catalog_allocation_id' => $sanuAllocation->id,
                'quantity' => 2,
            ]],
            'damage' => [[
                'catalog_id' => $catalog->id,
                'catalog_allocation_id' => $sanuAllocation->id,
                'quantity' => 1,
            ]],
        ])
        ->assertCreated()
        ->assertJsonCount(1, 'result.return')
        ->assertJsonCount(1, 'result.damage');

    // Customer return record belongs to Rahul
    expect(CustomerCatalogReturn::query()->where('customer_id', $customer->id)->where('salesman_id', $rahul->id)->value('quantity'))->toBe(2)
        ->and(CustomerCatalogDamage::query()->where('customer_id', $customer->id)->where('salesman_id', $rahul->id)->value('quantity'))->toBe(1);

    // Remaining customer balance is now 1 (4 dispatched - 2 returned - 1 damaged)
    $this->actingAs($rahulUser, 'api')
        ->getJson('/api/customer/'.$customer->id.'/catalogs')
        ->assertSuccessful()
        ->assertJsonPath('data.0.available_quantity', 1);
});

test('salesman catalog return is displayed in recent activities and notifications with correct activity type', function () {
    $context = catalogActivityContext(0);
    $admin = User::factory()->create(['is_active' => true, 'role' => 'Admin']);

    // Salesman has 10 units in allocation, returns 3 to godown
    $this->actingAs($context['user'], 'api')
        ->postJson('/api/return-damage-store', [
            'source' => 'my_stock',
            'return' => [[
                'catalog_id' => $context['catalog']->id,
                'quantity' => 3,
            ]],
            'damage' => [[
                'catalog_id' => $context['catalog']->id,
                'quantity' => 2,
            ]],
            'loss' => [[
                'catalog_id' => $context['catalog']->id,
                'quantity' => 1,
            ]],
        ])
        ->assertCreated();

    // 1. Check Recent Activities (dashboard and recent-activities API)
    $recentActivitiesResponse = $this->actingAs($context['user'], 'api')
        ->getJson('/api/salesman/recent-activities')
        ->assertSuccessful();

    $activities = $recentActivitiesResponse->json('result.data');
    $returnActivity = collect($activities)->firstWhere('title', 'Salesman Catalog Return');
    $damageActivity = collect($activities)->firstWhere('title', 'Salesman Catalog Damage');
    $lossActivity = collect($activities)->firstWhere('title', 'Salesman Catalog Loss');

    expect($returnActivity)->not->toBeNull()
        ->and($returnActivity['type'])->toBe('return')
        ->and($returnActivity['subtitle'])->toContain('3 ×')
        ->and($damageActivity)->not->toBeNull()
        ->and($damageActivity['type'])->toBe('damaged')
        ->and($lossActivity)->not->toBeNull()
        ->and($lossActivity['type'])->toBe('lost');

    $dashboardResponse = $this->actingAs($context['user'], 'api')
        ->getJson('/api/salesman/dashboard')
        ->assertSuccessful();

    $dashboardActivities = $dashboardResponse->json('result.recent_activities');
    expect(collect($dashboardActivities)->firstWhere('title', 'Salesman Catalog Return'))->not->toBeNull()
        ->and(collect($dashboardActivities)->firstWhere('title', 'Salesman Catalog Damage'))->not->toBeNull()
        ->and(collect($dashboardActivities)->firstWhere('title', 'Salesman Catalog Loss'))->not->toBeNull()
        ->and($dashboardResponse->json('result.notification_count'))->toBeGreaterThan(0);

    // 2. Check Notifications API
    $notificationsResponse = $this->actingAs($context['user'], 'api')
        ->getJson('/api/notifications')
        ->assertSuccessful();

    $notifications = $notificationsResponse->json('result.data');
    $returnNotification = collect($notifications)->firstWhere('type', 'salesman_catalog_return');
    $damageNotification = collect($notifications)->firstWhere('type', 'salesman_catalog_damage');
    $lossNotification = collect($notifications)->firstWhere('type', 'salesman_catalog_loss');

    expect($returnNotification)->not->toBeNull()
        ->and($returnNotification['activity_type'])->toBe('salesman_catalog_return')
        ->and($returnNotification['reference_type'])->toBe('salesman_catalog_return')
        ->and($damageNotification)->not->toBeNull()
        ->and($damageNotification['activity_type'])->toBe('salesman_catalog_damage')
        ->and($damageNotification['reference_type'])->toBe('salesman_catalog_damage')
        ->and($lossNotification)->not->toBeNull()
        ->and($lossNotification['activity_type'])->toBe('salesman_catalog_loss')
        ->and($lossNotification['reference_type'])->toBe('salesman_catalog_loss');

    // 3. Check Web Notifications for Admin
    $webNotificationsResponse = $this->actingAs($admin)
        ->getJson(route('web.notifications.index'))
        ->assertSuccessful();

    $webNotifications = $webNotificationsResponse->json('notifications');
    expect(collect($webNotifications)->firstWhere('type', 'salesman_catalog_return'))->not->toBeNull()
        ->and(collect($webNotifications)->firstWhere('type', 'salesman_catalog_damage'))->not->toBeNull()
        ->and(collect($webNotifications)->firstWhere('type', 'salesman_catalog_loss'))->not->toBeNull();
});

test('customer catalogs merges opening stock and dispatch so available quantity reflects combined balance', function () {
    $context = catalogActivityContext(0);

    // 1. Set opening stock of 5
    OpeningStock::query()->create([
        'code' => 'OS-MERGE-TEST-01',
        'catalog_id' => $context['catalog']->id,
        'customer_id' => $context['customer']->id,
        'quantity' => 5,
        'added_by' => $context['user']->id,
        'added_at' => now(),
    ]);

    // 2. Return 3 from customer
    $this->actingAs($context['user'], 'api')
        ->postJson('/api/return-damage-store', [
            'source' => 'customer',
            'customer_id' => $context['customer']->id,
            'return' => [[
                'catalog_id' => $context['catalog']->id,
                'quantity' => 3,
            ]],
        ])
        ->assertCreated();

    // 3. Salesman dispatches 1 to the customer
    CatalogDispatch::query()->create([
        'code' => 'DSP-MERGE-TEST-01',
        'catalog_id' => $context['catalog']->id,
        'catalog_batch_id' => $context['batch']->id,
        'customer_id' => $context['customer']->id,
        'salesman_id' => $context['salesman']->id,
        'catalog_allocation_id' => $context['allocation']->id,
        'quantity' => 1,
        'dispatched_at' => now(),
    ]);
    $context['allocation']->increment('consumed_quantity', 1);

    // 4. Call customer catalogs endpoint
    $response = $this->actingAs($context['user'], 'api')
        ->getJson('/api/customer/'.$context['customer']->id.'/catalogs')
        ->assertSuccessful();

    $data = $response->json('data');
    expect($data)->toHaveCount(1)
        ->and($data[0]['catalog_id'])->toBe($context['catalog']->id)
        ->and($data[0]['available_quantity'])->toBe(3)
        ->and($data[0]['dispatched_quantity'])->toBe(6)
        ->and($data[0]['returned_quantity'])->toBe(3)
        ->and($data[0]['opening_stock_quantity'])->toBe(5)
        ->and($data[0]['is_opening_stock'])->toBe(true)
        ->and($data[0]['allocations'])->toHaveCount(2);

    $dispatchAlloc = collect($data[0]['allocations'])->firstWhere('catalog_allocation_id', $context['allocation']->id);
    $openingAlloc = collect($data[0]['allocations'])->firstWhere('catalog_allocation_id', null);

    expect($dispatchAlloc['available_quantity'])->toBe(1)
        ->and($openingAlloc['available_quantity'])->toBe(2)
        ->and($openingAlloc['is_opening_stock'])->toBe(true);

    // 5. Submitting return of 3 items with catalog_allocation_id auto-allocates across dispatch and opening stock
    $this->actingAs($context['user'], 'api')
        ->postJson('/api/return-damage-store', [
            'source' => 'customer',
            'customer_id' => $context['customer']->id,
            'return' => [[
                'catalog_id' => $context['catalog']->id,
                'catalog_allocation_id' => $data[0]['catalog_allocation_id'],
                'quantity' => 3,
            ]],
        ])
        ->assertCreated();

    $afterResponse = $this->actingAs($context['user'], 'api')
        ->getJson('/api/customer/'.$context['customer']->id.'/catalogs')
        ->assertSuccessful();

    expect($afterResponse->json('data'))->toBeEmpty();
});

test('customer catalogs correctly calculates balance when dispatch comes from opening return allocation', function () {
    $context = catalogActivityContext(0);

    // 1. Set opening stock of 5
    OpeningStock::query()->create([
        'code' => 'OS-MERGE-OPRET-01',
        'catalog_id' => $context['catalog']->id,
        'customer_id' => $context['customer']->id,
        'quantity' => 5,
        'added_by' => $context['user']->id,
        'added_at' => now(),
    ]);

    // 2. Return 3 from customer (creates an opening_return allocation for the salesman)
    $returnRes = $this->actingAs($context['user'], 'api')
        ->postJson('/api/return-damage-store', [
            'source' => 'customer',
            'customer_id' => $context['customer']->id,
            'return' => [[
                'catalog_id' => $context['catalog']->id,
                'quantity' => 3,
            ]],
        ])
        ->assertCreated();

    $openingReturnAllocation = CatalogAllocation::query()
        ->where('salesman_id', $context['salesman']->id)
        ->where('source_type', 'opening_return')
        ->latest('id')
        ->first();

    expect($openingReturnAllocation)->not->toBeNull();

    // 3. Salesman dispatches 1 to the customer from this opening_return allocation
    CatalogDispatch::query()->create([
        'code' => 'DSP-FROM-OPRET-01',
        'catalog_id' => $context['catalog']->id,
        'catalog_batch_id' => $openingReturnAllocation->catalog_batch_id,
        'customer_id' => $context['customer']->id,
        'salesman_id' => $context['salesman']->id,
        'catalog_allocation_id' => $openingReturnAllocation->id,
        'quantity' => 1,
        'dispatched_at' => now(),
    ]);
    $openingReturnAllocation->increment('consumed_quantity', 1);

    // 4. Call customer catalogs endpoint: must have 3 available (2 opening stock + 1 dispatch)
    $response = $this->actingAs($context['user'], 'api')
        ->getJson('/api/customer/'.$context['customer']->id.'/catalogs')
        ->assertSuccessful();

    $data = $response->json('data');
    expect($data)->toHaveCount(1)
        ->and($data[0]['available_quantity'])->toBe(3)
        ->and($data[0]['dispatched_quantity'])->toBe(6)
        ->and($data[0]['returned_quantity'])->toBe(3);

    // 5. Submit return of 3 items
    $this->actingAs($context['user'], 'api')
        ->postJson('/api/return-damage-store', [
            'source' => 'customer',
            'customer_id' => $context['customer']->id,
            'return' => [[
                'catalog_id' => $context['catalog']->id,
                'catalog_allocation_id' => $data[0]['catalog_allocation_id'],
                'quantity' => 3,
            ]],
        ])
        ->assertCreated();

    // 6. After returning all 3, available quantity should be 0
    $afterResponse = $this->actingAs($context['user'], 'api')
        ->getJson('/api/customer/'.$context['customer']->id.'/catalogs')
        ->assertSuccessful();

    expect($afterResponse->json('data'))->toBeEmpty();
});

test('director can view customer catalogs within their branch access', function () {
    $context = catalogActivityContext(5);
    $directorRole = Role::query()->firstOrCreate(
        ['name' => 'Director'],
        ['slug' => 'director', 'description' => 'Director', 'is_active' => true]
    );

    $director = User::factory()->create([
        'role' => 'Director',
        'role_id' => $directorRole->id,
        'branch_id' => $context['customer']->branch_id,
        'country_id' => $context['customer']->country_id,
    ]);

    $this->actingAs($director, 'api')
        ->getJson('/api/customer/'.$context['customer']->id.'/catalogs')
        ->assertSuccessful()
        ->assertJsonPath('customer_id', $context['customer']->id);
});
