<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Container extends Model
{
    protected $fillable = [
        'container_no',
        'ETC_date',
        'status',
        'is_active',
        'note',
        'loading_date',
        'branch',
        'arrived_at',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'ETC_date' => 'date',
            'arrived_at' => 'datetime',
            'loading_date' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ContainerItem::class);
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function country()
    {
        return $this->belongsTo(Country::class, 'branch', 'id');
    }

    public function attachments()
    {
        return $this->hasMany(ContainerAttachment::class);
    }

    public function branchDetails(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch', 'id');
    }
}
