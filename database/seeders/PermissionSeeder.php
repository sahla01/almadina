<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        $modules = config('permissions.modules', []);
        $sort = 0;

        foreach ($modules as $module => $meta) {
            $label = $meta['label'] ?? Str::title(str_replace(['.', '_'], ' ', $module));
            $actions = $meta['actions'] ?? ['view'];

            foreach ($actions as $action) {
                $sort++;
                $slug = "{$module}.{$action}";
                $name = match ($action) {
                    'view' => "View {$label}",
                    'create' => "Create {$label}",
                    'update' => "Edit {$label}",
                    'delete' => "Delete {$label}",
                    default => ucfirst($action).' '.$label,
                };

                Permission::query()->updateOrCreate(
                    ['slug' => $slug],
                    [
                        'module' => $module,
                        'action' => $action,
                        'name' => $name,
                        'sort_order' => $sort,
                    ]
                );
            }
        }
    }
}
