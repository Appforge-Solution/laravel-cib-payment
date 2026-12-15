<?php

declare(strict_types=1);

namespace AppForge\CibPayment;

final readonly class Order
{
    public Status $status;

    public string $id;

    public ?string $rawStatus;

    public ?string $amount;

    public ?string $currency;

    public ?string $totalAuthorizedAmount;

    public ?string $totalCapturedAmount;

    public ?string $totalRefundedAmount;

    /** @var list<TransactionResult> */
    public array $transactions;

    /** @param array<string, mixed> $data */
    public function __construct(array $data)
    {
        if (! is_string($data['id'] ?? null) || $data['id'] === '') {
            throw new GatewayException(0, 'INVALID_RESPONSE');
        }
        $this->id = $data['id'];
        $rawStatus = $data['status'] ?? null;
        if ($rawStatus !== null && ! is_string($rawStatus)) {
            throw new GatewayException(0, 'INVALID_RESPONSE');
        }
        $this->rawStatus = $rawStatus;
        $this->status = Status::tryFrom($this->rawStatus ?? '') ?? Status::Unknown;
        $currency = $data['currency'] ?? null;
        if ($currency !== null && ! is_string($currency)) {
            throw new GatewayException(0, 'INVALID_RESPONSE');
        }
        $this->currency = $currency;
        $this->amount = self::decimal($data['amount'] ?? null);
        $this->totalAuthorizedAmount = self::decimal($data['totalAuthorizedAmount'] ?? null);
        $this->totalCapturedAmount = self::decimal($data['totalCapturedAmount'] ?? null);
        $this->totalRefundedAmount = self::decimal($data['totalRefundedAmount'] ?? null);
        $transactions = $data['transaction'] ?? [];
        if (! is_array($transactions) || ! array_is_list($transactions)) {
            throw new GatewayException(0, 'INVALID_RESPONSE');
        }
        $parsed = [];
        foreach ($transactions as $tx) {
            if (! is_array($tx)) {
                throw new GatewayException(0, 'INVALID_RESPONSE');
            }
            /** @var array<string, mixed> $tx */
            $parsed[] = new TransactionResult($tx);
        }
        $this->transactions = $parsed;
    }

    public static function decimal(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (! is_numeric($value) || ! preg_match('/^[0-9]+(?:\.[0-9]+)?$/D', (string) $value)) {
            throw new GatewayException(0, 'INVALID_RESPONSE');
        }

        return (string) $value;
    }
}
