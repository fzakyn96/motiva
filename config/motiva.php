<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication
    |--------------------------------------------------------------------------
    */

    'auth' => [
        // 'local' (standalone MOTIVA login) | 'digio' (SSO via DIGIO Redis session)
        'driver' => env('MOTIVA_AUTH_DRIVER', 'local'),
        // Optional: allow fallback to local login when DIGIO cookie is absent
        'digio_fallback_login' => (bool) env('MOTIVA_DIGIO_FALLBACK_LOGIN', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Iframe Embedding (DIGIO Portal)
    |--------------------------------------------------------------------------
    */

    'iframe' => [
        'enabled' => (bool) env('MOTIVA_IFRAME_ENABLED', false),
        'allowed_origins' => env('MOTIVA_IFRAME_ALLOWED_ORIGINS', 'https://digio.pgn.co.id'),
    ],

    /*
    |--------------------------------------------------------------------------
    | DIGIO
    |--------------------------------------------------------------------------
    */

    'digio' => [
        'portal_url' => env('DIGIO_PORTAL_URL', 'https://digio.pgn.co.id'),

        'session' => [
            'cookie' => env('DIGIO_SESSION_COOKIE', 'digio_sessionID'),
            'prefix' => env('DIGIO_SESSION_PREFIX', 'digio:sessions'),
            'exp_minutes' => (int) env('DIGIO_SESSION_EXP_MIN', 120),
            'format' => env('DIGIO_SESSION_FORMAT', 'auto'),
        ],

        'redis' => [
            'host' => env('DIGIO_REDIS_HOST'),
            'port' => env('DIGIO_REDIS_PORT', 6379),
            'username' => env('DIGIO_REDIS_USERNAME'),
            'password' => env('DIGIO_REDIS_PASSWORD'),
        ],
    ],

];
