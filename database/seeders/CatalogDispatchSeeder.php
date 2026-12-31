<?php

namespace Database\Seeders;

use App\Models\CatalogAllocation;
use App\Models\CatalogDispatch;
use App\Models\Visit;
use Illuminate\Database\Seeder;

class CatalogDispatchSeeder extends Seeder
{
    public function run(): void
    {
        $visits = Visit::query()
            ->where('visit_type', 'distribution')
            ->get();

        $allocationsBySalesman = CatalogAllocation::query()->get()->groupBy('salesman_id');

        $dispatchNotes = [
            'Catalog set handed over to the shop owner for window display.',
            'Delivered the latest catalog batch samples to the customer.',
            'Restocked the catalog display counter with new samples.',
            'Provided replacement catalogs for damaged display copies.',
        ];

        foreach ($visits as $visit) {
            $allocation = $allocationsBySalesman
                ->get($visit->salesman_id, collect())
                ->first(fn (CatalogAllocation $allocation) => $allocation->consumed_quantity < $allocation->quantity);

            // No visit_type distribution entry is created unless the salesman
            // has an allocation with stock left to dispatch from.
            if (! $allocation) {
                continue;
            }

            $remaining = $allocation->quantity - $allocation->consumed_quantity;
            $quantity = fake()->numberBetween(1, min(5, $remaining));

            CatalogDispatch::query()->create([
                'visit_id' => $visit->id,
                'customer_id' => $visit->customer_id,
                'salesman_id' => $visit->salesman_id,
                'catalog_id' => $allocation->catalog_id,
                'catalog_batch_id' => $allocation->catalog_batch_id,
                'catalog_allocation_id' => $allocation->id,
                'quantity' => $quantity,
                'dispatched_at' => $visit->visit_date,
                'notes' => fake()->boolean(60) ? fake()->randomElement($dispatchNotes) : null,
                'latitude' => $visit->latitude,
                'longitude' => $visit->longitude,
            ]);

            $allocation->consumed_quantity += $quantity;
            $allocation->save();
        }
    }
}
