<?php

namespace App\Models;

use Database\Factories\CatalogFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Catalog extends Model
{
    /** @use HasFactory<CatalogFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'catalog_category_id',
        'name',
        'code',
        'description',
        'version',
        'status',
        'image_path',
        'total_colour_count',
        'colour_code_type',
        'priority',
    ];

    protected function casts(): array
    {
        return [
            'priority' => 'boolean',
        ];
    }

    /**
     * @var list<string>
     */
    protected $appends = ['image_url', 'is_pdf'];

    protected function imageUrl(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->image_path ? Storage::disk('public')->url($this->image_path) : null,
        );
    }

    protected function isPdf(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->image_path !== null
                && str_ends_with(strtolower($this->image_path), '.pdf'),
        );
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(CatalogCategory::class, 'catalog_category_id');
    }

    public function batches(): HasMany
    {
        return $this->hasMany(CatalogBatch::class);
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

    public function stockTransferItems(): HasMany
    {
        return $this->hasMany(CatalogStockTransferItem::class);
    }

    public function colours(): HasMany
    {
        return $this->hasMany(CatalogColour::class)
            ->orderBy('id');
    }

    /**
     * @return list<int|string>
     */
    public function colourCodes(): array
    {
        if ($this->colour_code_type === 'alphanumeric') {
            return $this->colours
                ->pluck('colour_code')
                ->all();
        }

        $totalColourCount = (int) $this->total_colour_count;

        return $totalColourCount > 0 ? range(1, $totalColourCount) : [];
    }
}
