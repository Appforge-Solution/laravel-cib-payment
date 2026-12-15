<?php

declare(strict_types=1);

use AppForge\CibPayment\Client;

/*
|--------------------------------------------------------------------------
| CIB Bank PayNow (MPGS REST v100) Configuration
|--------------------------------------------------------------------------
|
| This file is safe for `php artisan config:cache`. Never call `env()` or
| `getenv()` in application code; read credentials via `config('cib-payment')`
| or inject `AppForge\CibPayment\Client` / use the `CibPayment` facade.
|
*/

return [
    'default' => [
        'merchant_id' => env('CIB_MERCHANT_ID', ''),
        'api_password' => env('CIB_API_PASSWORD', ''),
        'webhook_secret' => env('CIB_WEBHOOK_SECRET', ''),
        'sandbox' => env('CIB_SANDBOX', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Additional Named Merchant Accounts
    |--------------------------------------------------------------------------
    |
    | Configure dedicated terminals per currency or storefront. Accounts whose
    | merchant_id and api_password are both empty are ignored automatically.
    |
    */
    'accounts' => [
        'huf' => [
            'merchant_id' => env('CIB_HUF_MERCHANT_ID', ''),
            'api_password' => env('CIB_HUF_API_PASSWORD', ''),
            'webhook_secret' => env('CIB_HUF_WEBHOOK_SECRET', ''),
            'sandbox' => env('CIB_HUF_SANDBOX', false),
        ],
        'eur' => [
            'merchant_id' => env('CIB_EUR_MERCHANT_ID', ''),
            'api_password' => env('CIB_EUR_API_PASSWORD', ''),
            'webhook_secret' => env('CIB_EUR_WEBHOOK_SECRET', ''),
            'sandbox' => env('CIB_EUR_SANDBOX', false),
        ],
        'usd' => [
            'merchant_id' => env('CIB_USD_MERCHANT_ID', ''),
            'api_password' => env('CIB_USD_API_PASSWORD', ''),
            'webhook_secret' => env('CIB_USD_WEBHOOK_SECRET', ''),
            'sandbox' => env('CIB_USD_SANDBOX', false),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Currency-to-Account Routing
    |--------------------------------------------------------------------------
    |
    | Map ISO 4217 currencies to a named account (or 'default'). When omitted,
    | `CibPayment::forCurrency('EUR')` falls back to the lowercase code ('eur').
    |
    */
    'currency_accounts' => [
        'HUF' => env('CIB_HUF_ACCOUNT'),
        'EUR' => env('CIB_EUR_ACCOUNT'),
        'USD' => env('CIB_USD_ACCOUNT'),
    ],

    'base_url' => env('CIB_BASE_URL', Client::BASE_URL),

    'version' => env('CIB_VERSION', 100),
];
