<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Local Auto-Login (development only)
    |--------------------------------------------------------------------------
    |
    | When enabled, every web request in local/testing is automatically
    | authenticated as the configured synthetic user and tenant. This removes
    | the login screen for local development only.
    |
    | Safety: the middleware also refuses to run unless APP_ENV is local or
    | testing. Never enable this in production, even if the env flag is set.
    |
    */

    'enabled' => filter_var(env('LOCAL_AUTH_BYPASS', false), FILTER_VALIDATE_BOOL),

    'email' => env('LOCAL_AUTH_EMAIL', 'admin@example.invalid'),

    'tenant' => env('LOCAL_AUTH_TENANT', 'Tenant Alpha (Synthetic)'),

];
