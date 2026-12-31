<?php

namespace App\Models;

use Database\Factories\CatalogAllocationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CatalogAllocation extends Model
{
    /** @use HasFactory<CatalogAllocationFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'catalog_id',
        'catalog_batch_id',
        'source_type',
        'salesman_id',
        'quantity',
        'returned_quantity',
        'consumed_quantity',
        'damaged_quantity',
        'status',
        'notes',
        'allocated_by',
        'allocated_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'returned_quantity' => 'integer',
            'consumed_quantity' => 'integer',
            'damaged_quantity' => 'integer',
            'allocated_at' => 'datetime',
        ];
    }

    public function catalog(): BelongsTo
    {
        return $this->belongsTo(Catalog::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(CatalogBatch::class, 'catalog_batch_id');
    }

    public function salesman(): BelongsTo
    {
        return $this->belongsTo(Salesman::class)->withTrashed();
    }

    public function allocator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'allocated_by');
    }

    public function dispatches(): HasMany
    {
        return $this->hasMany(CatalogDispatch::class);
    }

    public function catalogBatch()
    {
        return $this->belongsTo(CatalogBatch::class, 'catalog_batch_id');
    }
}
