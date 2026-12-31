<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasPermission
{
    /**
     * Routes that never require a permission check (still need auth).
     *
     * @var list<string>
     */
    private array $exempt = [
        'logout',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            abort(401);
        }

        $routeName = $request->route()?->getName();

        if (! $routeName || in_array($routeName, $this->exempt, true)) {
            return $next($request);
        }

        if ($user->isSuperAdmin()) {
            return $next($request);
        }

        $map = config('permissions.routes', []);
        $permission = $map[$routeName] ?? null;

        if ($permission === null) {
            // Unmapped authenticated routes: allow (e.g. future pages) but Super Admin-only for safety is too strict for logout etc.
            // Prefer allowing only when not in map and method is safe; deny unmapped mutating routes.
            if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
                return $next($request);
            }

            abort(403, 'You do not have permission to perform this action.');
        }

        if (! $user->hasPermission($permission)) {
            if ($request->expectsJson()) {
                abort(403, 'You do not have permission to perform this action.');
            }

            abort(403, 'You do not have permission to access this page.');
        }

        return $next($request);
    }
}
