<?php

namespace App\Support;

use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;

class RolesBootstrap
{
    /**
     * Ensure the permission catalog and system roles exist (safe for tests).
     */
    public static function ensureSeeded(): void
    {
        $permissionsNeedSync = self::permissionsNeedSync();
        $rolesMissing = ! Role::query()->exists();

        if (! $permissionsNeedSync && ! $rolesMissing) {
            return;
        }

        if ($permissionsNeedSync) {
            (new PermissionSeeder)->run();
        }

        if ($rolesMissing) {
            (new RoleSeeder)->run();
        }
    }

    private static function permissionsNeedSync(): bool
    {
        if (! Permission::query()->exists()) {
            return true;
        }

        foreach (config('permissions.modules', []) as $module => $meta) {
            foreach ($meta['actions'] ?? ['view'] as $action) {
                if (! Permission::query()->where('slug', "{$module}.{$action}")->exists()) {
                    return true;
                }
            }
        }

        return false;
    }
}
