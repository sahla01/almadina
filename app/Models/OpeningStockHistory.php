<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class OpeningStockHistory extends Model
{
    use HasFactory;

    protected $table = 'opening_stock_histories';

    protected $fillable = [
        'opening_stock_id',
        'customer_id',
        'catalog_id',
        'quantity',
        'updated_by',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'updated_by' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
