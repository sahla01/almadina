<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContainerItem extends Model
{
    protected $fillable = [
        'container_id',
        'catalog_id',
        'colour_codes',
        'rolls',
        'colour_details',
    ];

    protected function casts(): array
    {
        return [
            'colour_codes' => 'array',
            'rolls' => 'integer',
            'colour_details' => 'array',
        ];
    }

    public function container(): BelongsTo
    {
        return $this->belongsTo(Container::class);
    }

    public function catalog(): BelongsTo
    {
        return $this->belongsTo(Catalog::class);
    }
}
