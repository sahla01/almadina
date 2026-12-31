<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\CatalogStock;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CatalogStock>
 */
class CatalogStockFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'stock_number' => 'B'.str_pad((string) fake()->unique()->numberBetween(1, 99999), 5, '0', STR_PAD_LEFT),
            'branch_id' => Branch::factory(),
            'distribution_date' => fake()->optional()->date(),
            'notes' => fake()->optional()->sentence(),
            'created_by' => User::factory(),
        ];
    }
}
