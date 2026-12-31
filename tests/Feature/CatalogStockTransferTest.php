<?php

use App\Models\Branch;
use App\Models\Catalog;
use App\Models\CatalogBatch;
use App\Models\CatalogStockTransfer;
use App\Models\Country;
use App\Models\Permission;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected from stock transfers page', function () {
    $this->get(route('catalog-stock-transfers.index'))
        ->assertRedirect(route('login'));
});

test('authenticated users can view the stock transfers index page', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get(route('catalog-stock-transfers.index'))
        ->assertSuccessful()
        ->assertSee('catalog-stock-transfers-app', false)
        ->assertSee('Branch Transfers', false)
        ->assertSee('stats.total_transfers', false)
        ->assertSee('stats.total_quantity', false)
        ->assertSee('openCreateModal', false)
        ->assertSee('item.catalog', false)
        ->assertSee('item.quantity', false)
        ->assertSee('Confirm received', false)
        ->assertDontSee('Confirm Receipt', false)
        ->assertSee('from-brand-dark to-brand-maroon', false)
        ->assertSee(route('catalog-stock-transfers.data'), false)
        ->assertSee(route('catalog-stock-transfers.available'), false)
        ->assertDontSee('<?php', false);
});

test('available stock endpoint returns remaining unallocated quantity by catalog', function () {
    $country = Country::factory()->create();
    $from = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true]);
    $user = User::factory()->create([
        'is_active' => true,
        'country_id' => $country->id,
        'branch_id' => $from->id,
    ]);
    $catalog = Catalog::factory()->create();

    CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $from->id,
        'available_stock' => 100,
        'allocated_stock' => 30,
    ]);
    CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $from->id,
        'available_stock' => 20,
        'allocated_stock' => 0,
    ]);

    $this->actingAs($user)
        ->getJson(route('catalog-stock-transfers.available', ['from_branch_id' => $from->id]))
        ->assertSuccessful()
        ->assertJsonPath('data.0.catalog_id', $catalog->id)
        ->assertJsonPath('data.0.remaining', 90);
});

test('authenticated users can transfer multiple catalogs between branches', function () {
    $country = Country::factory()->create();
    $from = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true, 'name' => 'Sharjah']);
    $to = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true, 'name' => 'Dubai HQ']);
    $user = User::factory()->create([
        'is_active' => true,
        'country_id' => $country->id,
        'branch_id' => $from->id,
    ]);
    $user->branches()->sync([$from->id, $to->id]);

    $catalogOne = Catalog::factory()->create();
    $catalogTwo = Catalog::factory()->create();

    $sourceOne = CatalogBatch::factory()->create([
        'catalog_id' => $catalogOne->id,
        'branch_id' => $from->id,
        'available_stock' => 50,
        'allocated_stock' => 10,
        'distribution_date' => '2026-06-01',
    ]);
    $sourceTwo = CatalogBatch::factory()->create([
        'catalog_id' => $catalogTwo->id,
        'branch_id' => $from->id,
        'available_stock' => 25,
        'allocated_stock' => 0,
        'distribution_date' => '2026-06-02',
    ]);

    $response = $this->actingAs($user)
        ->postJson(route('catalog-stock-transfers.store'), [
            'from_branch_id' => $from->id,
            'to_branch_id' => $to->id,
            'transfer_date' => '2026-08-18',
            'notes' => 'Rebalance Sharjah stock',
            'items' => [
                ['catalog_id' => $catalogOne->id, 'quantity' => 20],
                ['catalog_id' => $catalogTwo->id, 'quantity' => 15],
            ],
        ]);

    $response->assertCreated()
        ->assertJsonPath('data.from_branch_id', $from->id)
        ->assertJsonPath('data.to_branch_id', $to->id)
        ->assertJsonPath('data.status', 'in_transit')
        ->assertJsonPath('data.catalogs_count', 2)
        ->assertJsonPath('data.total_quantity', 35)
        ->assertJsonPath('data.items.0.catalog', $catalogOne->name)
        ->assertJsonPath('data.items.1.catalog', $catalogTwo->name);

    expect($sourceOne->fresh()->available_stock)->toBe(30)
        ->and($sourceTwo->fresh()->available_stock)->toBe(10);

    // Destination batches should NOT exist while in transit (so they do not appear in destination Catalog Allocations)
    expect(CatalogBatch::query()->where('branch_id', $to->id)->count())->toBe(0);

    expect(CatalogStockTransfer::query()->count())->toBe(1)
        ->and(StockMovement::query()->where('movement_type', 'transfer')->count())->toBe(2)
        ->and(StockMovement::query()->where('movement_type', 'incoming')->count())->toBe(0);

    $this->actingAs($user)
        ->getJson(route('catalog-stock-transfers.data'))
        ->assertSuccessful()
        ->assertJsonPath('data.0.can_receive', true);

    $transferId = $response->json('data.id');
    $this->actingAs($user)
        ->postJson(route('catalog-stock-transfers.receive', $transferId))
        ->assertSuccessful()
        ->assertJsonPath('data.status', 'received')
        ->assertJsonPath('data.received_by', $user->name);

    $destBatches = CatalogBatch::query()
        ->where('branch_id', $to->id)
        ->orderBy('catalog_id')
        ->get();

    expect($destBatches)->toHaveCount(2)
        ->and($destBatches->firstWhere('catalog_id', $catalogOne->id)->available_stock)->toBe(20)
        ->and($destBatches->firstWhere('catalog_id', $catalogTwo->id)->available_stock)->toBe(15)
        ->and(StockMovement::query()->where('movement_type', 'incoming')->count())->toBe(2);

    $this->actingAs($user)
        ->postJson(route('catalog-stock-transfers.receive', $transferId))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['status']);

    $this->actingAs($user)
        ->getJson(route('catalog-stock-transfers.data'))
        ->assertSuccessful()
        ->assertJsonPath('data.0.items.0.catalog', $catalogOne->name)
        ->assertJsonPath('data.0.items.1.catalog', $catalogTwo->name);
});

test('transfer deducts remaining stock from oldest source batches first', function () {
    $country = Country::factory()->create();
    $from = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true]);
    $to = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true]);
    $user = User::factory()->superAdmin()->create(['is_active' => true]);
    $catalog = Catalog::factory()->create();

    $older = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $from->id,
        'available_stock' => 12,
        'allocated_stock' => 2,
        'distribution_date' => '2026-05-01',
    ]);
    $newer = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $from->id,
        'available_stock' => 30,
        'allocated_stock' => 0,
        'distribution_date' => '2026-07-01',
    ]);

    $this->actingAs($user)
        ->postJson(route('catalog-stock-transfers.store'), [
            'from_branch_id' => $from->id,
            'to_branch_id' => $to->id,
            'transfer_date' => '2026-08-18',
            'items' => [
                ['catalog_id' => $catalog->id, 'quantity' => 18],
            ],
        ])
        ->assertCreated();

    expect($older->fresh()->available_stock)->toBe(2)
        ->and($newer->fresh()->available_stock)->toBe(22);
});

test('transfer is rejected when requested quantity exceeds remaining stock', function () {
    $from = Branch::factory()->create(['is_active' => true]);
    $to = Branch::factory()->create(['is_active' => true]);
    $user = User::factory()->superAdmin()->create(['is_active' => true]);
    $catalog = Catalog::factory()->create();

    CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $from->id,
        'available_stock' => 20,
        'allocated_stock' => 15,
    ]);

    $this->actingAs($user)
        ->postJson(route('catalog-stock-transfers.store'), [
            'from_branch_id' => $from->id,
            'to_branch_id' => $to->id,
            'transfer_date' => '2026-08-18',
            'items' => [
                ['catalog_id' => $catalog->id, 'quantity' => 10],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['items.0.quantity']);
});

test('transfer cannot use the same source and destination branch', function () {
    $branch = Branch::factory()->create(['is_active' => true]);
    $user = User::factory()->superAdmin()->create(['is_active' => true]);
    $catalog = Catalog::factory()->create();

    CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $branch->id,
        'available_stock' => 10,
        'allocated_stock' => 0,
    ]);

    $this->actingAs($user)
        ->postJson(route('catalog-stock-transfers.store'), [
            'from_branch_id' => $branch->id,
            'to_branch_id' => $branch->id,
            'transfer_date' => '2026-08-18',
            'items' => [
                ['catalog_id' => $catalog->id, 'quantity' => 5],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['to_branch_id']);
});

test('authenticated user can reject an in-transit stock transfer and restore source stock', function () {
    $country = Country::factory()->create();
    $from = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true, 'name' => 'Branch A']);
    $to = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true, 'name' => 'Branch B']);
    $user = User::factory()->superAdmin()->create(['is_active' => true, 'country_id' => $country->id, 'branch_id' => $to->id]);
    $user->branches()->sync([$from->id, $to->id]);

    $catalog = Catalog::factory()->create();

    $sourceBatch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $from->id,
        'available_stock' => 50,
        'allocated_stock' => 0,
    ]);

    // Create transfer of 20 units
    $response = $this->actingAs($user)
        ->postJson(route('catalog-stock-transfers.store'), [
            'from_branch_id' => $from->id,
            'to_branch_id' => $to->id,
            'transfer_date' => '2026-08-18',
            'notes' => 'Test reject',
            'items' => [
                ['catalog_id' => $catalog->id, 'quantity' => 20],
            ],
        ]);

    $response->assertCreated();
    $transferId = $response->json('data.id');

    // Verify source stock decreased
    expect($sourceBatch->fresh()->available_stock)->toBe(30);

    // Verify destination batch does NOT exist while in transit
    expect(CatalogBatch::query()
        ->where('branch_id', $to->id)
        ->where('catalog_id', $catalog->id)
        ->exists())->toBeFalse();

    // Verify can_reject is present
    $this->actingAs($user)
        ->getJson(route('catalog-stock-transfers.show', $transferId))
        ->assertJsonPath('data.can_reject', true);

    // Reject the transfer
    $rejectResponse = $this->actingAs($user)
        ->postJson(route('catalog-stock-transfers.reject', $transferId));

    $rejectResponse->assertSuccessful()
        ->assertJsonPath('data.status', 'rejected');

    // Source stock should be restored
    expect($sourceBatch->fresh()->available_stock)->toBe(50);

    // Destination batch still does not exist
    expect(CatalogBatch::query()
        ->where('branch_id', $to->id)
        ->where('catalog_id', $catalog->id)
        ->exists())->toBeFalse();
});

test('receiver branch user can reject in-transit stock transfer while unauthorized user cannot', function () {
    $country = Country::factory()->create();
    $from = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true, 'name' => 'Source Branch']);
    $to = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true, 'name' => 'Receiver Branch']);
    $other = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true, 'name' => 'Other Branch']);

    $role = Role::factory()->create(['is_active' => true]);
    $updatePerm = Permission::query()->firstOrCreate(['slug' => 'catalog_stock_transfers.update'], ['name' => 'Update Transfer', 'module' => 'catalog_stock_transfers']);
    $viewPerm = Permission::query()->firstOrCreate(['slug' => 'catalog_stock_transfers.view'], ['name' => 'View Transfer', 'module' => 'catalog_stock_transfers']);
    $role->permissions()->sync([$updatePerm->id, $viewPerm->id]);

    $admin = User::factory()->superAdmin()->create(['is_active' => true, 'country_id' => $country->id]);
    $receiverUser = User::factory()->create(['is_active' => true, 'role_id' => $role->id, 'country_id' => $country->id, 'branch_id' => $to->id]);
    $receiverUser->branches()->sync([$to->id]);

    $unauthorizedUser = User::factory()->create(['is_active' => true, 'role_id' => $role->id, 'country_id' => $country->id, 'branch_id' => $other->id]);
    $unauthorizedUser->branches()->sync([$other->id]);

    $catalog = Catalog::factory()->create();

    $sourceBatch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $from->id,
        'available_stock' => 50,
        'allocated_stock' => 0,
    ]);

    $response = $this->actingAs($admin)
        ->postJson(route('catalog-stock-transfers.store'), [
            'from_branch_id' => $from->id,
            'to_branch_id' => $to->id,
            'transfer_date' => '2026-08-18',
            'items' => [
                ['catalog_id' => $catalog->id, 'quantity' => 15],
            ],
        ]);

    $transferId = $response->json('data.id');

    // Receiver user sees can_reject = true
    $this->actingAs($receiverUser)
        ->getJson(route('catalog-stock-transfers.show', $transferId))
        ->assertJsonPath('data.can_reject', true);

    // Unauthorized user cannot reject (forbidden)
    $this->actingAs($unauthorizedUser)
        ->postJson(route('catalog-stock-transfers.reject', $transferId))
        ->assertForbidden();

    // Receiver user can reject
    $this->actingAs($receiverUser)
        ->postJson(route('catalog-stock-transfers.reject', $transferId))
        ->assertSuccessful()
        ->assertJsonPath('data.status', 'rejected');

    // Stock restored to source branch
    expect($sourceBatch->fresh()->available_stock)->toBe(50);
});

test('transfer in transit does not create destination batch until confirmed received', function () {
    $country = Country::factory()->create();
    $from = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true]);
    $to = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true]);
    $admin = User::factory()->superAdmin()->create(['is_active' => true, 'country_id' => $country->id]);

    $catalog = Catalog::factory()->create();
    CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $from->id,
        'available_stock' => 50,
        'allocated_stock' => 0,
    ]);

    $response = $this->actingAs($admin)
        ->postJson(route('catalog-stock-transfers.store'), [
            'from_branch_id' => $from->id,
            'to_branch_id' => $to->id,
            'transfer_date' => '2026-08-18',
            'items' => [
                ['catalog_id' => $catalog->id, 'quantity' => 20],
            ],
        ]);

    $response->assertSuccessful();
    $transferId = $response->json('data.id');

    // Destination branch should NOT have a CatalogBatch record while in-transit
    expect(CatalogBatch::query()->where('branch_id', $to->id)->where('catalog_id', $catalog->id)->exists())->toBeFalse();

    // Confirm received
    $this->actingAs($admin)
        ->postJson(route('catalog-stock-transfers.receive', $transferId))
        ->assertSuccessful();

    // Destination branch should now have the CatalogBatch record with available_stock = 20
    $destBatch = CatalogBatch::query()->where('branch_id', $to->id)->where('catalog_id', $catalog->id)->first();
    expect($destBatch)->not->toBeNull();
    expect($destBatch->available_stock)->toBe(20);
});

test('authorized source branch user can edit in-transit stock transfer', function () {
    $country = Country::factory()->create();
    $from = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true]);
    $to = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true]);
    $admin = User::factory()->superAdmin()->create(['is_active' => true, 'country_id' => $country->id]);

    $catalogOne = Catalog::factory()->create();
    $catalogTwo = Catalog::factory()->create();

    $batchOne = CatalogBatch::factory()->create([
        'catalog_id' => $catalogOne->id,
        'branch_id' => $from->id,
        'available_stock' => 50,
        'allocated_stock' => 0,
    ]);
    $batchTwo = CatalogBatch::factory()->create([
        'catalog_id' => $catalogTwo->id,
        'branch_id' => $from->id,
        'available_stock' => 30,
        'allocated_stock' => 0,
    ]);

    // Create transfer of 10 of catalogOne
    $response = $this->actingAs($admin)
        ->postJson(route('catalog-stock-transfers.store'), [
            'from_branch_id' => $from->id,
            'to_branch_id' => $to->id,
            'transfer_date' => '2026-08-18',
            'items' => [
                ['catalog_id' => $catalogOne->id, 'quantity' => 10],
            ],
        ]);
    $transferId = $response->json('data.id');
    expect($batchOne->fresh()->available_stock)->toBe(40);

    // Edit transfer: change quantity of catalogOne to 15, and add catalogTwo with 5
    $updateResponse = $this->actingAs($admin)
        ->putJson(route('catalog-stock-transfers.update', $transferId), [
            'to_branch_id' => $to->id,
            'transfer_date' => '2026-08-19',
            'notes' => 'Updated transfer',
            'items' => [
                ['catalog_id' => $catalogOne->id, 'quantity' => 15],
                ['catalog_id' => $catalogTwo->id, 'quantity' => 5],
            ],
        ]);

    $updateResponse->assertSuccessful()
        ->assertJsonPath('data.total_quantity', 20)
        ->assertJsonPath('data.notes', 'Updated transfer');

    expect($batchOne->fresh()->available_stock)->toBe(35);
    expect($batchTwo->fresh()->available_stock)->toBe(25);
});

test('received or rejected transfer cannot be edited or deleted', function () {
    $country = Country::factory()->create();
    $from = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true]);
    $to = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true]);
    $admin = User::factory()->superAdmin()->create(['is_active' => true, 'country_id' => $country->id]);

    $catalog = Catalog::factory()->create();
    CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $from->id,
        'available_stock' => 50,
        'allocated_stock' => 0,
    ]);

    // 1. Received transfer
    $resp = $this->actingAs($admin)
        ->postJson(route('catalog-stock-transfers.store'), [
            'from_branch_id' => $from->id,
            'to_branch_id' => $to->id,
            'transfer_date' => '2026-08-18',
            'items' => [
                ['catalog_id' => $catalog->id, 'quantity' => 10],
            ],
        ]);
    $transferId = $resp->json('data.id');
    $this->actingAs($admin)->postJson(route('catalog-stock-transfers.receive', $transferId))->assertSuccessful();

    // Verify can_edit and can_delete are false
    $this->actingAs($admin)
        ->getJson(route('catalog-stock-transfers.show', $transferId))
        ->assertJsonPath('data.can_edit', false)
        ->assertJsonPath('data.can_delete', false);

    // Attempt edit => validation error 422
    $this->actingAs($admin)
        ->putJson(route('catalog-stock-transfers.update', $transferId), [
            'to_branch_id' => $to->id,
            'transfer_date' => '2026-08-19',
            'items' => [
                ['catalog_id' => $catalog->id, 'quantity' => 15],
            ],
        ])
        ->assertStatus(422);

    // Attempt delete => validation error 422
    $this->actingAs($admin)
        ->deleteJson(route('catalog-stock-transfers.destroy', $transferId))
        ->assertStatus(422);
});

test('deleting an in-transit transfer restores stock to source branch batches', function () {
    $country = Country::factory()->create();
    $from = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true]);
    $to = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true]);
    $admin = User::factory()->superAdmin()->create(['is_active' => true, 'country_id' => $country->id]);

    $catalog = Catalog::factory()->create();
    $sourceBatch = CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $from->id,
        'available_stock' => 50,
        'allocated_stock' => 0,
    ]);

    $resp = $this->actingAs($admin)
        ->postJson(route('catalog-stock-transfers.store'), [
            'from_branch_id' => $from->id,
            'to_branch_id' => $to->id,
            'transfer_date' => '2026-08-18',
            'items' => [
                ['catalog_id' => $catalog->id, 'quantity' => 15],
            ],
        ]);
    $transferId = $resp->json('data.id');

    expect($sourceBatch->fresh()->available_stock)->toBe(35);

    // Show endpoint returns can_edit and can_delete as true
    $this->actingAs($admin)
        ->getJson(route('catalog-stock-transfers.show', $transferId))
        ->assertJsonPath('data.can_edit', true)
        ->assertJsonPath('data.can_delete', true);

    // Delete the transfer
    $this->actingAs($admin)
        ->deleteJson(route('catalog-stock-transfers.destroy', $transferId))
        ->assertSuccessful();

    // Source batch stock restored
    expect($sourceBatch->fresh()->available_stock)->toBe(50);

    // Transfer record deleted
    expect(CatalogStockTransfer::query()->where('id', $transferId)->exists())->toBeFalse();
});

test('user restricted to one branch can transfer stock to an unassigned destination branch', function () {
    $country = Country::factory()->create();
    $from = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true, 'name' => 'Branch A']);
    $to = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true, 'name' => 'Branch B']);

    $user = User::factory()->create([
        'is_active' => true,
        'country_id' => $country->id,
        'branch_id' => $from->id,
    ]);
    $user->branches()->sync([$from->id]);

    $catalog = Catalog::factory()->create();
    CatalogBatch::factory()->create([
        'catalog_id' => $catalog->id,
        'branch_id' => $from->id,
        'available_stock' => 50,
        'allocated_stock' => 0,
    ]);

    // Index page should expose all active branches
    $this->actingAs($user)
        ->get(route('catalog-stock-transfers.index'))
        ->assertSuccessful()
        ->assertViewHas('allBranches', fn ($branches) => $branches->contains('id', $to->id));

    // User can transfer to Branch B even though it is not assigned to them
    $response = $this->actingAs($user)
        ->postJson(route('catalog-stock-transfers.store'), [
            'from_branch_id' => $from->id,
            'to_branch_id' => $to->id,
            'transfer_date' => '2026-08-18',
            'items' => [
                ['catalog_id' => $catalog->id, 'quantity' => 10],
            ],
        ]);

    $response->assertCreated()
        ->assertJsonPath('data.from_branch_id', $from->id)
        ->assertJsonPath('data.to_branch_id', $to->id);

    // User cannot transfer FROM Branch B (since Branch B is not assigned to them)
    $this->actingAs($user)
        ->postJson(route('catalog-stock-transfers.store'), [
            'from_branch_id' => $to->id,
            'to_branch_id' => $from->id,
            'transfer_date' => '2026-08-18',
            'items' => [
                ['catalog_id' => $catalog->id, 'quantity' => 5],
            ],
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['from_branch_id']);
});

test('catalog stock transfers data endpoint can be filtered by status', function () {
    $country = Country::factory()->create();
    $from = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true]);
    $to = Branch::factory()->create(['country_id' => $country->id, 'is_active' => true]);
    $admin = User::factory()->superAdmin()->create(['is_active' => true, 'country_id' => $country->id]);

    $inTransit = CatalogStockTransfer::factory()->create([
        'from_branch_id' => $from->id,
        'to_branch_id' => $to->id,
        'status' => 'in_transit',
        'created_by' => $admin->id,
    ]);

    $received = CatalogStockTransfer::factory()->create([
        'from_branch_id' => $from->id,
        'to_branch_id' => $to->id,
        'status' => 'received',
        'created_by' => $admin->id,
    ]);

    $rejected = CatalogStockTransfer::factory()->create([
        'from_branch_id' => $from->id,
        'to_branch_id' => $to->id,
        'status' => 'rejected',
        'created_by' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->getJson(route('catalog-stock-transfers.data', ['status' => 'in_transit']))
        ->assertSuccessful()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $inTransit->id);

    $this->actingAs($admin)
        ->getJson(route('catalog-stock-transfers.data', ['status' => 'received']))
        ->assertSuccessful()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $received->id);

    $this->actingAs($admin)
        ->getJson(route('catalog-stock-transfers.data', ['status' => 'rejected']))
        ->assertSuccessful()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $rejected->id);
});
