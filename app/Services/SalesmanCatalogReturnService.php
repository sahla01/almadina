<?php

namespace App\Services;

use App\Models\CatalogAllocation;
use App\Models\CatalogBatch;
use App\Models\SalesmanCatalogReturn;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class SalesmanCatalogReturnService
{
    public function returnToGodown(array $data): SalesmanCatalogReturn
    {
        return DB::transaction(function () use ($data) {

            $user = auth('api')->user();

            if (! $user?->salesman) {
                throw new HttpException(
                    403,
                    'This account is not registered as a salesman.'
                );
            }

            $salesman = $user->salesman;

            $allocation = CatalogAllocation::query()
                ->whereKey($data['catalog_allocation_id'])
                ->where('salesman_id', $salesman->id)
                ->where('catalog_id', $data['catalog_id'])
                ->where('status', 'active')
                ->lockForUpdate()
                ->firstOrFail();

            $quantity = (int) $data['quantity'];

            $available = max(
                0,
                (int) $allocation->quantity
                - (int) $allocation->returned_quantity
                - (int) $allocation->consumed_quantity
                - (int) $allocation->damaged_quantity
            );

            if ($quantity <= 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'Quantity must be greater than zero.',
                ]);
            }

            if ($quantity > $available) {
                throw ValidationException::withMessages([
                    'quantity' => "Insufficient salesman stock. Available: {$available}.",
                ]);
            }

            /*
             * Salesman -> Godown
             *
             * returned_quantity means stock permanently
             * returned from salesman to godown.
             */
            $allocation->increment(
                'returned_quantity',
                $quantity
            );

            $batch = CatalogBatch::query()
                ->whereKey($allocation->catalog_batch_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($allocation->source_type === 'opening_return') {
                if ((int) $batch->available_stock < (int) $allocation->quantity) {
                    $batch->available_stock = (int) $allocation->quantity;
                }
                if ((int) $batch->allocated_stock < $quantity) {
                    $batch->allocated_stock = $quantity;
                }
                $batch->save();
            }

            if ((int) $batch->allocated_stock < $quantity) {
                throw ValidationException::withMessages([
                    'quantity' => 'The catalog batch does not contain enough allocated stock to receive this return.',
                ]);
            }

            $batch->decrement('allocated_stock', $quantity);

            $return = SalesmanCatalogReturn::create([
                'code' => $this->nextCode(),
                'salesman_id' => $salesman->id,
                'catalog_id' => $allocation->catalog_id,
                'catalog_batch_id' => $allocation->catalog_batch_id,
                'catalog_allocation_id' => $allocation->id,
                'quantity' => $quantity,
                'returned_at' => now(),
                'notes' => $data['notes'] ?? null,
                'created_by' => $user->id,
            ]);

            /*
             * Godown stock IN (return from salesman)
             */
            StockMovement::create([
                'catalog_id' => $allocation->catalog_id,
                'catalog_batch_id' => $batch->id,
                'salesman_id' => $salesman->id,
                'movement_type' => 'return',
                'quantity' => $quantity,
                'reference_type' => SalesmanCatalogReturn::class,
                'reference_id' => $return->id,
                'notes' => 'Catalog returned from salesman to godown',
                'performed_by' => $user->id,
            ]);

            $catalogName = $return->catalog()->value('name')
                ?? 'Catalog #'.$allocation->catalog_id;

            $message = "{$user->name} returned {$quantity} × {$catalogName} to the godown.";

            $notifications = app(NotificationService::class);

            $notifications->send(
                $user,
                'Salesman Catalog Return',
                $message,
                'salesman_catalog_return',
                SalesmanCatalogReturn::class,
                $return->id
            );

            $notifications->notifyDirectors(
                'Salesman Catalog Return',
                $message,
                'salesman_catalog_return',
                SalesmanCatalogReturn::class,
                $return->id
            );

            return $return;
        });
    }

    private function nextCode(): string
    {
        $max = SalesmanCatalogReturn::query()
            ->where('code', 'like', 'SRET-%')
            ->pluck('code')
            ->map(function (string $code) {
                return (int) substr($code, 5);
            })
            ->max();

        return 'SRET-'.str_pad(
            (string) (($max ?? 0) + 1),
            5,
            '0',
            STR_PAD_LEFT
        );
    }
}
