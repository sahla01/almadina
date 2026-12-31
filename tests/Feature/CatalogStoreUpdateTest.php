<?php

use App\Contracts\Repositories\CatalogRepositoryInterface;
use App\Models\Catalog;
use App\Models\CatalogCategory;
use App\Models\User;
use App\Services\CatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
});

test('catalog codes are generated sequentially', function () {
    Catalog::factory()->create(['code' => 'CAT-00007']);

    expect(app(CatalogRepositoryInterface::class)->generateCode())->toBe('CAT-00008');
});

test('authenticated users can create a catalog with a pdf file', function () {
    $user = User::factory()->create(['is_active' => true]);
    $category = CatalogCategory::factory()->create();
    $pdf = UploadedFile::fake()->create('catalog.pdf', 200, 'application/pdf');

    $response = $this->actingAs($user)->post(route('catalogs.store'), [
        'catalog_category_id' => $category->id,
        'name' => 'PDF Catalog',
        'description' => 'A sample catalog PDF',
        'version' => '1.0',
        'status' => 'active',
        'image' => $pdf,
    ], ['Accept' => 'application/json']);

    $response->assertCreated()
        ->assertJsonPath('data.name', 'PDF Catalog')
        ->assertJsonPath('data.is_pdf', true);

    $catalog = Catalog::query()->where('code', 'CAT-00001')->first();

    expect($catalog)->not->toBeNull()
        ->and($catalog->image_path)->not->toBeNull()
        ->and($catalog->is_pdf)->toBeTrue()
        ->and(str_ends_with(strtolower($catalog->image_path), '.pdf'))->toBeTrue();

    Storage::disk('public')->assertExists($catalog->image_path);
});

test('authenticated users can create a catalog with an image file', function () {
    $user = User::factory()->create(['is_active' => true]);
    $category = CatalogCategory::factory()->create();
    $image = UploadedFile::fake()->image('catalog.jpg', 1200, 800);

    $response = $this->actingAs($user)->post(route('catalogs.store'), [
        'catalog_category_id' => $category->id,
        'name' => 'Image Catalog',
        'status' => 'active',
        'image' => $image,
    ], ['Accept' => 'application/json']);

    $response->assertCreated()
        ->assertJsonPath('data.name', 'Image Catalog')
        ->assertJsonPath('data.is_pdf', false);

    $catalog = Catalog::query()->where('code', 'CAT-00001')->first();

    expect($catalog)->not->toBeNull()
        ->and($catalog->image_path)->not->toBeNull()
        ->and($catalog->is_pdf)->toBeFalse();

    Storage::disk('public')->assertExists($catalog->image_path);
});

test('numeric catalogs generate colour codes without storing individual colour rows', function () {
    $user = User::factory()->create(['is_active' => true]);
    $category = CatalogCategory::factory()->create();

    $response = $this->actingAs($user)->post(route('catalogs.store'), [
        'catalog_category_id' => $category->id,
        'name' => 'Numeric Catalog',
        'status' => 'active',
        'total_colour_count' => 25,
    ], ['Accept' => 'application/json']);

    $response->assertCreated()
        ->assertJsonPath('data.colour_code_type', 'numeric')
        ->assertJsonPath('data.total_colour_count', 25);

    $catalog = Catalog::query()->where('name', 'Numeric Catalog')->firstOrFail();

    expect($catalog->colours()->count())->toBe(0)
        ->and(app(CatalogService::class)->getColourCodes($catalog))->toBe(range(1, 25));
});

test('alphanumeric catalogs store and update their individual colour codes', function () {
    $user = User::factory()->create(['is_active' => true]);
    $category = CatalogCategory::factory()->create();

    $response = $this->actingAs($user)->post(route('catalogs.store'), [
        'catalog_category_id' => $category->id,
        'name' => 'Alphanumeric Catalog',
        'status' => 'active',
        'colour_code_type' => 'alphanumeric',
        'colour_codes' => "FHKD90FG\nJKGKG056, abc123",
    ], ['Accept' => 'application/json']);

    $response->assertCreated()
        ->assertJsonPath('data.colour_code_type', 'alphanumeric')
        ->assertJsonPath('data.total_colour_count', 3);

    $catalog = Catalog::query()->where('name', 'Alphanumeric Catalog')->firstOrFail();

    expect(app(CatalogService::class)->getColourCodes($catalog))
        ->toBe(['FHKD90FG', 'JKGKG056', 'ABC123']);

    $this->actingAs($user)
        ->getJson(route('catalogs.data'))
        ->assertSuccessful()
        ->assertJsonPath('data.0.colour_code_type', 'alphanumeric')
        ->assertJsonPath('data.0.colour_codes', ['FHKD90FG', 'JKGKG056', 'ABC123']);

    $this->post(route('catalogs.update', $catalog), [
        '_method' => 'PUT',
        'catalog_category_id' => $category->id,
        'code' => $catalog->code,
        'name' => $catalog->name,
        'status' => 'active',
        'colour_code_type' => 'alphanumeric',
        'colour_codes' => "xyz123\nJKGKG056",
    ], ['Accept' => 'application/json'])
        ->assertSuccessful()
        ->assertJsonPath('data.total_colour_count', 2);

    expect(app(CatalogService::class)->getColourCodes($catalog->fresh()))
        ->toBe(['XYZ123', 'JKGKG056']);
});

test('catalog image must be an image or pdf', function () {
    $user = User::factory()->create(['is_active' => true]);
    $category = CatalogCategory::factory()->create();
    $file = UploadedFile::fake()->create('notes.txt', 10, 'text/plain');

    $this->actingAs($user)->post(route('catalogs.store'), [
        'catalog_category_id' => $category->id,
        'code' => 'CAT-BAD-1',
        'name' => 'Bad File Catalog',
        'status' => 'active',
        'image' => $file,
    ], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['image']);
});

test('authenticated users can replace a catalog file with a pdf on update', function () {
    $user = User::factory()->create(['is_active' => true]);
    $category = CatalogCategory::factory()->create();
    $catalog = Catalog::factory()->create([
        'catalog_category_id' => $category->id,
        'image_path' => 'catalogs/old.jpg',
    ]);

    Storage::disk('public')->put('catalogs/old.jpg', 'old-image');

    $pdf = UploadedFile::fake()->create('updated.pdf', 150, 'application/pdf');

    $response = $this->actingAs($user)->post(route('catalogs.update', $catalog), [
        '_method' => 'PUT',
        'catalog_category_id' => $category->id,
        'code' => $catalog->code,
        'name' => $catalog->name,
        'status' => $catalog->status,
        'image' => $pdf,
    ], ['Accept' => 'application/json']);

    $response->assertSuccessful()
        ->assertJsonPath('data.is_pdf', true);

    $catalog->refresh();

    expect($catalog->is_pdf)->toBeTrue()
        ->and(str_ends_with(strtolower($catalog->image_path), '.pdf'))->toBeTrue();

    Storage::disk('public')->assertMissing('catalogs/old.jpg');
    Storage::disk('public')->assertExists($catalog->image_path);
});

test('catalogs data endpoint includes is_pdf flag', function () {
    $user = User::factory()->create(['is_active' => true]);
    Catalog::factory()->create([
        'image_path' => 'catalogs/sample.pdf',
    ]);

    $this->actingAs($user)
        ->getJson(route('catalogs.data'))
        ->assertSuccessful()
        ->assertJsonPath('data.0.is_pdf', true)
        ->assertJsonStructure([
            'data' => [
                ['id', 'code', 'name', 'image_url', 'is_pdf'],
            ],
        ]);
});
