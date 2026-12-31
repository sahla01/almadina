<?php

namespace App\Models;

use Database\Factories\VisitImageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VisitImage extends Model
{
    /** @use HasFactory<VisitImageFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'visit_id',
        'invoice_id',
        'uploaded_by',
        'file_path',
        'file_type',
        'image_type',
        'description',
    ];

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
