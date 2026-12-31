<?php

namespace App\Models;

use Database\Factories\CatalogDispatchFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CatalogDispatch extends Model
{
    /** @use HasFactory<CatalogDispatchFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'visit_id',
        'customer_id',
        'salesman_id',
        'catalog_id',
        'catalog_batch_id',
        'catalog_allocation_id',
        'quantity',
        'dispatched_at',
        'notes',
        'latitude',
        'longitude',
    ];

    public function getCodeAttribute(): string
    {
        return 'D'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'dispatched_at' => 'datetime',
        ];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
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

    public function images()
    {
        return $this->hasMany(CatalogDispatchImage::class);
    }
}
