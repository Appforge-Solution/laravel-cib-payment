<?php

declare(strict_types=1);

namespace AppForge\CibPayment;

use Illuminate\Support\ServiceProvider;

final class CibPaymentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/cib-payment.php', 'cib-payment');
        $this->app->singleton(Client::class, static function ($app): Client {
            $cfg = $app['config']->get('cib-payment');
            $make = static fn (#[\SensitiveParameter] array $a) => new Account($a['merchant_id'] ?? '', $a['api_password'] ?? '', $a['webhook_secret'] ?? '', filter_var($a['sandbox'] ?? false, FILTER_VALIDATE_BOOL));

            return new Client($make($cfg['default']), array_map($make, $cfg['accounts']), $cfg['currency_accounts'], $cfg['base_url'], (int) $cfg['version']);
        });
    }

    public function boot(): void
    {
        $this->publishes([__DIR__.'/../config/cib-payment.php' => config_path('cib-payment.php')], 'cib-payment-config');
    }
}
