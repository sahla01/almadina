<?php

namespace App\Http\Middleware;

use App\Services\ActivityLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class LogUserActivity
{
    public function __construct(
        private ActivityLogger $activityLogger,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    /**
     * Persist activity after the response is ready (does not delay the client when defer is on).
     */
    public function terminate(Request $request, Response $response): void
    {
        try {
            $this->activityLogger->logRequest($request, $response);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
