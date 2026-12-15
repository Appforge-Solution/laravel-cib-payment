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
        if (! is_array($t) || ! is_string($t['id'] ?? null) || $t['id'] === '' || ! is_string($data['result'] ?? null) || $data['result'] === '') {
            throw new GatewayException(0, 'INVALID_RESPONSE');
        }

        $nullableString = static function (mixed $value): ?string {
            if ($value === null) {
                return null;
            }
            if (! is_string($value)) {
                throw new GatewayException(0, 'INVALID_RESPONSE');
            }

            return $value;
        };

        $this->transaction = new Transaction(
            $t['id'],
            $nullableString($t['type'] ?? null),
            Order::decimal($t['amount'] ?? null),
            $nullableString($t['currency'] ?? null),
            $nullableString($t['reference'] ?? null),
            $nullableString($t['targetTransactionId'] ?? null),
        );
        $this->result = $data['result'];

        $order = $data['order'] ?? null;
        if ($order !== null) {
            if (! is_array($order)) {
                throw new GatewayException(0, 'INVALID_RESPONSE');
            }
            /** @var array<string, mixed> $order */
            $this->order = new Order($order);
        } else {
            $this->order = null;
        }

        $response = $data['response'] ?? null;
        $this->gatewayCode = is_array($response) ? $nullableString($response['gatewayCode'] ?? null) : null;
    }
}
