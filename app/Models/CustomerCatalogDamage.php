<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class CustomerCatalogDamage extends Model
{
    use HasFactory;

    protected $appends = ['image_url'];

    protected $fillable = [
        'code',
        'customer_id',
        'salesman_id',
        'catalog_id',
        'catalog_batch_id',
        'catalog_allocation_id',
        'image_path',
        'type',
        'quantity',
        'status',
        'reported_at',
        'handed_over_at',
        'handed_over_to',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'reported_at' => 'datetime',
            'handed_over_at' => 'datetime',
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

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handed_over_to');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image_path
            ? Storage::disk('public')->url($this->image_path)
            : null;
    }
}
