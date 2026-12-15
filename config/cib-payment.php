<?php

declare(strict_types=1);
use AppForge\CibPayment\Client;

$read = static fn (string $prefix) => [
    'merchant_id' => env($prefix.'MERCHANT_ID'),
    'api_password' => env($prefix.'API_PASSWORD'),
    'webhook_secret' => env($prefix.'WEBHOOK_SECRET'),
    'sandbox' => env($prefix.'SANDBOX', false),
];
$accounts = [];
foreach (explode(',', (string) env('CIB_ACCOUNTS', '')) as $name) {
    $name = trim($name);
    if ($name === '') {
        continue;
    }
    if (! preg_match('/^[a-z][a-z0-9_]*$/D', $name) || isset($accounts[$name])) {
        throw new InvalidArgumentException('Invalid or duplicate CIB_ACCOUNTS entry');
    }
    $accounts[$name] = $read('CIB_'.strtoupper($name).'_');
}

return [
    'default' => $read('CIB_'),
    'accounts' => $accounts,
    'currency_accounts' => array_filter(['HUF' => env('CIB_HUF_ACCOUNT'), 'EUR' => env('CIB_EUR_ACCOUNT'), 'USD' => env('CIB_USD_ACCOUNT')]),
    'base_url' => env('CIB_BASE_URL', Client::BASE_URL),
    'version' => env('CIB_VERSION', 100),
];
