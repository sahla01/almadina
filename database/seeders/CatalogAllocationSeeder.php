<?php

namespace Database\Seeders;

use App\Models\Catalog;
use App\Models\CatalogAllocation;
use App\Models\Salesman;
use App\Models\User;
use Illuminate\Database\Seeder;

class CatalogAllocationSeeder extends Seeder
{
    public function run(): void
    {
        $salesmen = Salesman::query()->get();
        $catalogs = Catalog::query()->with('batches')->get();
        $allocator = User::query()->where('role', 'Warehouse')->firstOrFail();
        $allocationCounter = 1;

        foreach ($salesmen as $salesman) {
            $catalogsForSalesman = $catalogs->random(fake()->numberBetween(3, 5));

            foreach ($catalogsForSalesman as $catalog) {
                $batch = $catalog->batches->first();

                if (! $batch) {
                    continue;
                }

                $quantity = fake()->numberBetween(20, 80);
                $consumed = fake()->numberBetween(5, (int) ($quantity * 0.6));
                $returned = fake()->numberBetween(0, (int) (($quantity - $consumed) * 0.3));

                CatalogAllocation::query()->create([
                    'code' => 'CAT'.str_pad((string) $allocationCounter, 5, '0', STR_PAD_LEFT),
                    'catalog_id' => $catalog->id,
                    'catalog_batch_id' => $batch->id,
                    'salesman_id' => $salesman->id,
                    'quantity' => $quantity,
                    'returned_quantity' => $returned,
                    'consumed_quantity' => $consumed,
                    'status' => fake()->randomElement(['active', 'active', 'completed']),
                    'notes' => fake()->optional(0.4)->sentence(),
                    'allocated_by' => $allocator->id,
                    'allocated_at' => now()->subDays(fake()->numberBetween(7, 30)),
                ]);

                $allocationCounter++;
            }
        }
    }
}
