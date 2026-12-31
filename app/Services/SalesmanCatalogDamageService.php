<?php

namespace App\Services;

use App\Models\CatalogAllocation;
use App\Models\CatalogBatch;
use App\Models\CustomerCatalogDamage;
use App\Models\StockMovement;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class SalesmanCatalogDamageService
{
    public function report(array $data): CustomerCatalogDamage
    {
        $user = auth('api')->user();

        if (! $user?->salesman) {
            throw new HttpException(
                403,
                'This account is not registered as a salesman.'
            );
        }

        $imagePath = null;

        try {
            return DB::transaction(function () use (
                $data,
                $user,
                &$imagePath
            ): CustomerCatalogDamage {
                $quantity = (int) $data['quantity'];
                $catalogId = (int) $data['catalog_id'];
                $salesmanId = (int) $user->salesman->id;

                // Find all active allocations for this catalog and salesman.
                $allocations = CatalogAllocation::query()
                    ->where('salesman_id', $salesmanId)
                    ->where('catalog_id', $catalogId)
                    ->where('status', 'active')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                $totalAvailable = 0;
                $selectedAllocation = null;

                foreach ($allocations as $allocation) {
                    $available = max(
                        0,
                        (int) $allocation->quantity
                            - (int) $allocation->returned_quantity
                            - (int) $allocation->consumed_quantity
                            - (int) $allocation->damaged_quantity
                    );

                    $totalAvailable += $available;

                    // Choose an allocation that can cover the full quantity.
                    if (
                        $selectedAllocation === null
                        && $available >= $quantity
                    ) {
                        $selectedAllocation = $allocation;
                    }
                }

                if ($quantity > $totalAvailable) {
                    throw ValidationException::withMessages([
                        'quantity' => "Insufficient salesman stock. Available: {$totalAvailable}.",
                    ]);
                }

                if ($selectedAllocation === null) {
                    throw ValidationException::withMessages([
                        'quantity' => 'The available stock is spread across multiple allocations. '
                            .'This request requires allocation-wise damage records.',
                    ]);
                }

                $allocation = $selectedAllocation;

                if (
                    ($data['type'] ?? null) === 'damaged'
                    && ($data['image'] ?? null) instanceof UploadedFile
                ) {
                    $imagePath = $data['image']->store(
                        'customer-catalog-damages',
                        'public'
                    );
                }

                $allocation->increment('damaged_quantity', $quantity);

                $batch = null;
                if ($allocation->catalog_batch_id) {
                    $batch = CatalogBatch::query()
                        ->whereKey($allocation->catalog_batch_id)
                        ->lockForUpdate()
                        ->first();

                    if ($batch) {
                        if ((int) $batch->allocated_stock < $quantity) {
                            throw ValidationException::withMessages([
                                'quantity' => 'The catalog batch does not contain enough allocated stock to record this damage or loss.',
                            ]);
                        }

                        $batch->decrement('available_stock', $quantity);
                        $batch->decrement('allocated_stock', $quantity);
                    }
                }

                $record = CustomerCatalogDamage::create([
                    'code' => 'SDMG-'.str_pad((string) ((CustomerCatalogDamage::query()
                        ->where('code', 'like', 'SDMG-%')
                        ->pluck('code')
                        ->map(fn ($code) => (int) substr($code, 5))
                        ->max() ?? 0) + 1),
                        5,
                        '0',
                        STR_PAD_LEFT
                    ),
                    'customer_id' => null,
                    'salesman_id' => $salesmanId,
                    'catalog_id' => $allocation->catalog_id,
                    'catalog_batch_id' => $allocation->catalog_batch_id,
                    'catalog_allocation_id' => $allocation->id,
                    'type' => $data['type'],
                    'quantity' => $quantity,
                    'image_path' => $imagePath,
                    'status' => 'handed_over',
                    'reported_at' => now(),
                    'handed_over_at' => now(),
                    'handed_over_to' => $user->id,
                    'notes' => $data['notes'] ?? null,
                    'created_by' => $user->id,
                ]);

                if ($allocation->source_type !== 'opening_return') {
                    StockMovement::create([
                        'catalog_id' => $allocation->catalog_id,
                        'catalog_batch_id' => $allocation->catalog_batch_id,
                        'salesman_id' => $salesmanId,
                        'movement_type' => 'damage',
                        'quantity' => $quantity,
                        'reference_type' => CustomerCatalogDamage::class,
                        'reference_id' => $record->id,
                        'notes' => $data['type'] === 'damaged'
                            ? 'Catalog damaged while held by salesman'
                            : 'Catalog lost while held by salesman',
                        'performed_by' => $user->id,
                    ]);
                }

                $catalogName = $record->catalog()->value('name')
                    ?? 'Catalog #'.$allocation->catalog_id;

                $activityTitle = $data['type'] === 'lost'
                    ? 'Salesman Catalog Loss'
                    : 'Salesman Catalog Damage';

                $message = "{$user->name} reported {$quantity} × {$catalogName} as "
                    .($data['type'] === 'lost' ? 'lost.' : 'damaged.');

                $notifications = app(NotificationService::class);

                $notifications->send(
                    $user,
                    $activityTitle,
                    $message,
                    $data['type'] === 'lost'
                        ? 'salesman_catalog_loss'
                        : 'salesman_catalog_damage',
                    CustomerCatalogDamage::class,
                    $record->id
                );

                $notifications->notifyDirectors(
                    $activityTitle,
                    $message,
                    $data['type'] === 'lost'
                        ? 'salesman_catalog_loss'
                        : 'salesman_catalog_damage',
                    CustomerCatalogDamage::class,
                    $record->id
                );

                return $record;
            });
        } catch (Throwable $exception) {
            if ($imagePath) {
                Storage::disk('public')->delete($imagePath);
            }

            throw $exception;
        }
    }
}
