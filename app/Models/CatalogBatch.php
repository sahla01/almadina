<?php

namespace App\Models;

use Database\Factories\CatalogBatchFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CatalogBatch extends Model
{
    /** @use HasFactory<CatalogBatchFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'catalog_stock_id',
        'catalog_id',
        'batch_number',
        'branch_id',
        'distribution_date',
        'available_stock',
        'allocated_stock',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'distribution_date' => 'date',
            'available_stock' => 'integer',
            'allocated_stock' => 'integer',
        ];
    }

    public function stock(): BelongsTo
    {
        return $this->belongsTo(CatalogStock::class, 'catalog_stock_id');
    }

    public function catalog(): BelongsTo
    {
        return $this->belongsTo(Catalog::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(CatalogAllocation::class);
    }

    public function dispatches(): HasMany
    {
        return $this->hasMany(CatalogDispatch::class);
    }
}
