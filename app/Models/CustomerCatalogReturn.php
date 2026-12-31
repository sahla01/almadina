<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class CustomerCatalogReturn extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'customer_id',
        'salesman_id',
        'catalog_id',
        'catalog_batch_id',
        'catalog_allocation_id',
        'quantity',
        'returned_at',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'returned_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function salesman(): BelongsTo
    {
        return $this->belongsTo(Salesman::class)->withTrashed();
    }

    public function catalog(): BelongsTo
    {
        return $this->belongsTo(Catalog::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(CatalogBatch::class, 'catalog_batch_id');
    }

    public function allocation(): BelongsTo
    {
        return $this->belongsTo(CatalogAllocation::class, 'catalog_allocation_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function stockMovements(): MorphMany
    {
        return $this->morphMany(StockMovement::class, 'reference');
    }
}
