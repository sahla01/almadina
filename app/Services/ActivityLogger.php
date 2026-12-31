<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserActivityLog;
use App\Support\UserAgentParser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class ActivityLogger
{
    /**
     * @param  array<string, mixed>|null  $properties
     */
    public function log(
        string $event,
        ?string $description = null,
        ?string $logName = null,
        ?User $user = null,
        ?Model $subject = null,
        ?array $properties = null,
        string $status = 'success',
        ?string $errorMessage = null,
        ?string $batchUuid = null,
        ?string $source = null,
        ?Request $request = null,
    ): ?UserActivityLog {
        if (! config('activity_log.enabled', true)) {
            return null;
        }

        $request ??= request();
        $user ??= Auth::user();
        $parsed = UserAgentParser::parse($request?->userAgent());

        $attributes = [
            'log_name' => $logName ?? 'default',
            'event' => $event,
            'description' => $this->truncate($description, (int) config('activity_log.max_description_length', 1000)),
            'user_id' => $user?->id,
            'impersonator_id' => null,
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject?->getKey(),
            'properties' => $properties !== null ? $this->scrubProperties($properties) : null,
            'batch_uuid' => $batchUuid,
            'country_id' => $user?->country_id,
            'branch_id' => $user?->branch_id,
            'source' => $source ?? $this->detectSource($request),
            'device_type' => $parsed['device_type'],
            'platform' => $parsed['platform'],
            'ip_address' => $request?->ip(),
            'user_agent' => $this->truncate($request?->userAgent(), (int) config('activity_log.max_user_agent_length', 1000)),
            'session_id' => $this->resolveSessionId($request),
            'url' => $this->truncate($request?->fullUrl(), (int) config('activity_log.max_url_length', 500)),
            'route_name' => $request?->route()?->getName(),
            'http_method' => $request?->method(),
            'status' => $status,
            'error_message' => $this->truncate($errorMessage, (int) config('activity_log.max_error_message_length', 2000)),
        ];

        $write = function () use ($attributes): UserActivityLog {
            return UserActivityLog::query()->create($attributes);
        };

        $shouldDefer = config('activity_log.defer', true)
            && ! app()->runningInConsole()
            && ! app()->runningUnitTests();

        if ($shouldDefer) {
            defer(function () use ($write): void {
                try {
                    $write();
                } catch (Throwable $e) {
                    report($e);
                }
            });

            return null;
        }

        try {
            return $write();
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * Log a completed HTTP request (used by automatic middleware).
     */
    public function logRequest(Request $request, Response $response): void
    {
        if (! config('activity_log.enabled', true) || ! config('activity_log.auto_log', true)) {
            return;
        }

        $methods = config('activity_log.auto_log_methods', ['POST', 'PUT', 'PATCH', 'DELETE']);
        if (! in_array(strtoupper($request->method()), $methods, true)) {
            return;
        }

        if ($this->shouldSkipRequest($request)) {
            return;
        }

        $user = $request->user() ?? Auth::user();
        $statusCode = $response->getStatusCode();

        // Skip pure validation noise and CSRF mismatches.
        if (in_array($statusCode, [419, 422], true)) {
            return;
        }

        [$logName, $event] = $this->resolveLogNameAndEvent($request);
        $status = $statusCode >= 200 && $statusCode < 400 ? 'success' : 'failed';

        $description = $this->buildRequestDescription($request, $event, $statusCode);
        $properties = [
            'status_code' => $statusCode,
            'input' => $this->scrubProperties($request->except(array_merge(
                ['_token', '_method'],
                config('activity_log.sensitive_keys', [])
            ))),
        ];

        $errorMessage = $status === 'failed'
            ? 'HTTP '.$statusCode
            : null;

        $this->log(
            event: $event,
            description: $description,
            logName: $logName,
            user: $user instanceof User ? $user : null,
            properties: $properties,
            status: $status,
            errorMessage: $errorMessage,
            source: $this->detectSource($request),
            request: $request,
        );
    }

    public function beginBatch(?string $uuid = null): string
    {
        return $uuid ?? (string) Str::uuid();
    }

    public function detectSource(?Request $request = null): string
    {
        $request ??= request();

        if (! $request) {
            return 'system';
        }

        if ($request->is('api/*') || $request->is('api') || str_starts_with($request->path(), 'api/')) {
            return 'api';
        }

        if ($request->expectsJson() && ! $request->hasSession()) {
            return 'api';
        }

        return 'web';
    }

    private function shouldSkipRequest(Request $request): bool
    {
        $routeName = $request->route()?->getName();

        if ($routeName) {
            $exact = config('activity_log.exclude_routes', []);
            if (in_array($routeName, $exact, true)) {
                return true;
            }

            foreach (config('activity_log.exclude_route_prefixes', []) as $prefix) {
                if (str_starts_with($routeName, $prefix)) {
                    return true;
                }
            }
        }

        $path = $request->path();
        foreach (config('activity_log.exclude_paths', []) as $fragment) {
            if ($fragment !== '' && str_contains($path, $fragment)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function resolveLogNameAndEvent(Request $request): array
    {
        $routeName = $request->route()?->getName();
        $method = strtoupper($request->method());

        $defaultEvent = match ($method) {
            'POST' => 'created',
            'PUT', 'PATCH' => 'updated',
            'DELETE' => 'deleted',
            default => strtolower($method),
        };

        if (! $routeName) {
            return ['http', $defaultEvent];
        }

        $parts = explode('.', $routeName);
        $action = end($parts) ?: $defaultEvent;
        $module = str_replace('-', '_', $parts[0] ?? 'app');

        $event = match ($action) {
            'store' => 'created',
            'update' => 'updated',
            'destroy' => 'deleted',
            'toggle' => 'toggled',
            'login' => 'login',
            'logout' => 'logout',
            default => $action !== $module ? $action : $defaultEvent,
        };

        // Named login route: login.store
        if ($routeName === 'login.store' || $routeName === 'login') {
            return ['auth', 'login'];
        }

        if (str_contains($routeName, 'logout')) {
            return ['auth', 'logout'];
        }

        return [$module, $event];
    }

    private function buildRequestDescription(Request $request, string $event, int $statusCode): string
    {
        $routeName = $request->route()?->getName() ?? $request->path();
        $label = Str::of($event)->replace('_', ' ')->headline();

        return sprintf(
            '%s via %s (%s) [%d]',
            $label,
            $routeName,
            $request->method(),
            $statusCode
        );
    }

    private function resolveSessionId(?Request $request): ?string
    {
        if (! $request || ! $request->hasSession()) {
            return null;
        }

        try {
            return $request->session()->getId();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $properties
     * @return array<string, mixed>
     */
    public function scrubProperties(array $properties, int $depth = 0): array
    {
        $maxDepth = (int) config('activity_log.max_properties_depth', 3);
        $maxKeys = (int) config('activity_log.max_properties_keys', 40);
        $sensitive = array_map('mb_strtolower', config('activity_log.sensitive_keys', []));

        if ($depth >= $maxDepth) {
            return ['_truncated' => true];
        }

        $result = [];
        $count = 0;

        foreach ($properties as $key => $value) {
            if ($count >= $maxKeys) {
                $result['_truncated_keys'] = true;
                break;
            }

            $keyString = is_string($key) ? $key : (string) $key;
            if (in_array(mb_strtolower($keyString), $sensitive, true)) {
                $result[$keyString] = '[redacted]';
                $count++;

                continue;
            }

            if (is_array($value)) {
                $result[$keyString] = $this->scrubProperties($value, $depth + 1);
            } elseif (is_bool($value) || is_int($value) || is_float($value) || is_null($value)) {
                $result[$keyString] = $value;
            } elseif (is_string($value)) {
                $result[$keyString] = Str::limit($value, 500, '…');
            } elseif (is_object($value)) {
                $result[$keyString] = method_exists($value, '__toString')
                    ? Str::limit((string) $value, 200, '…')
                    : class_basename($value);
            } else {
                $result[$keyString] = '[unsupported]';
            }

            $count++;
        }

        return $result;
    }

    private function truncate(?string $value, int $max): ?string
    {
        if ($value === null) {
            return null;
        }

        return Str::limit($value, $max, '');
    }
}
