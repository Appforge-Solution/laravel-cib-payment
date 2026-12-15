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

    public function test_provider_and_facade(): void
    {
        config(['cib-payment.default' => ['merchant_id' => 'main', 'api_password' => 'fixture'], 'cib-payment.accounts' => ['eur' => ['merchant_id' => 'TEST-eu', 'api_password' => 'fixture']]]);
        self::assertSame(app(Client::class), CibPayment::getFacadeRoot());
        self::assertTrue(CibPayment::forCurrency('EUR')->isSandbox());
        self::assertFalse(CibPayment::isSandbox());
        self::assertSame('https://cibpaynow.gateway.mastercard.com/static/checkout/checkout.min.js', CibPayment::checkoutScriptUrl());
    }
}
