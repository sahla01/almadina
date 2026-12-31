<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Activity Logging
    |--------------------------------------------------------------------------
    |
    | Controls automatic HTTP activity capture for the web portal and API.
    | Explicit logs via ActivityLogger always work when enabled is true.
    |
    */

    'enabled' => (bool) env('ACTIVITY_LOG_ENABLED', true),

    /*
    | Automatically log mutating HTTP requests (POST, PUT, PATCH, DELETE).
    */
    'auto_log' => (bool) env('ACTIVITY_LOG_AUTO', true),

    /*
    | HTTP methods that trigger automatic logging.
    */
    'auto_log_methods' => ['POST', 'PUT', 'PATCH', 'DELETE'],

    /*
    | Route names that should never be auto-logged (exact match).
    */
    'exclude_routes' => [
        'login',
        'login.store',
        'logout',
        'activity-logs.index',
        'activity-logs.data',
        'activity-logs.show',
        'activity-logs.destroy',
        'activity-logs.purge',
        'activity-logs.export',
    ],

    /*
    | Route name prefixes excluded from auto-logging.
    */
    'exclude_route_prefixes' => [
        'activity-logs.',
    ],

    /*
    | URI path fragments excluded from auto-logging (substring match).
    */
    'exclude_paths' => [
        'activity-logs',
        'sanctum',
        'oauth',
        'api/login',
        'api/logout',
    ],

    /*
    | Keys stripped from stored request properties (case-insensitive).
    */
    'sensitive_keys' => [
        'password',
        'password_confirmation',
        'current_password',
        'token',
        'access_token',
        'refresh_token',
        'remember',
        'fcm_token',
        'authorization',
        'secret',
        'api_key',
        'client_secret',
    ],

    /*
    | Max characters stored for URL, user agent, and error message.
    */
    'max_url_length' => 500,
    'max_user_agent_length' => 1000,
    'max_error_message_length' => 2000,
    'max_description_length' => 1000,

    /*
    | Maximum depth/size for scrubbed request properties.
    */
    'max_properties_depth' => 3,
    'max_properties_keys' => 40,

    /*
    | Queue logging after the response is sent (recommended).
    | When false, logs are written during the request lifecycle.
    */
    'defer' => (bool) env('ACTIVITY_LOG_DEFER', true),

];
