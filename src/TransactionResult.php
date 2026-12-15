<?php

declare(strict_types=1);

namespace AppForge\CibPayment;

readonly class TransactionResult
{
    public ?Order $order;

    public Transaction $transaction;

    public string $result;

    public ?string $gatewayCode;

    /** @param array<string, mixed> $data */
    public function __construct(array $data)
    {
        $t = $data['transaction'] ?? null;
        if (! is_string($t['id'] ?? null) || $t['id'] === '' || ! is_string($data['result'] ?? null) || $data['result'] === '') {
            throw new GatewayException(0, 'INVALID_RESPONSE');
        }
        $this->transaction = new Transaction($t['id'], $t['type'] ?? null, Order::decimal($t['amount'] ?? null), $t['currency'] ?? null, $t['reference'] ?? null, $t['targetTransactionId'] ?? null);
        $this->result = $data['result'];
        $this->order = isset($data['order']) ? new Order($data['order']) : null;
        $this->gatewayCode = $data['response']['gatewayCode'] ?? null;
    }
}
