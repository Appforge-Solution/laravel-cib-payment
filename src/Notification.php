<?php

declare(strict_types=1);

namespace AppForge\CibPayment;

final readonly class Notification extends TransactionResult
{
    /** @param array<string, mixed> $event */
    public function __construct(array $event, public ?string $notificationId, public ?int $attempt)
    {
        parent::__construct($event);
        if (! $this->order) {
            throw new GatewayException(0, 'INVALID_WEBHOOK');
        }
    }
}
