<?php

namespace App\Models;

use Database\Factories\UserActivityLogFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class UserActivityLog extends Model
{
    /** @use HasFactory<UserActivityLogFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    public const SOURCE_WEB = 'web';

    public const SOURCE_API = 'api';

    public const SOURCE_SYSTEM = 'system';

    public const STATUS_SUCCESS = 'success';

    public const STATUS_FAILED = 'failed';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'log_name',
        'event',
        'description',
        'user_id',
        'impersonator_id',
        'subject_type',
        'subject_id',
        'properties',
        'batch_uuid',
        'country_id',
        'branch_id',
        'source',
        'device_type',
        'platform',
        'ip_address',
        'user_agent',
        'session_id',
        'url',
        'route_name',
        'http_method',
        'status',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'properties' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function impersonator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'impersonator_id');
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function scopeForUser(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    public function scopeSource(Builder $query, string $source): Builder
    {
        return $query->where('source', $source);
    }

    public function scopeSuccessful(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_SUCCESS);
    }

    public function scopeFailed(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_FAILED);
    }

    public function scopeBetweenDates(Builder $query, ?string $from, ?string $to): Builder
    {
        return $query
            ->when($from, fn (Builder $q) => $q->whereDate('created_at', '>=', $from))
            ->when($to, fn (Builder $q) => $q->whereDate('created_at', '<=', $to));
    }

    public function subjectLabel(): ?string
    {
        if (! $this->subject_type) {
            return null;
        }

        return class_basename($this->subject_type).($this->subject_id ? ' #'.$this->subject_id : '');
    }
}
