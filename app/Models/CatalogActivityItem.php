<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class CatalogActivityItem extends Model
{
    protected $fillable = [
        'catalog_activity_id',
        'catalog_id',
        'catalog_allocation_id',
        'activity_type',
        'quantity',
        'images',
        'notes',
        'recordable_type',
        'recordable_id',
    ];

    protected $casts = [
        'catalog_id' => 'integer',
        'catalog_allocation_id' => 'integer',
        'quantity' => 'integer',
        'images' => 'array',
    ];

    public function activity(): BelongsTo
    {
        return $this->belongsTo(CatalogActivity::class, 'catalog_activity_id');
    }

    public function catalog(): BelongsTo
    {
        return $this->belongsTo(Catalog::class);
    }

    public function recordable(): MorphTo
    {
        return $this->morphTo();
    }
}
