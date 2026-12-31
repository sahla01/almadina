<?php

namespace App\Support;

class DashboardWidgets
{
    /**
     * @return list<string>
     */
    public static function allowed(): array
    {
        return array_keys(config('permissions.dashboard_widgets', []));
    }

    /**
     * @param  list<string>|null  $widgets
     * @return list<string>
     */
    public static function normalize(?array $widgets): array
    {
        $allowed = self::allowed();

        if ($allowed === []) {
            return [];
        }

        $normalized = array_values(array_intersect($widgets ?? [], $allowed));

        return $normalized === [] ? [$allowed[0]] : $normalized;
    }
}
