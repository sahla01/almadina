<?php

use App\Models\Catalog;
use App\Models\Container;
use App\Models\ContainerItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('opening edit section shows all catalogs under the container', function () {
    $superAdmin = User::factory()->superAdmin()->create([
        'is_active' => true,
    ]);

    $catalogA = Catalog::factory()->create(['name' => 'Catalog Alpha', 'status' => 'active']);
    $catalogB = Catalog::factory()->create(['name' => 'Catalog Beta', 'status' => 'active']);
    $catalogC = Catalog::factory()->create(['name' => 'Catalog Gamma', 'status' => 'active']);
    $catalogOther = Catalog::factory()->create(['name' => 'Catalog Other', 'status' => 'active']);

    // Container 1 (older, will be rendered last in the table because list orders by desc(id))
    $containerOlder = Container::create([
        'container_no' => 'CONT-OLD',
        'status' => 'ordered',
        'branch' => 'UAE',
    ]);
    ContainerItem::create([
        'container_id' => $containerOlder->id,
        'catalog_id' => $catalogOther->id,
        'colour_codes' => ['99'],
        'rolls' => 5,
        'colour_details' => [
            ['colour_code' => '99', 'meter' => 10, 'rolls' => 5],
        ],
    ]);

    // Container 2 (target container with 3 catalogs)
    $containerTarget = Container::create([
        'container_no' => 'CONT-TARGET',
        'status' => 'loading',
        'branch' => 'UAE',
    ]);
    ContainerItem::create([
        'container_id' => $containerTarget->id,
        'catalog_id' => $catalogA->id,
        'colour_codes' => ['1'],
        'rolls' => 10,
        'colour_details' => [
            ['colour_code' => '1', 'meter' => 100, 'rolls' => 10],
        ],
    ]);
    ContainerItem::create([
        'container_id' => $containerTarget->id,
        'catalog_id' => $catalogB->id,
        'colour_codes' => ['2'],
        'rolls' => 20,
        'colour_details' => [
            ['colour_code' => '2', 'meter' => 200, 'rolls' => 20],
        ],
    ]);
    ContainerItem::create([
        'container_id' => $containerTarget->id,
        'catalog_id' => $catalogC->id,
        'colour_codes' => ['3'],
        'rolls' => 30,
        'colour_details' => [
            ['colour_code' => '3', 'meter' => 300, 'rolls' => 30],
        ],
    ]);

    $response = $this->actingAs($superAdmin)
        ->get(route('admin.containers.index', ['edit' => $containerTarget->id]))
        ->assertSuccessful();

    // Check that all 3 catalog select fields exist in the form
    $response->assertSee('name="items[0][catalog_id]"', false);
    $response->assertSee('name="items[1][catalog_id]"', false);
    $response->assertSee('name="items[2][catalog_id]"', false);

    // Check that the selected catalog IDs match
    $response->assertSee('<option value="'.$catalogA->id.'" selected', false);
    $response->assertSee('<option value="'.$catalogB->id.'" selected', false);
    $response->assertSee('<option value="'.$catalogC->id.'" selected', false);

    // Verify colour values are properly preserved in edit section
    $response->assertSee('value="100"', false);
    $response->assertSee('value="200"', false);
    $response->assertSee('value="300"', false);
});
