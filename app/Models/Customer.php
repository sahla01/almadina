<?php

namespace App\Models;

use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'country_id',
        'branch_id',
        'area_id',
        'salesman_id',
        'last_entry_salesman_id',
        'name',
        'customer_type',
        'shop_name',
        'contact_person',
        'email',
        'phone',
        'vat_number',
        'alternate_phone',
        'address',
        'city',
        'state',
        'postal_code',
        'latitude',
        'longitude',
        'customer_group_id',
        'route_id',
        'status',
        'notes',
        'image',
        'registered_by',
        'updated_by',
    ];

    /**
     * @var list<string>
     */
    protected $appends = ['image_url'];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:8',
            'longitude' => 'decimal:8',
        ];
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function salesman(): BelongsTo
    {
        return $this->belongsTo(Salesman::class);
    }

    public function lastEntrySalesman(): BelongsTo
    {
        return $this->belongsTo(Salesman::class, 'last_entry_salesman_id');
    }

    public function recordSalesmanEntry(?int $salesmanId): void
    {
        if ($salesmanId && (int) $this->last_entry_salesman_id !== (int) $salesmanId) {
            $this->update(['last_entry_salesman_id' => $salesmanId]);
        }
    }

    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by');
    }

    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class);
    }

    public function customerGroup(): BelongsTo
    {
        return $this->belongsTo(CustomerGroup::class);
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(Route::class);
    }

    // Customer.php

    public function dispatches()
    {
        return $this->hasMany(
            CatalogDispatch::class,
            'customer_id',
            'id'
        );
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image ? Storage::disk('public')->url($this->image) : null;
    }

    public function openingStocks()
    {
        return $this->hasMany(OpeningStock::class, 'customer_id');
    }

    /**
     * Scope customer query to those accessible by a salesman (directly assigned or in assigned areas).
     */
    public function scopeAccessibleBySalesman(Builder $query, Salesman $salesman): Builder
    {
        $assignedAreaIds = $salesman->areas()->pluck('areas.id')->map(fn ($id) => (int) $id)->all();

        if ($assignedAreaIds !== []) {
            return $query->where(function (Builder $q) use ($salesman, $assignedAreaIds): void {
                $q->whereIn('area_id', $assignedAreaIds)
                    ->orWhere('salesman_id', $salesman->id);
            });
        }

        return $query->where('salesman_id', $salesman->id);
    }

    /**
     * Check if this customer is accessible by a given salesman.
     */
    public function isAccessibleBySalesman(Salesman $salesman): bool
    {
        if ((int) $this->salesman_id === (int) $salesman->id) {
            return true;
        }

        if ($this->area_id !== null) {
            if ($salesman->relationLoaded('areas')) {
                return $salesman->areas->contains('id', (int) $this->area_id);
            }

            return $salesman->areas()->where('areas.id', (int) $this->area_id)->exists();
        }

        return false;
    }
}
