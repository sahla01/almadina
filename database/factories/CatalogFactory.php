<?php

namespace Database\Factories;

use App\Models\Catalog;
use App\Models\CatalogCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Catalog>
 */
class CatalogFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'catalog_category_id' => CatalogCategory::factory(),
            'name' => fake()->words(3, true),
            'code' => fake()->unique()->bothify('CAT-####'),
            'description' => fake()->optional()->sentence(),
            'version' => fake()->optional()->semver(),
            'status' => 'active',
            'image_path' => null,
        ];
    }
}
