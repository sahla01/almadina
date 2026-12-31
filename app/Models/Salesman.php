<?php

namespace App\Models;

use Database\Factories\SalesmanFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Salesman extends Model
{
    /** @use HasFactory<SalesmanFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'employee_code',
        'country_id',
        'branch_id',
        'hire_date',
        'target_customers',
        'target_catalogs',
        'target_visits',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'hire_date' => 'date',
            'target_customers' => 'integer',
            'target_catalogs' => 'integer',
            'target_visits' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function areas(): BelongsToMany
    {
        return $this->belongsToMany(Area::class, 'area_salesman')->withTimestamps();
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(CatalogAllocation::class);
    }

    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class);
    }

    public function dispatches(): HasMany
    {
        return $this->hasMany(CatalogDispatch::class);
    }

    /**
     * @return HasMany<SalesmanWeeklyRoute, $this>
     */
    public function weeklyRoutes(): HasMany
    {
        return $this->hasMany(SalesmanWeeklyRoute::class)->orderBy('day_of_week');
    }

    public function notifications()
    {
        return $this->hasMany(Notification::class);
    }
}
