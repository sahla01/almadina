<?php

namespace Database\Factories;

use App\Models\Catalog;
use App\Models\CatalogAllocation;
use App\Models\CatalogBatch;
use App\Models\Salesman;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CatalogAllocation>
 */
class CatalogAllocationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->regexify('CAT[0-9]{5}'),
            'catalog_id' => Catalog::factory(),
            'catalog_batch_id' => CatalogBatch::factory(),
            'source_type' => 'godown',
            'salesman_id' => Salesman::factory(),
            'quantity' => fake()->numberBetween(10, 100),
            'returned_quantity' => 0,
            'consumed_quantity' => 0,
            'damaged_quantity' => 0,
            'status' => 'active',
            'notes' => fake()->optional()->sentence(),
            'allocated_by' => User::factory(),
            'allocated_at' => now(),
        ];
    }
}
