<?php

use App\Models\Branch;
use App\Models\Catalog;
use App\Models\CatalogBatch;
use App\Models\Customer;
use App\Models\CustomerCatalogDamage;
use App\Models\CustomerCatalogReturn;
use App\Models\CustomerGroup;
use App\Models\Salesman;
use App\Models\SalesmanCatalogReturn;
use App\Models\User;
use App\Support\RolesBootstrap;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    RolesBootstrap::ensureSeeded();
});

test('guests are redirected from catalog damage and returns export', function () {
    $this->get(route('report-customer-catalog-damage', ['export' => 'excel']))
        ->assertRedirect(route('login'));

    $this->get(route('report-customer-catalog-returns', ['export' => 'excel']))
        ->assertRedirect(route('login'));
});

test('catalog damage report renders excel and pdf buttons on page', function () {
    $branch = Branch::factory()->create(['is_active' => true]);
    $user = User::factory()->superAdmin()->create(['is_active' => true, 'branch_id' => $branch->id]);

    $this->actingAs($user)
        ->get(route('report-customer-catalog-damage'))
        ->assertSuccessful()
        ->assertSee('Catalog Damage / Loss')
        ->assertSee("exportReport('excel')", false)
        ->assertSee("exportReport('pdf')", false);

    $this->actingAs($user)
        ->get(route('report-customer-catalog-returns'))
        ->assertSuccessful()
        ->assertSee('Catalog Returns')
        ->assertSee("exportReport('excel')", false)
        ->assertSee("exportReport('pdf')", false);
});

test('catalog damage and loss report can be exported as excel with filters applied', function () {
    $branch = Branch::factory()->create(['is_active' => true]);
    $user = User::factory()->superAdmin()->create(['is_active' => true, 'branch_id' => $branch->id]);
    $user->branches()->sync([$branch->id]);

    $salesmanUser = User::factory()->create(['name' => 'John Doe', 'branch_id' => $branch->id]);
    $salesman = Salesman::factory()->create([
        'user_id' => $salesmanUser->id,
        'branch_id' => $branch->id,
        'is_active' => true,
    ]);

    $customerGroup = CustomerGroup::factory()->create();
    $customerA = Customer::factory()->create([
        'name' => 'Personal A',
        'shop_name' => 'Supermarket Alpha',
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'customer_group_id' => $customerGroup->id,
    ]);
    $customerB = Customer::factory()->create([
        'name' => 'Personal B',
        'shop_name' => 'Supermarket Beta',
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'customer_group_id' => $customerGroup->id,
    ]);

    $catalog1 = Catalog::factory()->create(['name' => 'Autumn Catalog 2026', 'code' => 'CAT-AUT-01']);
    $catalog2 = Catalog::factory()->create(['name' => 'Winter Catalog 2026', 'code' => 'CAT-WIN-02']);

    $batch1 = CatalogBatch::factory()->create(['catalog_id' => $catalog1->id, 'branch_id' => $branch->id]);
    $batch2 = CatalogBatch::factory()->create(['catalog_id' => $catalog2->id, 'branch_id' => $branch->id]);

    // Damage 1: Damaged, Alpha, Autumn, 5 days ago
    CustomerCatalogDamage::query()->create([
        'code' => 'CDMG-00010',
        'customer_id' => $customerA->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog1->id,
        'catalog_batch_id' => $batch1->id,
        'type' => 'damaged',
        'quantity' => 7,
        'status' => 'reported',
        'reported_at' => now()->subDays(5),
        'notes' => 'Torn cover on arrival',
        'created_by' => $user->id,
    ]);

    // Damage 2: Lost, Beta, Winter, 2 days ago
    CustomerCatalogDamage::query()->create([
        'code' => 'CDMG-00020',
        'customer_id' => $customerB->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog2->id,
        'catalog_batch_id' => $batch2->id,
        'type' => 'lost',
        'quantity' => 3,
        'status' => 'reported',
        'reported_at' => now()->subDays(2),
        'notes' => 'Misplaced during transit',
        'created_by' => $user->id,
    ]);

    // 1. Export all damages without filters
    $responseAll = $this->actingAs($user)
        ->get(route('report-customer-catalog-damage', ['export' => 'excel']));

    $responseAll->assertSuccessful()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
        ->assertStreamed();

    ob_start();
    $responseAll->sendContent();
    $csvAll = ob_get_clean();

    expect($csvAll)->toContain('CDMG-00010')
        ->and($csvAll)->toContain('Supermarket Alpha')
        ->and($csvAll)->toContain('Autumn Catalog 2026')
        ->and($csvAll)->toContain('CDMG-00020')
        ->and($csvAll)->toContain('Supermarket Beta')
        ->and($csvAll)->toContain('Winter Catalog 2026');

    // 2. Export filtered by type = 'lost'
    $responseLost = $this->actingAs($user)
        ->get(route('report-customer-catalog-damage', [
            'export' => 'excel',
            'type' => 'lost',
        ]));

    $responseLost->assertSuccessful()->assertStreamed();

    ob_start();
    $responseLost->sendContent();
    $csvLost = ob_get_clean();

    expect($csvLost)->toContain('CDMG-00020')
        ->and($csvLost)->toContain('Supermarket Beta')
        ->and($csvLost)->not->toContain('CDMG-00010')
        ->and($csvLost)->not->toContain('Supermarket Alpha');

    // 3. Export filtered by search = 'Alpha'
    $responseSearch = $this->actingAs($user)
        ->get(route('report-customer-catalog-damage', [
            'export' => 'excel',
            'search' => 'Alpha',
        ]));

    $responseSearch->assertSuccessful()->assertStreamed();

    ob_start();
    $responseSearch->sendContent();
    $csvSearch = ob_get_clean();

    expect($csvSearch)->toContain('CDMG-00010')
        ->and($csvSearch)->toContain('Supermarket Alpha')
        ->and($csvSearch)->not->toContain('CDMG-00020');

    // 4. Export filtered by date range
    $responseDate = $this->actingAs($user)
        ->get(route('report-customer-catalog-damage', [
            'export' => 'excel',
            'date_from' => now()->subDays(3)->toDateString(),
            'date_to' => now()->toDateString(),
        ]));

    $responseDate->assertSuccessful()->assertStreamed();

    ob_start();
    $responseDate->sendContent();
    $csvDate = ob_get_clean();

    expect($csvDate)->toContain('CDMG-00020')
        ->and($csvDate)->not->toContain('CDMG-00010');
});

test('catalog damage and loss report can be exported as pdf', function () {
    $branch = Branch::factory()->create(['is_active' => true]);
    $user = User::factory()->superAdmin()->create(['is_active' => true, 'branch_id' => $branch->id]);

    $salesman = Salesman::factory()->create(['branch_id' => $branch->id]);
    $customer = Customer::factory()->create([
        'shop_name' => 'Metro Retail',
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'customer_group_id' => CustomerGroup::factory(),
    ]);
    $catalog = Catalog::factory()->create(['name' => 'Spring 2026']);
    $batch = CatalogBatch::factory()->create(['catalog_id' => $catalog->id, 'branch_id' => $branch->id]);

    CustomerCatalogDamage::query()->create([
        'code' => 'CDMG-00099',
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'type' => 'damaged',
        'quantity' => 10,
        'status' => 'reported',
        'reported_at' => now()->subDay(),
        'notes' => 'Water damage',
        'created_by' => $user->id,
    ]);

    $pdfResponse = $this->actingAs($user)
        ->get(route('report-customer-catalog-damage', [
            'export' => 'pdf',
            'search' => 'Metro',
        ]));

    $pdfResponse->assertSuccessful()
        ->assertHeader('Content-Type', 'application/pdf');
});

test('catalog returns report can be exported as excel and pdf for customer returns', function () {
    $branch = Branch::factory()->create(['is_active' => true]);
    $user = User::factory()->superAdmin()->create(['is_active' => true, 'branch_id' => $branch->id]);
    $user->branches()->sync([$branch->id]);

    $salesmanUser = User::factory()->create(['name' => 'Tariq Salesman', 'branch_id' => $branch->id]);
    $salesman = Salesman::factory()->create(['user_id' => $salesmanUser->id, 'branch_id' => $branch->id]);
    $customer1 = Customer::factory()->create([
        'name' => 'Customer One',
        'shop_name' => 'Green Grocery',
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'customer_group_id' => CustomerGroup::factory(),
    ]);
    $customer2 = Customer::factory()->create([
        'name' => 'Customer Two',
        'shop_name' => 'Blue Mart',
        'branch_id' => $branch->id,
        'salesman_id' => $salesman->id,
        'customer_group_id' => CustomerGroup::factory(),
    ]);

    $catalog = Catalog::factory()->create(['name' => 'Summer Deals', 'code' => 'CAT-SUM-99']);
    $batch = CatalogBatch::factory()->create(['catalog_id' => $catalog->id, 'branch_id' => $branch->id]);

    CustomerCatalogReturn::query()->create([
        'code' => 'CRET-00101',
        'customer_id' => $customer1->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'quantity' => 15,
        'returned_at' => now()->subDays(4),
        'notes' => 'Surplus stock returned',
        'created_by' => $user->id,
    ]);

    CustomerCatalogReturn::query()->create([
        'code' => 'CRET-00102',
        'customer_id' => $customer2->id,
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'quantity' => 8,
        'returned_at' => now()->subDays(1),
        'notes' => 'Customer requested pickup',
        'created_by' => $user->id,
    ]);

    // 1. Export all customer returns as Excel
    $responseExcel = $this->actingAs($user)
        ->get(route('report-customer-catalog-returns', [
            'export' => 'excel',
            'kind' => 'return',
        ]));

    $responseExcel->assertSuccessful()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
        ->assertStreamed();

    ob_start();
    $responseExcel->sendContent();
    $csvContent = ob_get_clean();

    expect($csvContent)->toContain('CRET-00101')
        ->and($csvContent)->toContain('Green Grocery')
        ->and($csvContent)->toContain('Summer Deals')
        ->and($csvContent)->toContain('Customer -> Salesman')
        ->and($csvContent)->toContain('CRET-00102')
        ->and($csvContent)->toContain('Blue Mart');

    // 2. Export filtered by search = 'Green'
    $responseFiltered = $this->actingAs($user)
        ->get(route('report-customer-catalog-returns', [
            'export' => 'excel',
            'kind' => 'return',
            'search' => 'Green',
        ]));

    $responseFiltered->assertSuccessful()->assertStreamed();

    ob_start();
    $responseFiltered->sendContent();
    $csvFiltered = ob_get_clean();

    expect($csvFiltered)->toContain('CRET-00101')
        ->and($csvFiltered)->toContain('Green Grocery')
        ->and($csvFiltered)->not->toContain('CRET-00102')
        ->and($csvFiltered)->not->toContain('Blue Mart');

    // 3. Export as PDF
    $responsePdf = $this->actingAs($user)
        ->get(route('report-customer-catalog-returns', [
            'export' => 'pdf',
            'kind' => 'return',
            'search' => 'Green',
        ]));

    $responsePdf->assertSuccessful()
        ->assertHeader('Content-Type', 'application/pdf');
});

test('catalog returns report can be exported as excel and pdf for godown returns', function () {
    $branch = Branch::factory()->create(['is_active' => true]);
    $user = User::factory()->superAdmin()->create(['is_active' => true, 'branch_id' => $branch->id]);
    $user->branches()->sync([$branch->id]);

    $salesman = Salesman::factory()->create(['branch_id' => $branch->id]);
    $catalog = Catalog::factory()->create(['name' => 'Autumn Specials', 'code' => 'CAT-AUT-88']);
    $batch = CatalogBatch::factory()->create(['catalog_id' => $catalog->id, 'branch_id' => $branch->id]);

    SalesmanCatalogReturn::query()->create([
        'code' => 'SRET-00501',
        'salesman_id' => $salesman->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batch->id,
        'quantity' => 25,
        'returned_at' => now()->subDay(),
        'notes' => 'Returned from vehicle back to godown',
        'created_by' => $user->id,
    ]);

    // 1. Export Godown Returns as Excel
    $responseExcel = $this->actingAs($user)
        ->get(route('report-customer-catalog-returns', [
            'export' => 'excel',
            'kind' => 'godown-return',
        ]));

    $responseExcel->assertSuccessful()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
        ->assertStreamed();

    ob_start();
    $responseExcel->sendContent();
    $csvContent = ob_get_clean();

    expect($csvContent)->toContain('SRET-00501')
        ->and($csvContent)->toContain('Godown')
        ->and($csvContent)->toContain('Autumn Specials')
        ->and($csvContent)->toContain('Salesman -> Godown')
        ->and($csvContent)->toContain('25');

    // 2. Export Godown Returns as PDF
    $responsePdf = $this->actingAs($user)
        ->get(route('report-customer-catalog-returns', [
            'export' => 'pdf',
            'kind' => 'godown-return',
        ]));

    $responsePdf->assertSuccessful()
        ->assertHeader('Content-Type', 'application/pdf');
});

test('catalog damage and returns reports can be filtered by branch', function () {
    $branchA = Branch::factory()->create(['name' => 'Branch A', 'is_active' => true]);
    $branchB = Branch::factory()->create(['name' => 'Branch B', 'is_active' => true]);
    $user = User::factory()->superAdmin()->create(['is_active' => true, 'branch_id' => $branchA->id]);

    $catalog = Catalog::factory()->create(['name' => 'Test Catalog']);
    $batchA = CatalogBatch::factory()->create(['catalog_id' => $catalog->id, 'branch_id' => $branchA->id]);
    $batchB = CatalogBatch::factory()->create(['catalog_id' => $catalog->id, 'branch_id' => $branchB->id]);

    $uA = User::factory()->create(['name' => 'Salesman A', 'branch_id' => $branchA->id]);
    $sA = Salesman::factory()->create(['user_id' => $uA->id, 'branch_id' => $branchA->id, 'is_active' => true]);
    $cA = Customer::factory()->create(['branch_id' => $branchA->id, 'salesman_id' => $sA->id, 'customer_group_id' => CustomerGroup::factory()]);

    $uB = User::factory()->create(['name' => 'Salesman B', 'branch_id' => $branchB->id]);
    $sB = Salesman::factory()->create(['user_id' => $uB->id, 'branch_id' => $branchB->id, 'is_active' => true]);
    $cB = Customer::factory()->create(['branch_id' => $branchB->id, 'salesman_id' => $sB->id, 'customer_group_id' => CustomerGroup::factory()]);

    // Damage in branch A and B
    $dmgA = CustomerCatalogDamage::query()->create([
        'code' => 'CDMG-TEST-01',
        'customer_id' => $cA->id,
        'salesman_id' => $sA->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batchA->id,
        'type' => 'damaged',
        'quantity' => 5,
        'created_by' => $user->id,
    ]);
    $dmgB = CustomerCatalogDamage::query()->create([
        'code' => 'CDMG-TEST-02',
        'customer_id' => $cB->id,
        'salesman_id' => $sB->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batchB->id,
        'type' => 'damaged',
        'quantity' => 10,
        'created_by' => $user->id,
    ]);

    // Return in branch A and B
    $retA = CustomerCatalogReturn::query()->create([
        'code' => 'CRET-TEST-01',
        'customer_id' => $cA->id,
        'salesman_id' => $sA->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batchA->id,
        'quantity' => 2,
        'created_by' => $user->id,
    ]);
    $retB = CustomerCatalogReturn::query()->create([
        'code' => 'CRET-TEST-02',
        'customer_id' => $cB->id,
        'salesman_id' => $sB->id,
        'catalog_id' => $catalog->id,
        'catalog_batch_id' => $batchB->id,
        'quantity' => 4,
        'created_by' => $user->id,
    ]);

    // Report page has branches
    $this->actingAs($user)
        ->get(route('report-customer-catalog-damage'))
        ->assertSuccessful()
        ->assertSee('data-branches', false)
        ->assertSee('Branch A')
        ->assertSee('Branch B');

    // Filter damage data by Branch A
    $damageDataA = $this->actingAs($user)
        ->getJson(route('report-customer-catalog-activity-data', ['kind' => 'damage', 'branch_id' => $branchA->id]))
        ->assertSuccessful()
        ->json();
    expect($damageDataA['totals']['total_quantity'])->toBe(5)
        ->and(collect($damageDataA['data']['data'])->pluck('id')->all())->toContain($dmgA->id)
        ->and(collect($damageDataA['data']['data'])->pluck('id')->all())->not->toContain($dmgB->id);

    // Filter return data by Branch B
    $returnDataB = $this->actingAs($user)
        ->getJson(route('report-customer-catalog-returns-data', ['kind' => 'return', 'branch_id' => $branchB->id]))
        ->assertSuccessful()
        ->json();
    expect($returnDataB['totals']['total_quantity'])->toBe(4)
        ->and(collect($returnDataB['data']['data'])->pluck('id')->all())->toContain($retB->id)
        ->and(collect($returnDataB['data']['data'])->pluck('id')->all())->not->toContain($retA->id);
});

test('catalog damage and returns reports can be filtered by catalog', function () {
    $branch = Branch::factory()->create(['name' => 'Branch Main', 'is_active' => true]);
    $user = User::factory()->superAdmin()->create(['is_active' => true, 'branch_id' => $branch->id]);
    $user->branches()->sync([$branch->id]);

    $catalogX = Catalog::factory()->create(['name' => 'Catalog Alpha', 'code' => 'CAT-X']);
    $catalogY = Catalog::factory()->create(['name' => 'Catalog Beta', 'code' => 'CAT-Y']);

    $batchX = CatalogBatch::factory()->create(['catalog_id' => $catalogX->id, 'branch_id' => $branch->id]);
    $batchY = CatalogBatch::factory()->create(['catalog_id' => $catalogY->id, 'branch_id' => $branch->id]);

    $u = User::factory()->create(['name' => 'Salesman X', 'branch_id' => $branch->id]);
    $s = Salesman::factory()->create(['user_id' => $u->id, 'branch_id' => $branch->id, 'is_active' => true]);
    $c = Customer::factory()->create(['branch_id' => $branch->id, 'salesman_id' => $s->id, 'customer_group_id' => CustomerGroup::factory()]);

    $dmgX = CustomerCatalogDamage::query()->create([
        'code' => 'CDMG-X01',
        'customer_id' => $c->id,
        'salesman_id' => $s->id,
        'catalog_id' => $catalogX->id,
        'catalog_batch_id' => $batchX->id,
        'type' => 'damaged',
        'quantity' => 10,
        'status' => 'reported',
        'reported_at' => now(),
        'created_by' => $user->id,
    ]);

    $dmgY = CustomerCatalogDamage::query()->create([
        'code' => 'CDMG-Y01',
        'customer_id' => $c->id,
        'salesman_id' => $s->id,
        'catalog_id' => $catalogY->id,
        'catalog_batch_id' => $batchY->id,
        'type' => 'lost',
        'quantity' => 3,
        'status' => 'reported',
        'reported_at' => now(),
        'created_by' => $user->id,
    ]);

    // Check catalog damage report page displays catalogs data
    $this->actingAs($user)
        ->get(route('report-customer-catalog-damage'))
        ->assertSuccessful()
        ->assertSee('data-catalogs', false)
        ->assertSee('Catalog Alpha')
        ->assertSee('Catalog Beta');

    // Filter by Catalog Alpha (catalogX)
    $responseFiltered = $this->actingAs($user)
        ->getJson(route('report-customer-catalog-activity-data', [
            'kind' => 'damage',
            'catalog_id' => $catalogX->id,
        ]))
        ->assertSuccessful()
        ->json();

    expect($responseFiltered['totals']['total_quantity'])->toBe(10)
        ->and(collect($responseFiltered['data']['data'])->pluck('id')->all())->toContain($dmgX->id)
        ->and(collect($responseFiltered['data']['data'])->pluck('id')->all())->not->toContain($dmgY->id);

    // Export PDF with catalog filter
    $pdfResponse = $this->actingAs($user)
        ->get(route('report-customer-catalog-damage', [
            'export' => 'pdf',
            'kind' => 'damage',
            'catalog_id' => $catalogX->id,
        ]))
        ->assertSuccessful()
        ->assertHeader('Content-Type', 'application/pdf');
});
