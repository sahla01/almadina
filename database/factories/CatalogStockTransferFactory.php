<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\CatalogStockTransfer;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CatalogStockTransfer>
 */
class CatalogStockTransferFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'transfer_number' => 'TRF-'.str_pad((string) fake()->unique()->numberBetween(1, 99999), 5, '0', STR_PAD_LEFT),
            'from_branch_id' => Branch::factory(),
            'to_branch_id' => Branch::factory(),
            'transfer_date' => now()->toDateString(),
            'notes' => fake()->optional()->sentence(),
            'created_by' => User::factory(),
        ];
    }
}
