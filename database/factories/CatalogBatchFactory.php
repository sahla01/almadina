<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Catalog;
use App\Models\CatalogBatch;
use App\Models\CatalogStock;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CatalogBatch>
 */
class CatalogBatchFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'catalog_id' => Catalog::factory(),
            'batch_number' => fake()->unique()->bothify('BATCH-####'),
            'branch_id' => Branch::factory(),
            'distribution_date' => fake()->optional()->date(),
            'available_stock' => fake()->numberBetween(0, 500),
            'notes' => fake()->optional()->sentence(),
            'created_by' => User::factory(),
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (CatalogBatch $batch): void {
            if ($batch->catalog_stock_id) {
                return;
            }

            $stockNumber = $batch->batch_number ?: 'B'.str_pad((string) fake()->unique()->numberBetween(1, 99999), 5, '0', STR_PAD_LEFT);

            if (CatalogStock::query()->where('stock_number', $stockNumber)->exists()) {
                $stockNumber = $stockNumber.'-'.$batch->catalog_id;
            }

            $stock = CatalogStock::query()->create([
                'stock_number' => $stockNumber,
                'branch_id' => $batch->branch_id,
                'distribution_date' => $batch->distribution_date,
                'notes' => $batch->notes,
                'created_by' => $batch->created_by,
            ]);

            $batch->catalog_stock_id = $stock->id;
            $batch->batch_number = $batch->batch_number ?: $stock->stock_number;
        });
    }
}
