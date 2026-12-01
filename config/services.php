<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | Credentials for external services. Values come from the environment only.
    |
    */

    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret_key' => env('TURNSTILE_SECRET_KEY'),
        'verify_url' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify',
        // Cloudflare's dummy test keys report hostname "example.com"; set false only for such local trials.
        'check_hostname' => env('TURNSTILE_CHECK_HOSTNAME', true),
    ],

];
