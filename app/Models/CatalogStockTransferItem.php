<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CatalogStockTransferItem extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'catalog_stock_transfer_id',
        'catalog_id',
        'quantity',
        'destination_catalog_batch_id',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
        ];
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(CatalogStockTransfer::class, 'catalog_stock_transfer_id');
    }

    public function catalog(): BelongsTo
    {
        return $this->belongsTo(Catalog::class);
    }

    public function destinationBatch(): BelongsTo
    {
        return $this->belongsTo(CatalogBatch::class, 'destination_catalog_batch_id');
    }
}
