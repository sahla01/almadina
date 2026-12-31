<?php

use App\Models\Branch;
use App\Models\Catalog;
use App\Models\CatalogCategory;
use App\Models\CatalogStockTransfer;
use App\Models\CatalogStockTransferItem;
use App\Models\Country;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function superAdmin(): User
{
    return User::factory()->create([
        'is_active' => true,
        'role' => 'Super Admin',
    ]);
}

test('a country with branches cannot be deleted', function () {
    $country = Country::factory()->create();
    Branch::factory()->create(['country_id' => $country->id]);

    $this->actingAs(superAdmin())
        ->deleteJson(route('countries.destroy', $country))
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Cannot delete country because it has branches attached. Delete or archive the dependent branches first.');

    $this->assertModelExists($country);
});

test('a branch with stock transfers cannot be deleted', function () {
    $country = Country::factory()->create();
    $branch = Branch::factory()->create(['country_id' => $country->id]);
    $otherBranch = Branch::factory()->create(['country_id' => $country->id]);

    CatalogStockTransfer::factory()->create([
        'from_branch_id' => $otherBranch->id,
        'to_branch_id' => $branch->id,
    ]);

    $this->actingAs(superAdmin())
        ->deleteJson(route('branches.destroy', $branch))
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Cannot delete branch because it has existing stock transfers attached.');

    $this->assertModelExists($branch);
});

test('a category with catalog items cannot be deleted', function () {
    $category = CatalogCategory::factory()->create();
    $catalog = Catalog::factory()->create(['catalog_category_id' => $category->id]);
    $country = Country::factory()->create();
    $fromBranch = Branch::factory()->create(['country_id' => $country->id]);
    $toBranch = Branch::factory()->create(['country_id' => $country->id]);
    $transfer = CatalogStockTransfer::factory()->create([
        'from_branch_id' => $fromBranch->id,
        'to_branch_id' => $toBranch->id,
    ]);

    CatalogStockTransferItem::query()->create([
        'catalog_stock_transfer_id' => $transfer->id,
        'catalog_id' => $catalog->id,
        'quantity' => 1,
    ]);

    $this->actingAs(superAdmin())
        ->deleteJson(route('catalog-categories.destroy', $category))
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Cannot delete category because it has catalog items attached. Delete or archive the catalog items first.');

    $this->assertModelExists($category);
});

test('a catalog linked to stock transfers cannot be deleted', function () {
    $catalog = Catalog::factory()->create();
    $country = Country::factory()->create();
    $fromBranch = Branch::factory()->create(['country_id' => $country->id]);
    $toBranch = Branch::factory()->create(['country_id' => $country->id]);
    $transfer = CatalogStockTransfer::factory()->create([
        'from_branch_id' => $fromBranch->id,
        'to_branch_id' => $toBranch->id,
    ]);

    CatalogStockTransferItem::query()->create([
        'catalog_stock_transfer_id' => $transfer->id,
        'catalog_id' => $catalog->id,
        'quantity' => 1,
    ]);

    $this->actingAs(superAdmin())
        ->deleteJson(route('catalogs.destroy', $catalog))
        ->assertUnprocessable()
        ->assertJsonPath('message', 'This catalog cannot be deleted because it is linked to existing stock transfer records.');

    $this->assertModelExists($catalog);
});

test('master settings records without dependencies can be deleted', function () {
    $country = Country::factory()->create();
    $branch = Branch::factory()->create(['country_id' => $country->id]);
    $category = CatalogCategory::factory()->create();
    $user = superAdmin();

    $this->actingAs($user)
        ->deleteJson(route('branches.destroy', $branch))
        ->assertSuccessful();

    $this->actingAs($user)
        ->deleteJson(route('countries.destroy', $country))
        ->assertSuccessful();

    $this->actingAs($user)
        ->deleteJson(route('catalog-categories.destroy', $category))
        ->assertSuccessful();

    $this->assertModelMissing($branch);
    $this->assertModelMissing($country);
    $this->assertModelMissing($category);
});
