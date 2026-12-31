<?php

namespace Database\Seeders;

use App\Models\Catalog;
use App\Models\CatalogAllocation;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Seeder;

class StockMovementSeeder extends Seeder
{
    public function run(): void
    {
        $warehouseUser = User::query()->where('role', 'Warehouse')->firstOrFail();
        $catalogs = Catalog::query()->with('batches')->limit(4)->get();

        foreach ($catalogs as $catalog) {
            $batch = $catalog->batches->first();

            if (! $batch) {
                continue;
            }

            StockMovement::query()->create([
                'catalog_id' => $catalog->id,
                'catalog_batch_id' => $batch->id,
                'salesman_id' => null,
                'movement_type' => 'incoming',
                'quantity' => fake()->numberBetween(500, 1000),
                'reference_type' => null,
                'reference_id' => null,
                'notes' => 'Initial warehouse stock received from supplier',
                'performed_by' => $warehouseUser->id,
                'created_at' => now()->subMonths(2),
            ]);
        }

        $allocations = CatalogAllocation::query()->with(['catalog', 'batch', 'salesman'])->limit(6)->get();

        foreach ($allocations as $allocation) {
            StockMovement::query()->create([
                'catalog_id' => $allocation->catalog_id,
                'catalog_batch_id' => $allocation->catalog_batch_id,
                'salesman_id' => $allocation->salesman_id,
                'movement_type' => 'outgoing',
                'quantity' => $allocation->quantity,
                'reference_type' => CatalogAllocation::class,
                'reference_id' => $allocation->id,
                'notes' => 'Catalog allocated to salesman '.$allocation->salesman->employee_code,
                'performed_by' => $warehouseUser->id,
                'created_at' => $allocation->allocated_at,
            ]);
        }

        $firstCatalog = $catalogs->first();
        $firstBatch = $firstCatalog?->batches->first();

        if ($firstCatalog && $firstBatch) {
            StockMovement::query()->create([
                'catalog_id' => $firstCatalog->id,
                'catalog_batch_id' => $firstBatch->id,
                'salesman_id' => null,
                'movement_type' => 'damage',
                'quantity' => fake()->numberBetween(2, 8),
                'reference_type' => null,
                'reference_id' => null,
                'notes' => 'Damaged units removed during warehouse inspection',
                'performed_by' => $warehouseUser->id,
                'created_at' => now()->subWeek(),
            ]);
        }
    }
}
