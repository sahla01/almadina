<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureDirectorCountryAccess
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('api');

        if (! $user?->isDirector()) {
            abort(403, 'This endpoint is only available to directors.');
        }

        // country_id = null is the web UI's "All countries" assignment.
        $request->attributes->set('director_country_id', $user->country_id ? (int) $user->country_id : null);

        return $next($request);
    }
}
