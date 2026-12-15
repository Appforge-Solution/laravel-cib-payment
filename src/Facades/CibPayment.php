<?php

declare(strict_types=1);

namespace AppForge\CibPayment\Facades;

use AppForge\CibPayment\Client;
use Illuminate\Support\Facades\Facade;

/** @mixin Client */
final class CibPayment extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return Client::class;
    }
}
