<?php

namespace Database\Factories;

use App\Models\Catalog;
use App\Models\CatalogBatch;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockMovement>
 */
class StockMovementFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'catalog_id' => Catalog::factory(),
            'catalog_batch_id' => CatalogBatch::factory(),
            'salesmen_id' => null,
            'movement_type' => fake()->randomElement(['incoming', 'outgoing', 'transfer', 'damage', 'return']),
            'quantity' => fake()->numberBetween(1, 100),
            'reference_type' => null,
            'reference_id' => null,
            'notes' => fake()->optional()->sentence(),
            'performed_by' => User::factory(),
        ];
    }
}
