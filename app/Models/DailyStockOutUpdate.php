<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DailyStockOutUpdate extends Model
{
    protected $fillable = [
        'branch_id',
        'catalog_id',
        'update_date',
        'out_of_stock_codes',
        'notes',
        'created_by',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'update_date' => 'date',
            'out_of_stock_codes' => 'array',
            'published_at' => 'datetime',
        ];
    }

    public function catalog(): BelongsTo
    {
        return $this->belongsTo(Catalog::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
