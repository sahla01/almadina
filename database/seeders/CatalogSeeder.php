<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Catalog;
use App\Models\CatalogBatch;
use App\Models\CatalogCategory;
use App\Models\CatalogStock;
use App\Models\User;
use Illuminate\Database\Seeder;

class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        $warehouseUser = User::query()->where('role', 'Warehouse')->firstOrFail();
        $branches = Branch::query()->where('is_active', true)->orderBy('name')->get();

        $childrenCategory = CatalogCategory::query()->create([
            'code' => 'CCAT001',
            'parent_id' => null,
            'name' => 'Children\'s Cartoons',
            'description' => 'Window cartoon designs featuring popular children\'s characters',
            'is_active' => true,
        ]);

        $disneyCategory = CatalogCategory::query()->create([
            'code' => 'CCAT002',
            'parent_id' => null,
            'name' => 'Disney Collection',
            'description' => 'Disney-themed window cartoon catalog editions',
            'is_active' => true,
        ]);

        $superheroCategory = CatalogCategory::query()->create([
            'code' => 'CCAT003',
            'parent_id' => null,
            'name' => 'Superheroes & Action',
            'description' => 'Superhero and action-themed window cartoon catalogs',
            'is_active' => true,
        ]);

        CatalogCategory::query()->create([
            'code' => 'CCAT004',
            'parent_id' => $childrenCategory->id,
            'name' => 'Classic Characters',
            'description' => 'Timeless cartoon characters for window decoration',
            'is_active' => true,
        ]);

        CatalogCategory::query()->create([
            'code' => 'CCAT005',
            'parent_id' => $disneyCategory->id,
            'name' => 'Princess & Fairytale',
            'description' => 'Disney princess and fairytale window cartoon designs',
            'is_active' => true,
        ]);

        $catalogs = [
            [
                'catalog_category_id' => $childrenCategory->id,
                'name' => 'Window Cartoon Catalog - Tom & Jerry Collection',
                'code' => '1001',
                'description' => 'Printed catalog featuring Tom & Jerry window cartoon designs',
                'version' => '2026.1',
                'status' => 'active',
            ],
            [
                'catalog_category_id' => $childrenCategory->id,
                'name' => 'Window Cartoon Catalog - Looney Tunes Edition',
                'code' => '1002',
                'description' => 'Looney Tunes character window film designs for kids\' rooms',
                'version' => '2026.1',
                'status' => 'active',
            ],
            [
                'catalog_category_id' => $childrenCategory->id,
                'name' => 'Window Cartoon Catalog - Paw Patrol Series',
                'code' => '1003',
                'description' => 'Paw Patrol themed window cartoon catalog for retail display',
                'version' => '2026.1',
                'status' => 'active',
            ],
            [
                'catalog_category_id' => $disneyCategory->id,
                'name' => 'Window Cartoon Catalog - Mickey & Friends',
                'code' => '2001',
                'description' => 'Mickey Mouse and friends window cartoon design catalog',
                'version' => '2026.1',
                'status' => 'active',
            ],
            [
                'catalog_category_id' => $disneyCategory->id,
                'name' => 'Window Cartoon Catalog - Disney Princess Edition',
                'code' => '2002',
                'description' => 'Disney princess window cartoon catalog with full color samples',
                'version' => '2026.1',
                'status' => 'active',
            ],
            [
                'catalog_category_id' => $superheroCategory->id,
                'name' => 'Window Cartoon Catalog - Spiderman & Avengers',
                'code' => '3001',
                'description' => 'Marvel superhero window cartoon designs for boys\' rooms',
                'version' => '2026.1',
                'status' => 'active',
            ],
            [
                'catalog_category_id' => $superheroCategory->id,
                'name' => 'Window Cartoon Catalog - Batman & DC Heroes',
                'code' => '3002',
                'description' => 'DC Comics superhero window cartoon catalog edition',
                'version' => '2026.1',
                'status' => 'active',
            ],
            [
                'catalog_category_id' => $childrenCategory->id,
                'name' => 'Window Cartoon Catalog - Nursery Rhymes Vol. 1',
                'code' => '1004',
                'description' => 'Nursery rhyme themed window cartoon designs for toddlers',
                'version' => '2026.1',
                'status' => 'active',
            ],
        ];

        $createdCatalogs = collect();

        foreach ($catalogs as $catalogData) {
            $createdCatalogs->push(Catalog::query()->create($catalogData));
        }

        foreach ($branches as $index => $branch) {
            $stock = CatalogStock::query()->create([
                'stock_number' => 'B'.str_pad((string) ($index + 1), 5, '0', STR_PAD_LEFT),
                'branch_id' => $branch->id,
                'distribution_date' => now()->subMonths(2)->addWeeks($index)->toDateString(),
                'notes' => "Print stock received at {$branch->name}",
                'created_by' => $warehouseUser->id,
            ]);

            foreach ($createdCatalogs as $catalog) {
                CatalogBatch::query()->create([
                    'catalog_stock_id' => $stock->id,
                    'catalog_id' => $catalog->id,
                    'batch_number' => $stock->stock_number,
                    'branch_id' => $branch->id,
                    'distribution_date' => $stock->distribution_date,
                    'available_stock' => fake()->numberBetween(50, 500),
                    'notes' => $stock->notes,
                    'created_by' => $warehouseUser->id,
                ]);
            }
        }
    }
}
