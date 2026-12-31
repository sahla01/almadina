<?php

namespace App\Models;

use Database\Factories\RoleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class Role extends Model
{
    /** @use HasFactory<RoleFactory> */
    use HasFactory;

    public const SUPER_ADMIN_SLUG = 'super-admin';

    public const SALESMEN_SLUG = 'salesmen';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'slug',
        'description',
        'is_system',
        'is_active',
        'dashboard_widgets',
    ];

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
            'is_active' => 'boolean',
            'dashboard_widgets' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Role $role): void {
            if (blank($role->slug) && filled($role->name)) {
                $role->slug = Str::slug($role->name);
            }
        });

        static::saved(function (Role $role): void {
            Cache::forget(self::permissionCacheKey($role->id));
        });

        static::deleted(function (Role $role): void {
            Cache::forget(self::permissionCacheKey($role->id));
        });
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class)->withTimestamps();
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function isSuperAdmin(): bool
    {
        return $this->slug === self::SUPER_ADMIN_SLUG || $this->name === 'Super Admin';
    }

    public function isSalesmen(): bool
    {
        return $this->slug === self::SALESMEN_SLUG || $this->name === 'SalesMen';
    }

    /**
     * @return list<string>
     */
    public function permissionSlugs(): array
    {
        return Cache::remember(
            self::permissionCacheKey($this->id),
            now()->addHour(),
            fn (): array => $this->permissions()->pluck('slug')->all()
        );
    }

    public function clearPermissionCache(): void
    {
        Cache::forget(self::permissionCacheKey($this->id));
    }

    public static function permissionCacheKey(int $roleId): string
    {
        return "role.{$roleId}.permission_slugs";
    }

    /**
     * Roles assignable from the Users admin page.
     *
     * @return list<string>
     */
    public static function assignableRoleNames(): array
    {
        return static::query()
            ->where('is_active', true)
            ->where('slug', '!=', self::SUPER_ADMIN_SLUG)
            ->where('slug', '!=', self::SALESMEN_SLUG)
            ->orderBy('name')
            ->pluck('name')
            ->all();
    }
}
