<?php

namespace App\Console\Commands;

use App\Models\CatalogActivity;
use App\Models\CustomerCatalogDamage;
use App\Models\CustomerCatalogReturn;
use App\Models\SalesmanCatalogReturn;
use Illuminate\Console\Command;

class BackfillCatalogActivities extends Command
{
    protected $signature = 'catalog-activities:backfill';

    protected $description = 'Copy existing returns / damages / losses into catalog_activities';

    public function handle(): int
    {
        $this->info('Backfilling customer returns...');
        CustomerCatalogReturn::query()->chunkById(500, function ($records) {
            foreach ($records as $record) {
                $this->store($record, 'customer', 'return', $record->returned_at);
            }
        });

        $this->info('Backfilling my stock returns...');
        SalesmanCatalogReturn::query()->chunkById(500, function ($records) {
            foreach ($records as $record) {
                $this->store($record, 'my_stock', 'return', $record->returned_at);
            }
        });

        $this->info('Backfilling damages and losses...');
        CustomerCatalogDamage::query()->chunkById(500, function ($records) {
            foreach ($records as $record) {
                $this->store(
                    $record,
                    $record->customer_id ? 'customer' : 'my_stock',
                    $record->type === 'lost' ? 'loss' : 'damage',
                    $record->reported_at,
                );
            }
        });

        $this->info('Done.');

        return self::SUCCESS;
    }

    private function store($record, string $source, string $activityType, $date): void
    {
        CatalogActivity::updateOrCreate(
            [
                'recordable_type' => $record::class,
                'recordable_id' => $record->id,
            ],
            [
                'code' => $record->getAttribute('code'),
                'salesman_id' => $record->salesman_id,
                'customer_id' => $source === 'customer' ? $record->customer_id : null,
                'catalog_id' => $record->catalog_id,
                'source' => $source,
                'activity_type' => $activityType,
                'quantity' => (int) $record->quantity,
                'image_path' => $record->getAttribute('image_path'),
                'images' => $record->getAttribute('image_path')
                 ? [$record->getAttribute('image_path')]
                 : null,
                'notes' => $record->getAttribute('notes'),
                'activity_at' => $date ?? $record->created_at ?? now(),
            ],
        );
    }
}
