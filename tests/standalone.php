<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';
use AppForge\CibPayment\Account;
use AppForge\CibPayment\Client;
use Illuminate\Support\Facades\Facade;

if (class_exists(Facade::class)) {
    exit(1);
}
$client = new Client(new Account('TEST-local', 'fixture'));
if (! $client->isSandbox() || ! Client::verifyReturn('abc', 'abc') || Client::formatAmount(12.3, 'EUR') !== '12.30' || Client::formatAmount(14900, 'HUF') !== '14900') {
    exit(1);
}
echo "Standalone OK\n";
