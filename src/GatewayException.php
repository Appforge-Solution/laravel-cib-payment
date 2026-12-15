<?php

declare(strict_types=1);

namespace AppForge\CibPayment;

final class GatewayException extends \RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $cause,
        public readonly string $explanation = '',
        public readonly string $field = '',
        public readonly string $validationType = '',
    ) {
        parent::__construct("CIB HTTP $status $cause $explanation", $status);
    }
}
