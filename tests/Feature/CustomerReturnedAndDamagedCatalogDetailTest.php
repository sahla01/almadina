<?php

use App\Models\Branch;
use App\Models\Catalog;
use App\Models\CatalogAllocation;
use App\Models\CatalogBatch;
use App\Models\Customer;
use App\Models\CustomerCatalogDamage;
use App\Models\CustomerCatalogReturn;
use App\Models\CustomerGroup;
use App\Models\Salesman;
use App\Models\SalesmanCatalogReturn;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('customer history details endpoint returns return and damage details with respective quantities and types', function () {
    $branch = Branch::factory()->create();
    $user = User::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);
    $salesman = Salesman::factory()->create(['user_id' => $user->id, 'branch_id' => $branch->id]);
    $customerGroup = CustomerGroup::factory()->create();
    $customer = Customer::factory()->create([
        'salesman_id' => $salesman->id,
        'branch_id' => $branch->id,
        'customer_group_id' => $customerGroup->id,
    ]);
    $catalog = Catalog::factory()->create(['code' => 'CAT-HIST-01', 'name' => 'Catalog History Test']);
    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'batch_number' => 'BATCH-HIST-01',
    ]);
    $allocation = CatalogAllocation::factory()->create([
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'salesman_id' => $salesman->id,
    ]);

    $return = CustomerCatalogReturn::query()->create([
        'code' => 'CRET-HIST-001',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'catalog_allocation_id' => $allocation->id,
        'quantity' => 3,
        'returned_at' => now(),
        'notes' => 'Customer return note',
        'created_by' => $user->id,
    ]);

    $damage = CustomerCatalogDamage::query()->create([
        'code' => 'CDMG-HIST-001',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'catalog_allocation_id' => $allocation->id,
        'type' => 'damaged',
        'quantity' => 2,
        'status' => 'reported',
        'reported_at' => now(),
        'notes' => 'Damaged catalog note',
        'created_by' => $user->id,
    ]);

    $loss = CustomerCatalogDamage::query()->create([
        'code' => 'CDMG-HIST-002',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'catalog_allocation_id' => $allocation->id,
        'type' => 'lost',
        'quantity' => 1,
        'status' => 'reported',
        'reported_at' => now(),
        'notes' => 'Lost catalog note',
        'created_by' => $user->id,
    ]);

    // Check return details
    $this->actingAs($user, 'api')
        ->getJson("/api/customer/history-details/return/{$return->id}")
        ->assertSuccessful()
        ->assertJsonPath('result.return_id', $return->id)
        ->assertJsonPath('result.return_code', 'CRET-HIST-001')
        ->assertJsonPath('result.type', 'return')
        ->assertJsonPath('result.quantity', 3)
        ->assertJsonPath('result.customer.id', $customer->id)
        ->assertJsonPath('result.catalog.id', $catalog->id);

    // Check damaged details
    $this->actingAs($user, 'api')
        ->getJson("/api/customer/history-details/damaged/{$damage->id}")
        ->assertSuccessful()
        ->assertJsonPath('result.damage_id', $damage->id)
        ->assertJsonPath('result.damage_code', 'CDMG-HIST-001')
        ->assertJsonPath('result.type', 'damaged')
        ->assertJsonPath('result.quantity', 2)
        ->assertJsonPath('result.customer.id', $customer->id)
        ->assertJsonPath('result.catalog.id', $catalog->id);

    // Check lost details
    $this->actingAs($user, 'api')
        ->getJson("/api/customer/history-details/lost/{$loss->id}")
        ->assertSuccessful()
        ->assertJsonPath('result.damage_id', $loss->id)
        ->assertJsonPath('result.damage_code', 'CDMG-HIST-002')
        ->assertJsonPath('result.type', 'lost')
        ->assertJsonPath('result.quantity', 1)
        ->assertJsonPath('result.customer.id', $customer->id);
});

test('damage and loss of catalog detail page displays returned and damaged entries with respective return types and quantities', function () {
    $admin = User::factory()->superAdmin()->create(['is_active' => true]);
    $branch = Branch::factory()->create();
    $salesmanUser = User::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);
    $salesman = Salesman::factory()->create(['user_id' => $salesmanUser->id, 'branch_id' => $branch->id]);
    $customerGroup = CustomerGroup::factory()->create();
    $customer = Customer::factory()->create([
        'salesman_id' => $salesman->id,
        'branch_id' => $branch->id,
        'customer_group_id' => $customerGroup->id,
        'shop_name' => 'Al Madina Supermarket',
    ]);
    $catalog = Catalog::factory()->create(['code' => 'CAT-DMG-PAGE', 'name' => 'Catalog Damage Detail Test']);
    $batch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'batch_number' => 'BATCH-DMG-01',
    ]);

    CustomerCatalogReturn::query()->create([
        'code' => 'CRET-DET-001',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'quantity' => 5,
        'returned_at' => now(),
        'notes' => 'Excess stock returned by customer',
    ]);

    SalesmanCatalogReturn::query()->create([
        'code' => 'SRET-DET-001',
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'quantity' => 2,
        'returned_at' => now(),
        'notes' => 'Returned to godown',
    ]);

    CustomerCatalogDamage::query()->create([
        'code' => 'CDAM-DET-001',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'type' => 'damaged',
        'quantity' => 3,
        'status' => 'reported',
        'reported_at' => now(),
        'notes' => 'Water damaged in store',
    ]);

    CustomerCatalogDamage::query()->create([
        'code' => 'CDAM-DET-002',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'type' => 'lost',
        'quantity' => 1,
        'status' => 'reported',
        'reported_at' => now(),
        'notes' => 'Lost during store renovation',
    ]);

    // 1. Web Detail page for this Catalog
    $this->actingAs($admin)
        ->get(route('catalogs.show', $catalog))
        ->assertSuccessful()
        ->assertSee('Damage, Loss & Return History', false)
        ->assertSee('CRET-DET-001', false)
        ->assertSee('SRET-DET-001', false)
        ->assertSee('CDAM-DET-001', false)
        ->assertSee('CDAM-DET-002', false)
        ->assertSee('Customer Return', false)
        ->assertSee('Godown Return', false)
        ->assertSee('Damaged', false)
        ->assertSee('Lost', false)
        ->assertSee('Al Madina Supermarket', false)
        ->assertSee('Excess stock returned by customer', false)
        ->assertSee('Water damaged in store', false)
        ->assertSee('Lost during store renovation', false);

    // 2. Report data endpoint returns both damage and customer return records
    $this->actingAs($admin)
        ->getJson(route('report-customer-catalog-activity-data', [
            'kind' => 'damage',
            'search' => 'CAT-DMG-PAGE',
        ]))
        ->assertSuccessful()
        ->assertJsonPath('totals.damaged_quantity', 3)
        ->assertJsonPath('totals.lost_quantity', 1)
        ->assertJsonPath('totals.total_quantity', 4);

    $this->actingAs($admin)
        ->getJson(route('report-customer-catalog-activity-data', [
            'kind' => 'return',
            'search' => 'CAT-DMG-PAGE',
        ]))
        ->assertSuccessful()
        ->assertJsonPath('totals.total_quantity', 5)
        ->assertJsonPath('data.data.0.code', 'CRET-DET-001');
});
