<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CatalogActivity extends Model
{
    protected $fillable = [
        'code',
        'salesman_id',
        'customer_id',
        'source',
        'activity_at',
    ];

    protected $casts = [
        'salesman_id' => 'integer',
        'customer_id' => 'integer',
        'activity_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::created(function (self $activity): void {
            if (! $activity->code) {
                $activity->forceFill([
                    'code' => sprintf('CACT-%05d', $activity->id),
                ])->saveQuietly();
            }
        });
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function salesman(): BelongsTo
    {
        return $this->belongsTo(Salesman::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(CatalogActivityItem::class);
    }
}
