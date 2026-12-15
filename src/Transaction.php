<?php

declare(strict_types=1);

namespace AppForge\CibPayment;

final readonly class Transaction
{
    public function __construct(
        public string $id,
        public ?string $type,
        public ?string $amount,
        public ?string $currency,
        public ?string $reference,
        public ?string $targetTransactionId,
    ) {}
}
