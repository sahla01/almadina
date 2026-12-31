<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\DashboardWidgets;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $allWidgets = DashboardWidgets::allowed();
        $allPermissionIds = Permission::query()->pluck('id', 'slug');

        $definitions = [
            [
                'name' => 'Super Admin',
                'slug' => Role::SUPER_ADMIN_SLUG,
                'description' => 'Full system access with unrestricted permissions.',
                'is_system' => true,
                'dashboard_widgets' => $allWidgets,
                'permissions' => $allPermissionIds->keys()->all(),
            ],
            [
                'name' => 'Admin',
                'slug' => 'admin',
                'description' => 'Organization administrators with full web panel access.',
                'is_system' => true,
                'dashboard_widgets' => $allWidgets,
                'permissions' => $allPermissionIds->keys()->all(),
            ],
            [
                'name' => 'Manager',
                'slug' => 'manager',
                'description' => 'Branch managers focused on field operations and performance.',
                'is_system' => true,
                'dashboard_widgets' => ['visits_trend', 'recent_visits', 'recent_dispatches', 'top_salesmen', 'regions', 'activity'],
                'permissions' => $this->slugsMatching($allPermissionIds->keys()->all(), [
                    'dashboard.',
                    'visits.',
                    'customers.',
                    'salesmen.',
                    'reports.',
                    'routes.',
                    'customer_groups.',
                    'activity_logs.',
                ]),
            ],
            [
                'name' => 'Warehouse',
                'slug' => 'warehouse',
                'description' => 'Warehouse staff managing catalogs, stock, and allocations.',
                'is_system' => true,
                'dashboard_widgets' => ['activity'],
                'permissions' => $this->slugsMatching($allPermissionIds->keys()->all(), [
                    'dashboard.',
                    'catalogs.',
                    'catalog_stocks.',
                    'stock_movements.',
                    'catalog_allocations.',
                    'catalog_stock_transfers.',
                    'containers.',
                    'daily_stock_out.',
                    'catalog_categories.',
                    'reports.catalog_performance.',
                    'reports.stock_transfer.',
                    'reports.catalog_stock.',
                    'reports.customer_catalog_damage.',
                    'reports.customer_catalog_returns.',
                    'branches.view',
                ]),
            ],
            [
                'name' => 'Director',
                'slug' => 'director',
                'description' => 'Leadership overview with reports and field visibility.',
                'is_system' => true,
                'dashboard_widgets' => ['visits_trend', 'regions', 'top_salesmen', 'customer_map'],
                'permissions' => array_values(array_unique(array_merge(
                    $this->slugsMatching($allPermissionIds->keys()->all(), [
                        'dashboard.',
                        'reports.',
                    ]),
                    [
                        'visits.view',
                        'customers.view',
                        'salesmen.view',
                        'catalogs.view',
                        'catalog_stocks.view',
                        'stock_movements.view',
                        'catalog_allocations.view',
                        'catalog_stock_transfers.view',
                        'containers.view',
                        'daily_stock_out.view',
                    ]
                ))),
            ],
            [
                'name' => 'SalesMen',
                'slug' => Role::SALESMEN_SLUG,
                'description' => 'Field salesmen (mobile app). Minimal web access.',
                'is_system' => true,
                'dashboard_widgets' => ['visits_trend'],
                'permissions' => [],
            ],
        ];

        foreach ($definitions as $definition) {
            $permissionSlugs = $definition['permissions'];
            unset($definition['permissions']);

            $role = Role::query()->updateOrCreate(
                ['slug' => $definition['slug']],
                $definition
            );

            $ids = $allPermissionIds
                ->only($permissionSlugs)
                ->values()
                ->all();

            $role->permissions()->sync($ids);
            $role->clearPermissionCache();
        }

        $this->backfillUserRoleIds();
    }

    /**
     * @param  list<string>  $all
     * @param  list<string>  $prefixes
     * @return list<string>
     */
    private function slugsMatching(array $all, array $prefixes): array
    {
        return array_values(array_filter(
            $all,
            function (string $slug) use ($prefixes): bool {
                foreach ($prefixes as $prefix) {
                    if (str_ends_with($prefix, '.') && str_starts_with($slug, $prefix)) {
                        return true;
                    }
                    if ($slug === $prefix) {
                        return true;
                    }
                }

                return false;
            }
        ));
    }

    private function backfillUserRoleIds(): void
    {
        $rolesByName = Role::query()->pluck('id', 'name');

        User::query()
            ->whereNull('role_id')
            ->whereNotNull('role')
            ->orderBy('id')
            ->each(function (User $user) use ($rolesByName): void {
                $roleId = $rolesByName[$user->role] ?? null;
                if ($roleId) {
                    $user->forceFill(['role_id' => $roleId])->saveQuietly();
                }
            });
    }
}
