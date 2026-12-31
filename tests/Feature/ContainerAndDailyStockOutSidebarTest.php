<?php

use App\Models\Branch;
use App\Models\Catalog;
use App\Models\Country;
use App\Models\DailyStockOutUpdate;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('super admin sees containers and daily stock out in the sidebar under catalog and inventory', function () {
    $superAdmin = User::factory()->superAdmin()->create([
        'is_active' => true,
    ]);

    $response = $this->actingAs($superAdmin)
        ->get(route('dashboard'))
        ->assertSuccessful();

    $response->assertSee('Catalog &amp; Inventory', false);
    $response->assertSee(route('admin.containers.index'), false);
    $response->assertSee('Containers', false);
    $response->assertSee(route('daily-stock-out.index'), false);
    $response->assertSee('Daily Stock Out', false);
});

test('navigating to containers page highlights the containers link and keeps group open', function () {
    $superAdmin = User::factory()->superAdmin()->create([
        'is_active' => true,
    ]);

    $response = $this->actingAs($superAdmin)
        ->get(route('admin.containers.index'))
        ->assertSuccessful();

    $response->assertSee('data-open="1"', false);
    $response->assertSee(route('admin.containers.index'), false);
    $response->assertSee('Containers', false);
});

test('navigating to daily stock out page highlights the daily stock out link and keeps group open', function () {
    $superAdmin = User::factory()->superAdmin()->create([
        'is_active' => true,
    ]);

    $response = $this->actingAs($superAdmin)
        ->get(route('daily-stock-out.index'))
        ->assertSuccessful();

    $response->assertSee('data-open="1"', false);
    $response->assertSee(route('daily-stock-out.index'), false);
    $response->assertSee('Daily Stock Out', false);
});

test('daily stock out palette carries forward the latest selection until updated today', function () {
    $superAdmin = User::factory()->superAdmin()->create([
        'is_active' => true,
    ]);
    $branch = Branch::factory()->create(['is_active' => true]);
    $catalog = Catalog::factory()->create([
        'status' => 'active',
        'total_colour_count' => 8,
    ]);

    DailyStockOutUpdate::create([
        'branch_id' => $branch->id,
        'catalog_id' => $catalog->id,
        'update_date' => now()->subDay()->toDateString(),
        'out_of_stock_codes' => [2, 5],
        'created_by' => $superAdmin->id,
    ]);

    $pageUrl = route('daily-stock-out.index', [
        'branch_id' => $branch->id,
        'catalog_id' => $catalog->id,
    ]);

    $response = $this->actingAs($superAdmin)
        ->get($pageUrl)
        ->assertSuccessful()
        ->assertSee('value="2-5"', false)
        ->assertSee('Showing the most recently saved stock-out selection.', false);

    expect($response->getContent())
        ->toMatch('/value="2"\s+checked>/')
        ->toMatch('/value="5"\s+checked>/')
        ->not->toMatch('/value="3"\s+checked>/');

    DailyStockOutUpdate::create([
        'branch_id' => $branch->id,
        'catalog_id' => $catalog->id,
        'update_date' => now()->toDateString(),
        'out_of_stock_codes' => [3],
        'created_by' => $superAdmin->id,
    ]);

    $response = $this->get($pageUrl)
        ->assertSuccessful()
        ->assertDontSee('Showing the most recently saved stock-out selection.', false);

    expect($response->getContent())->toMatch('/value="3"\s+checked>/');
});

test('daily stock out supports alphanumeric catalog codes', function () {
    $superAdmin = User::factory()->superAdmin()->create([
        'is_active' => true,
    ]);
    $branch = Branch::factory()->create(['is_active' => true]);
    $catalog = Catalog::factory()->create([
        'status' => 'active',
        'colour_code_type' => 'alphanumeric',
        'total_colour_count' => 2,
    ]);
    $catalog->colours()->createMany([
        ['colour_code' => 'FHKD90FG'],
        ['colour_code' => 'JKGKG056'],
    ]);

    $this->actingAs($superAdmin)
        ->get(route('daily-stock-out.index', [
            'branch_id' => $branch->id,
            'catalog_id' => $catalog->id,
        ]))
        ->assertSuccessful()
        ->assertSee('value="FHKD90FG"', false)
        ->assertSee('value="JKGKG056"', false);

    $this->post(route('daily-stock-out.store'), [
        'branch_id' => $branch->id,
        'catalog_id' => $catalog->id,
        'out_of_stock_codes' => 'fhkd90fg',
    ])->assertRedirect();

    $update = DailyStockOutUpdate::query()
        ->where('branch_id', $branch->id)
        ->where('catalog_id', $catalog->id)
        ->firstOrFail();

    expect($update->out_of_stock_codes)->toBe(['FHKD90FG']);
});

test('daily stock out published times use browser local time and APIs return ISO timestamps', function () {
    $country = Country::factory()->create();
    $branch = Branch::factory()->create([
        'country_id' => $country->id,
    ]);
    $director = User::factory()->director()->create([
        'country_id' => $country->id,
    ]);
    $director->branches()->sync([$branch->id]);
    $salesman = User::factory()->create([
        'branch_id' => $branch->id,
    ]);
    $catalog = Catalog::factory()->create([
        'status' => 'active',
        'total_colour_count' => 8,
    ]);
    $update = DailyStockOutUpdate::create([
        'branch_id' => $branch->id,
        'catalog_id' => $catalog->id,
        'update_date' => now()->toDateString(),
        'out_of_stock_codes' => [2],
        'published_at' => now()->subMinutes(30),
    ]);
    $expectedTimestamp = $update->published_at->toISOString();

    $directorApiResponse = $this->actingAs($director, 'api')
        ->getJson("/api/director/today-stock-outs?branch_id={$branch->id}")
        ->assertOk();
    $salesmanApiResponse = $this->getJson("/api/salesmen/{$salesman->id}/today-stock-outs")
        ->assertOk();

    expect($directorApiResponse->json('data.0.stockouts.0.published_at'))
        ->toBe($expectedTimestamp);
    expect($salesmanApiResponse->json('data.0.published_at'))
        ->toBe($expectedTimestamp);

    $pageResponse = $this->actingAs(User::factory()->superAdmin()->create(), 'web')
        ->get(route('daily-stock-out.index', [
            'branch_id' => $branch->id,
            'catalog_id' => $catalog->id,
        ]))
        ->assertSuccessful()
        ->assertSee('datetime="' . $expectedTimestamp . '"', false)
        ->assertSee("toLocaleTimeString('en-IN'", false);
});

test('user without permissions cannot access containers or daily stock out', function () {
    $role = Role::create([
        'name' => 'Restricted',
        'slug' => 'restricted',
        'is_system' => false,
    ]);

    $user = User::factory()->create([
        'role' => 'Restricted',
        'role_id' => $role->id,
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get(route('admin.containers.index'))
        ->assertForbidden();

    $this->actingAs($user)
        ->get(route('daily-stock-out.index'))
        ->assertForbidden();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertDontSee(route('admin.containers.index'), false)
        ->assertDontSee(route('daily-stock-out.index'), false);
});
