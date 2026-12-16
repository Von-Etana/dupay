<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'fincra' => [
        'webhook_secret' => env('FINCRA_SECRET_KEY'),
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],
    'strowallet' => [
        'public_key' => env('STROWALLET_PUBLIC_KEY'),
        'secret_key' => env('STROWALLET_SECRET_KEY'),
    ],

    'bridge' => [
        'onboarding_enabled' => env('BRIDGE_ONBOARDING_ENABLED', env('BRIDGE_ENABLED', env('BRIDGE_USD_ENABLED', false))),
        'enabled' => env('BRIDGE_ENABLED', env('BRIDGE_USD_ENABLED', false)),
        'api_key' => env('BRIDGE_API_KEY'),
        'base_url' => env('BRIDGE_BASE_URL', 'https://api.bridge.xyz/v0'),
        'wallet_id' => env('BRIDGE_TREASURY_WALLET_ID'),
        'wallet_rail' => env('BRIDGE_TREASURY_WALLET_RAIL'),
        'wallet_currency' => env('BRIDGE_TREASURY_WALLET_CURRENCY'),
        'eur_wallet_currency' => env('BRIDGE_EUR_WALLET_CURRENCY', env('BRIDGE_TREASURY_WALLET_CURRENCY')),
        'gbp_wallet_currency' => env('BRIDGE_GBP_WALLET_CURRENCY', env('BRIDGE_TREASURY_WALLET_CURRENCY')),
        'webhook_public_key' => env('BRIDGE_WEBHOOK_PUBLIC_KEY'),
        'supported_currencies' => ['USD', 'EUR', 'GBP'],
    ],

];
