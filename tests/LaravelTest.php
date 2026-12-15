<?php

declare(strict_types=1);

use AppForge\CibPayment\CibPaymentServiceProvider;
use AppForge\CibPayment\Client;
use AppForge\CibPayment\Facades\CibPayment;
use Orchestra\Testbench\TestCase;

final class LaravelTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [CibPaymentServiceProvider::class];
    }

    public function test_provider_facade_and_config_cache_compatibility(): void
    {
        // Simulate Laravel `php artisan config:cache` (config file must be var_export-serializable with zero closures).
        $rawConfig = require __DIR__.'/../config/cib-payment.php';
        $exported = 'return '.var_export($rawConfig, true).';';
        /** @var array<string, mixed> $cachedConfig */
        $cachedConfig = eval($exported);

        $cachedConfig['default'] = [
            'merchant_id' => 'main',
            'api_password' => 'fixture',
            'webhook_secret' => '',
            'sandbox' => '0',
        ];
        $cachedConfig['accounts']['eur'] = [
            'merchant_id' => 'TEST-eu',
            'api_password' => 'fixture',
            'webhook_secret' => '',
            'sandbox' => '1',
        ];

        config(['cib-payment' => $cachedConfig]);

        self::assertSame(app(Client::class), app('cib-payment'));
        self::assertSame(app(Client::class), CibPayment::getFacadeRoot());
        self::assertTrue(CibPayment::forCurrency('EUR')->isSandbox());
        self::assertFalse(CibPayment::isSandbox());
        self::assertSame('https://cibpaynow.gateway.mastercard.com/static/checkout/checkout.min.js', CibPayment::checkoutScriptUrl());
    }
}
