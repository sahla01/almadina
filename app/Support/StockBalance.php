<?php

namespace App\Support;

use App\Models\CatalogBatch;
use App\Models\StockMovement;

final class StockBalance
{
    public static function available(CatalogBatch $batch): int
    {
        $movements = $batch->relationLoaded('stockMovements')
            ? $batch->stockMovements->sortBy(fn (StockMovement $movement) => [$movement->created_at?->timestamp ?? 0, $movement->id])
            : $batch->stockMovements()->orderBy('created_at')->orderBy('id')->get();

        if ($movements->isEmpty() || ! $movements->contains(fn (StockMovement $movement) => in_array($movement->movement_type, ['outgoing', 'damage'], true))) {
            return (int) $batch->available_stock;
        }

        $balance = 0;
        foreach ($movements as $movement) {
            $balance += in_array($movement->movement_type, ['incoming', 'return'], true)
                ? (int) $movement->quantity
                : -(int) $movement->quantity;
        }

        return max(0, $balance);
    }
}
