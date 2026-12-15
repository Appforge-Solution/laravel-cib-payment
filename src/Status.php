<?php

declare(strict_types=1);

namespace AppForge\CibPayment;

enum Status: string
{
    case Captured = 'CAPTURED';
    case Authorized = 'AUTHORIZED';
    case PartiallyCaptured = 'PARTIALLY_CAPTURED';
    case Refunded = 'REFUNDED';
    case PartiallyRefunded = 'PARTIALLY_REFUNDED';
    case Cancelled = 'CANCELLED';
    case Failed = 'FAILED';
    case Initiated = 'INITIATED';
    case Unknown = 'UNKNOWN';
}
