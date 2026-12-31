<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use App\Support\DashboardWidgets;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'role_id',
        'country_id',
        'branch_id',
        'phone',
        'avatar_path',
        'is_active',
        'last_login_at',
        'fcm_token',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @var list<string>
     */
    protected $appends = ['avatar_url'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',

        ];
    }

    protected function avatarUrl(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->avatar_path ? Storage::disk('public')->url($this->avatar_path) : null,
        );
    }

    public function roleRelation(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class)->withTimestamps();
    }

    /**
     * Branch IDs this user is assigned to (pivot + legacy branch_id fallback).
     *
     * @return list<int>
     */
    public function assignedBranchIds(): array
    {
        if ($this->relationLoaded('branches')) {
            $ids = $this->branches->pluck('id')->map(fn ($id) => (int) $id)->all();
        } else {
            $ids = $this->branches()->pluck('branches.id')->map(fn ($id) => (int) $id)->all();
        }

        if ($ids === [] && $this->branch_id) {
            return [(int) $this->branch_id];
        }

        return array_values(array_unique($ids));
    }

    public function salesman(): HasOne
    {
        return $this->hasOne(Salesman::class);
    }

    public function registeredCustomers(): HasMany
    {
        return $this->hasMany(Customer::class, 'registered_by');
    }

    public function createdCatalogStocks(): HasMany
    {
        return $this->hasMany(CatalogStock::class, 'created_by');
    }

    public function createdCatalogBatches(): HasMany
    {
        return $this->hasMany(CatalogBatch::class, 'created_by');
    }

    public function performedStockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'performed_by');
    }

    public function catalogAllocations(): HasMany
    {
        return $this->hasMany(CatalogAllocation::class, 'allocated_by');
    }

    public function uploadedVisitImages(): HasMany
    {
        return $this->hasMany(VisitImage::class, 'uploaded_by');
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(UserActivityLog::class);
    }

    public function impersonatedActivityLogs(): HasMany
    {
        return $this->hasMany(UserActivityLog::class, 'impersonator_id');
    }

    public function isSuperAdmin(): bool
    {
        if ($this->relationLoaded('roleRelation') && $this->roleRelation) {
            return $this->roleRelation->isSuperAdmin();
        }

        return $this->role === 'Super Admin';
    }

    public function isAdmin(): bool
    {
        return $this->role === 'Admin';
    }

    public function isDirector(): bool
    {
        return $this->role === 'Director';
    }

    /**
     * Only Super Admin may access all branches. Every other role is limited to assigned branches.
     */
    public function isBranchRestricted(): bool
    {
        return ! $this->isSuperAdmin();
    }

    public function hasPermission(string $slug): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        $role = $this->relationLoaded('roleRelation')
            ? $this->roleRelation
            : $this->roleRelation()->first();

        if (! $role || ! $role->is_active) {
            return false;
        }

        if ($role->isSuperAdmin()) {
            return true;
        }

        return in_array($slug, $role->permissionSlugs(), true);
    }

    /**
     * @return list<string>
     */
    public function permissionSlugs(): array
    {
        if ($this->isSuperAdmin()) {
            return ['*'];
        }

        $role = $this->relationLoaded('roleRelation')
            ? $this->roleRelation
            : $this->roleRelation()->first();

        if (! $role || ! $role->is_active) {
            return [];
        }

        return $role->permissionSlugs();
    }

    /**
     * @return list<string>
     */
    public function dashboardWidgets(): array
    {
        $allWidgets = DashboardWidgets::allowed();

        $role = $this->relationLoaded('roleRelation')
            ? $this->roleRelation
            : $this->roleRelation()->first();

        if (! $role && filled($this->role)) {
            $role = Role::query()->where('name', $this->role)->first();
        }

        $widgets = DashboardWidgets::normalize(
            is_array($role?->dashboard_widgets) ? $role->dashboard_widgets : null
        );

        if ($role !== null) {
            return $widgets;
        }

        if ($this->isSuperAdmin()) {
            return $allWidgets;
        }

        return $widgets;
    }

    public function notifications()
    {
        return $this->hasMany(Notification::class);
    }
}
