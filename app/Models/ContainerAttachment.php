<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ContainerAttachment extends Model
{
    use SoftDeletes;
    protected $fillable = [
        'container_id',
        'file_path',
        'original_name',
        'file_type',
        'description',
        'uploaded_by_type',
    ];

    public function container()
    {
        return $this->belongsTo(Container::class);
    }
}
