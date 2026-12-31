<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Notification extends Model
{
    protected $fillable = [
        'user_id',
        'salesman_id',
        'title',
        'message',
        'type',
        'reference_id',
        'reference_type',
        'is_read',
        'read_at',
        'extra_data',
    ];

    protected $casts = [
        'is_read' => 'boolean',
        'read_at' => 'datetime',
        'extra_data' => 'array',
    ];

    protected $appends = [
        'activity_type',
    ];

    public function getActivityTypeAttribute(): string
    {
        return match ($this->type) {
            'salesman_catalog_return' => 'salesman_catalog_return',
            'salesman_catalog_damage' => 'salesman_catalog_damage',
            'salesman_catalog_loss' => 'salesman_catalog_loss',
            'customer_catalog_return' => 'customer_catalog_return',
            'customer_catalog_damaged' => 'customer_catalog_damaged',
            'customer_catalog_lost' => 'customer_catalog_lost',
            'visit', 'visit_completed' => 'visit',
            'dispatch', 'catalog_dispatch' => 'dispatch',
            'customer_created', 'customer_added' => 'customer',
            default => (string) $this->type,
        };
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function salesman()
    {
        return $this->belongsTo(Salesman::class);
    }
}
