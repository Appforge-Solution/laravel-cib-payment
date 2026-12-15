<?php

declare(strict_types=1);

namespace AppForge\CibPayment;

use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\ServiceProvider;

final class CibPaymentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/cib-payment.php', 'cib-payment');

        $this->app->singleton(Client::class, static function (Container $app): Client {
            /** @var ConfigRepository $configRepo */
            $configRepo = $app->make('config');
            $rawCfg = $configRepo->get('cib-payment', []);
            /** @var array<string, mixed> $cfg */
            $cfg = is_array($rawCfg) ? $rawCfg : [];

            $str = static fn (mixed $v): string => is_scalar($v) ? (string) $v : '';

            $make = static fn (#[\SensitiveParameter] array $a): Account => new Account(
                $str($a['merchant_id'] ?? ''),
                $str($a['api_password'] ?? ''),
                $str($a['webhook_secret'] ?? ''),
                filter_var($a['sandbox'] ?? false, FILTER_VALIDATE_BOOL),
            );

            $accounts = [];
            $rawAccounts = is_array($cfg['accounts'] ?? null) ? $cfg['accounts'] : [];
            foreach ($rawAccounts as $name => $raw) {
                if (! is_array($raw)) {
                    continue;
                }
                $merchantId = trim($str($raw['merchant_id'] ?? ''));
                $apiPassword = trim($str($raw['api_password'] ?? ''));
                if ($merchantId === '' && $apiPassword === '') {
                    continue;
                }
                $accounts[(string) $name] = $make($raw);
            }

            $defaultCfg = is_array($cfg['default'] ?? null) ? $cfg['default'] : [];
            $defaultMerchant = trim($str($defaultCfg['merchant_id'] ?? ''));
            $defaultPassword = trim($str($defaultCfg['api_password'] ?? ''));

            if ($defaultMerchant === '' && $defaultPassword === '' && $accounts !== []) {
                $defaultAccount = reset($accounts);
            } else {
                $defaultAccount = $make($defaultCfg);
            }

            $currencyAccounts = [];
            $rawCurrencies = is_array($cfg['currency_accounts'] ?? null) ? $cfg['currency_accounts'] : [];
            foreach ($rawCurrencies as $currency => $accountName) {
                if (is_string($accountName) && trim($accountName) !== '') {
                    $currencyAccounts[(string) $currency] = trim($accountName);
                }
            }

            $baseUrl = is_string($cfg['base_url'] ?? null) && trim($cfg['base_url']) !== ''
                ? $cfg['base_url']
                : Client::BASE_URL;
            $version = is_numeric($cfg['version'] ?? null) ? (int) $cfg['version'] : 100;

            return new Client($defaultAccount, $accounts, $currencyAccounts, $baseUrl, $version);
        });

        $this->app->alias(Client::class, 'cib-payment');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes(
                [__DIR__.'/../config/cib-payment.php' => config_path('cib-payment.php')],
                'cib-payment-config',
            );
        }
    }
}
