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

    'whatsapp' => [
        'enabled' => env('WHATSAPP_ENABLED', false),
        'version' => env('WHATSAPP_GRAPH_VERSION', 'v27.0'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'token' => env('WHATSAPP_ACCESS_TOKEN'),
        'template' => env('WHATSAPP_TICKET_TEMPLATE', 'amgpro_tiket_acara'),
    ],

    'openai' => [
        'proof_review_enabled' => env('OPENAI_PROOF_REVIEW_ENABLED', false),
        'api_key' => env('OPENAI_API_KEY'),
        'proof_review_model' => env('OPENAI_PROOF_REVIEW_MODEL', 'gpt-5.4-mini-2026-03-17'),
    ],

];
