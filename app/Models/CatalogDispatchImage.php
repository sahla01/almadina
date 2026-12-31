<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CatalogDispatchImage extends Model
{
    protected $fillable = [
        'catalog_dispatch_id',
        'uploaded_by',
        'file_path',
        'file_type',
    ];

    public function dispatch()
    {
        return $this->belongsTo(CatalogDispatch::class,'catalog_dispatch_id');
    }
}
