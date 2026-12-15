<?php

declare(strict_types=1);

use AppForge\CibPayment\CibPaymentServiceProvider;
use AppForge\CibPayment\Client;
use AppForge\CibPayment\Facades\CibPayment;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;

require __DIR__.'/vendor/autoload.php';

$app = new Container;
$app->instance('config', new Repository(['cib-payment' => [
    'default' => ['merchant_id' => 'TEST-local', 'api_password' => 'fixture'],
]]));
(new CibPaymentServiceProvider($app))->register();
CibPayment::setFacadeApplication($app);
if (! CibPayment::isSandbox() || CibPayment::getFacadeRoot() !== $app->make(Client::class)) {
    exit(1);
}
echo "Illuminate 11 OK\n";
