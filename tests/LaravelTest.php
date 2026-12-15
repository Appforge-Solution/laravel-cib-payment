<?php

declare(strict_types=1);

use AppForge\CibPayment\CibPaymentServiceProvider;
use AppForge\CibPayment\Client;
use AppForge\CibPayment\Facades\CibPayment;
use AppForge\CibPayment\GatewayException;
use Orchestra\Testbench\TestCase;

final class LaravelTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [CibPaymentServiceProvider::class];
    }

    public function test_provider_facade_and_config_cache_compatibility(): void
    {
        $cachedConfig = $this->cachedConfig();
        $accounts = is_array($cachedConfig['accounts'] ?? null) ? $cachedConfig['accounts'] : [];

        $cachedConfig['default'] = [
            'merchant_id' => 'main',
            'api_password' => 'fixture',
            'webhook_secret' => '',
            'sandbox' => '0',
        ];
        $accounts['eur'] = [
            'merchant_id' => 'TEST-eu',
            'api_password' => 'fixture',
            'webhook_secret' => '',
            'sandbox' => '1',
        ];
        $cachedConfig['accounts'] = $accounts;

        config(['cib-payment' => $cachedConfig]);

        self::assertSame(app(Client::class), app('cib-payment'));
        self::assertSame(app(Client::class), CibPayment::getFacadeRoot());
        self::assertTrue(CibPayment::forCurrency('EUR')->isSandbox());
        self::assertFalse(CibPayment::isSandbox());
        self::assertSame('https://cibpaynow.gateway.mastercard.com/static/checkout/checkout.min.js', CibPayment::checkoutScriptUrl());
    }

    public function test_readme_single_merchant_quickstart_routes_every_currency(): void
    {
        $cachedConfig = $this->cachedConfig();
        $cachedConfig['default'] = ['merchant_id' => 'TEST123456', 'api_password' => 'fixture', 'webhook_secret' => '', 'sandbox' => 'true'];
        config(['cib-payment' => $cachedConfig]);

        self::assertTrue(CibPayment::forCurrency('HUF')->isSandbox());
        self::assertTrue(CibPayment::forCurrency('EUR')->isSandbox());
    }

    public function test_readme_multi_currency_configuration_works_out_of_the_box(): void
    {
        // Mirrors the README "Multi-Account & Multi-Currency Configuration" .env block.
        $env = [
            'CIB_HUF_MERCHANT_ID' => 'TEST_HUF_01',
            'CIB_HUF_API_PASSWORD' => 'huf-api-password',
            'CIB_HUF_WEBHOOK_SECRET' => 'huf-notification-secret-32-chars',
            'CIB_HUF_SANDBOX' => 'true',
            'CIB_EUR_MERCHANT_ID' => 'TEST_EUR_01',
            'CIB_EUR_API_PASSWORD' => 'eur-api-password',
            'CIB_EUR_WEBHOOK_SECRET' => 'eur-notification-secret-32-chars',
            'CIB_EUR_SANDBOX' => 'true',
            'CIB_HUF_ACCOUNT' => 'huf',
            'CIB_EUR_ACCOUNT' => 'eur',
        ];
        foreach ($env as $key => $value) {
            putenv("$key=$value");
            $_ENV[$key] = $_SERVER[$key] = $value;
        }

        try {
            config(['cib-payment' => $this->cachedConfig()]);
            CibPayment::clearResolvedInstances();

            $huf = CibPayment::forCurrency('HUF');
            $eur = CibPayment::forCurrency('EUR');
            self::assertTrue($huf->isSandbox());
            $body = '{"order":{"id":"order-huf-1001"},"transaction":{"id":"capture-huf-1001"},"result":"SUCCESS"}';
            $headers = ['X-Notification-Secret' => 'huf-notification-secret-32-chars', 'X-Notification-Id' => 'n-1'];
            self::assertSame('n-1', $huf->verifyWebhook($headers, $body)->notificationId);
            try {
                $eur->verifyWebhook($headers, $body);
                self::fail('The EUR merchant accepted the HUF webhook secret');
            } catch (GatewayException $e) {
                self::assertSame('INVALID_WEBHOOK', $e->cause);
            }
            self::assertSame('14900', Client::formatAmount(14900, 'HUF'));
            self::assertSame('19.95', Client::formatAmount(19.95, 'EUR'));

            $this->expectException(InvalidArgumentException::class);
            CibPayment::forCurrency('USD');
        } finally {
            foreach (array_keys($env) as $key) {
                putenv($key);
                unset($_ENV[$key], $_SERVER[$key]);
            }
        }
    }

    /**
     * The package config after `php artisan config:cache` (var_export round trip, no closures).
     *
     * @return array<array-key, mixed>
     */
    private function cachedConfig(): array
    {
        $rawConfig = require __DIR__.'/../config/cib-payment.php';
        $cachedConfig = eval('return '.var_export($rawConfig, true).';');
        if (! is_array($cachedConfig)) {
            self::fail('config/cib-payment.php must return an array');
        }

        return $cachedConfig;
    }
}
