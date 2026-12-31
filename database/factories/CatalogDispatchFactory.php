<?php

namespace Database\Factories;

use App\Models\Catalog;
use App\Models\CatalogBatch;
use App\Models\CatalogDispatch;
use App\Models\Customer;
use App\Models\Salesman;
use App\Models\Visit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CatalogDispatch>
 */
class CatalogDispatchFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'visit_id' => Visit::factory(),
            'customer_id' => Customer::factory(),
            'salesman_id' => Salesman::factory(),
            'catalog_id' => Catalog::factory(),
            'catalog_batch_id' => CatalogBatch::factory(),
            'catalog_allocation_id' => null,
            'quantity' => fake()->numberBetween(1, 20),
            'dispatched_at' => now(),
            'notes' => fake()->optional()->sentence(),
            'latitude' => fake()->optional()->latitude(),
            'longitude' => fake()->optional()->longitude(),
        ];
    }
}
