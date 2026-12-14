<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'xero' => [
        'mode' => env('XERO_MODE', 'live'),
        'client_id' => env('XERO_CLIENT_ID'),
        'client_secret' => env('XERO_CLIENT_SECRET'),
        'redirect_uri' => env('XERO_REDIRECT_URI'),
        'scopes' => env('XERO_SCOPES', 'offline_access accounting.invoices accounting.payments accounting.contacts accounting.settings.read'),
        // Code of the Xero bank account that payments recorded from the CRM are paid into (e.g. 090).
        'payment_account_code' => env('XERO_PAYMENT_ACCOUNT_CODE'),
        // Webhook signing key from the Xero developer portal (App > Webhooks).
        'webhook_key' => env('XERO_WEBHOOK_KEY'),
    ],

    // Converts Word / RTF / ODT / TIFF files to PDF so the AI sees letterheads and layout.
    // Login values live only in .env: never put real values here as defaults.
    'gotenberg' => [
        'url' => env('GOTENBERG_URL'),
        'username' => env('GOTENBERG_AUTH_USER'),
        'password' => env('GOTENBERG_AUTH_PASSWORD'),
        'timeout' => (int) env('GOTENBERG_TIMEOUT', 45),
        'connect_timeout' => (int) env('GOTENBERG_CONNECT_TIMEOUT', 5),
        // Leave on. Only turn off for a server with a self-signed certificate.
        'verify_tls' => (bool) env('GOTENBERG_VERIFY_TLS', true),
    ],

    // AI reading of instruction emails and documents (New Instructions page).
    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_MODEL', 'gpt-4o'),
        'fallback_model' => env('OPENAI_FALLBACK_MODEL', 'gpt-4o-mini'),
        'timeout' => (int) env('OPENAI_TIMEOUT', 90),
        'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
    ],

];
