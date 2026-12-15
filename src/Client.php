<?php

declare(strict_types=1);

namespace AppForge\CibPayment;

final class Client
{
    public const BASE_URL = 'https://cibpaynow.gateway.mastercard.com';

    private Account $current;

    private string $base;

    /** @param array<string,Account> $accounts
     * @param  array<string,string>  $currencyAccounts
     */
    public function __construct(
        Account $default,
        private array $accounts = [],
        private array $currencyAccounts = [],
        string $baseUrl = self::BASE_URL,
        private int $version = 100,
    ) {
        $this->base = rtrim($baseUrl, '/');
        $url = parse_url($this->base);
        $scheme = is_array($url) ? ($url['scheme'] ?? '') : '';
        $host = is_array($url) ? ($url['host'] ?? '') : '';
        if (! $this->validUrl($this->base) || strpbrk($this->base, '?#') !== false || ($scheme !== 'https' && ! in_array($host, ['localhost', '127.0.0.1', '[::1]'], true)) || $version < 1) {
            throw new \InvalidArgumentException('Invalid gateway configuration');
        }
        foreach (array_keys($accounts) as $name) {
            if ($name === '' || $name === 'default') {
                throw new \InvalidArgumentException('Invalid account');
            }
        }
        $this->accounts['default'] = $this->current = $default;
        foreach ($currencyAccounts as $code => $name) {
            if (! in_array($code, ['HUF', 'EUR', 'USD'], true) || ! isset($this->accounts[$name])) {
                throw new \InvalidArgumentException('Invalid currency account');
            }
        }
    }

    private function validUrl(string $url): bool
    {
        return filter_var($url, FILTER_VALIDATE_URL) !== false && in_array(parse_url($url, PHP_URL_SCHEME), ['https', 'http'], true) && parse_url($url, PHP_URL_USER) === null;
    }

    public function forAccount(string $name): self
    {
        $copy = clone $this;
        $copy->current = $this->accounts[$name] ?? throw new \InvalidArgumentException('Unknown merchant account');

        return $copy;
    }

    public function forCurrency(string $currency): self
    {
        if (! in_array($currency, ['HUF', 'EUR', 'USD'], true)) {
            throw new \InvalidArgumentException('Unsupported currency');
        }

        $name = $this->currencyAccounts[$currency] ?? strtolower($currency);
        // A single merchant serves every currency. With several merchants, an
        // unmapped currency fails closed instead of silently using the default.
        if (! isset($this->accounts[$name]) && count($this->accounts) === 1) {
            $name = 'default';
        }

        return $this->forAccount($name);
    }

    public function isSandbox(): bool
    {
        return $this->current->sandbox || str_starts_with($this->current->merchantId, 'TEST');
    }

    public function checkoutScriptUrl(): string
    {
        return $this->base.'/static/checkout/checkout.min.js';
    }

    public static function formatAmount(int|float|string $amount, string $currency): string
    {
        if (is_float($amount)) {
            $raw = self::exactFloat($amount);
        } else {
            $raw = (string) $amount;
        }
        if (! preg_match('/^([0-9]+)(?:\.([0-9]{1,2}))?$/D', $raw, $matches)) {
            throw new \InvalidArgumentException('Invalid decimal amount');
        }
        $whole = ltrim($matches[1], '0');
        if ($whole === '') {
            $whole = '0';
        }
        $fraction = str_pad($matches[2] ?? '', 2, '0');
        $valid = match ($currency) {
            'HUF' => $fraction === '00' && (strlen($whole) < 13 || ($whole === '1000000000000')),
            'EUR', 'USD' => strlen($whole) <= 11,
            default => false,
        };
        if (! $valid || ($whole === '0' && $fraction === '00')) {
            throw new \InvalidArgumentException('Invalid currency or amount');
        }

        return $currency === 'HUF' ? $whole : "$whole.$fraction";
    }

    /**
     * The float as a decimal string with at most two decimals, but only when that
     * string is exactly the same float. 1.0000001 or 19.9500001 is rejected rather
     * than rounded to 1 or 19.95; round() the value yourself if that is intended.
     */
    private static function exactFloat(float $amount): string
    {
        if (! is_finite($amount) || $amount <= 0) {
            throw new \InvalidArgumentException('Invalid decimal amount');
        }
        foreach ([0, 1, 2] as $decimals) {
            $candidate = sprintf('%.'.$decimals.'F', $amount);
            if ((float) $candidate === $amount) {
                return $candidate;
            }
        }

        throw new \InvalidArgumentException('Invalid decimal amount: more precision than the currency allows');
    }

    public static function segment(string $id): string
    {
        if (trim($id) === '' || $id === '.' || $id === '..') {
            throw new \InvalidArgumentException('Invalid identifier');
        }

        return rawurlencode($id);
    }

    public function initiateCheckout(
        string $orderId,
        int|float|string $amount,
        string $currency,
        string $merchantName,
        string $returnUrl,
        string $operation = 'PURCHASE',
        ?string $merchantUrl = null,
        ?string $cancelUrl = null,
        ?string $timeoutUrl = null,
        ?string $locale = null,
        ?string $description = null,
        ?string $reference = null,
    ): Session {
        self::segment($orderId);
        if (! in_array($operation, ['PURCHASE', 'AUTHORIZE'], true) || trim($merchantName) === '') {
            throw new \InvalidArgumentException('Invalid interaction');
        }
        foreach ([$returnUrl, $merchantUrl, $cancelUrl, $timeoutUrl] as $url) {
            if ($url !== null && ! $this->validUrl($url)) {
                throw new \InvalidArgumentException('Invalid checkout URL');
            }
        }
        $merchant = array_filter(['name' => $merchantName, 'url' => $merchantUrl], fn ($v) => $v !== null);
        $interaction = array_filter(compact('operation', 'merchant', 'returnUrl', 'cancelUrl', 'timeoutUrl', 'locale'), fn ($v) => $v !== null);
        $order = array_filter(['id' => $orderId, 'amount' => self::formatAmount($amount, $currency), 'currency' => $currency, 'description' => $description, 'reference' => $reference], fn ($v) => $v !== null);
        $data = $this->request('POST', 'session', ['apiOperation' => 'INITIATE_CHECKOUT', 'interaction' => $interaction, 'order' => $order]);
        $sessionData = is_array($data['session'] ?? null) ? $data['session'] : [];
        $id = $sessionData['id'] ?? null;
        $version = $sessionData['version'] ?? null;
        $indicator = $data['successIndicator'] ?? null;
        $checkoutMode = $data['checkoutMode'] ?? null;
        $result = $data['result'] ?? 'SUCCESS';
        if (! is_string($id) || $id === '' || ! is_string($indicator) || $indicator === ''
            || ($version !== null && ! is_string($version))
            || ($checkoutMode !== null && ! is_string($checkoutMode))
            || $result !== 'SUCCESS') {
            throw new GatewayException(0, 'INVALID_RESPONSE');
        }

        return new Session($id, $version, $indicator, $checkoutMode, $this->checkoutScriptUrl());
    }

    public static function verifyReturn(#[\SensitiveParameter] string $stored, ?string $resultIndicator): bool
    {
        return $stored !== '' && $resultIndicator !== null && hash_equals($stored, $resultIndicator);
    }

    public function retrieveOrder(string $orderId): Order
    {
        $data = $this->request('GET', 'order/'.self::segment($orderId));
        try {
            $order = new Order($data);
        } catch (\TypeError) {
            throw new GatewayException(0, 'INVALID_RESPONSE');
        }
        if ($order->id !== $orderId || $order->amount === null || ! $order->currency) {
            throw new GatewayException(0, 'INVALID_RESPONSE');
        }

        return $order;
    }

    public function retrieveTransaction(string $orderId, string $transactionId): TransactionResult
    {
        return $this->transact($orderId, $transactionId);
    }

    public function capture(
        string $orderId,
        string $transactionId,
        int|float|string $amount,
        string $currency,
        ?string $reference = null,
    ): TransactionResult {
        return $this->transact($orderId, $transactionId, 'CAPTURE', ['amount' => self::formatAmount($amount, $currency), 'currency' => $currency, 'reference' => $reference]);
    }

    public function refund(
        string $orderId,
        string $transactionId,
        int|float|string $amount,
        string $currency,
        ?string $targetTransactionId = null,
        ?string $reference = null,
    ): TransactionResult {
        if ($targetTransactionId !== null) {
            self::segment($targetTransactionId);
        }

        return $this->transact($orderId, $transactionId, 'REFUND', ['amount' => self::formatAmount($amount, $currency), 'currency' => $currency, 'targetTransactionId' => $targetTransactionId, 'reference' => $reference]);
    }

    public function void(string $orderId, string $transactionId, string $targetTransactionId): TransactionResult
    {
        self::segment($targetTransactionId);

        return $this->transact($orderId, $transactionId, 'VOID', compact('targetTransactionId'));
    }

    /** @param array<string, mixed> $fields */
    private function transact(string $orderId, string $transactionId, ?string $operation = null, array $fields = []): TransactionResult
    {
        $path = 'order/'.self::segment($orderId).'/transaction/'.self::segment($transactionId);
        $payload = $operation === null ? null : ['apiOperation' => $operation, 'transaction' => array_filter($fields, fn ($v) => $v !== null)];
        $data = $this->request($payload ? 'PUT' : 'GET', $path, $payload);
        try {
            $result = new TransactionResult($data);
        } catch (\TypeError) {
            throw new GatewayException(0, 'INVALID_RESPONSE');
        }
        if ($result->transaction->id !== $transactionId || ($result->order && $result->order->id !== $orderId)) {
            throw new GatewayException(0, 'INVALID_RESPONSE');
        }

        return $result;
    }

    /**
     * Accepts getallheaders() or Laravel's $request->headers->all().
     *
     * @param  array<array-key, mixed>  $headers
     */
    public function verifyWebhook(
        #[\SensitiveParameter] array $headers,
        #[\SensitiveParameter] string $body,
    ): Notification {
        $values = [];
        foreach ($headers as $name => $value) {
            $key = strtolower((string) $name);
            if (! in_array($key, ['x-notification-secret', 'x-notification-id', 'x-notification-attempt'], true)) {
                continue;
            }
            if (is_array($value) && count($value) === 1) {
                $value = reset($value);
            }
            if (isset($values[$key]) || ! is_string($value)) {
                throw new GatewayException(0, 'INVALID_WEBHOOK');
            }
            $values[$key] = $value;
        }
        if (! $this->current->matches($values['x-notification-secret'] ?? '')) {
            throw new GatewayException(0, 'INVALID_WEBHOOK');
        }
        $attempt = $values['x-notification-attempt'] ?? null;
        $data = json_decode($body, true, 64, JSON_BIGINT_AS_STRING);
        if (! is_array($data) || ($attempt !== null && (! preg_match('/^[0-9]+$/D', $attempt) || $attempt > 2147483647))) {
            throw new GatewayException(0, 'INVALID_WEBHOOK');
        }
        if (array_key_exists('merchant', $data) && (! is_string($data['merchant']) || $data['merchant'] !== $this->current->merchantId)) {
            throw new GatewayException(0, 'INVALID_WEBHOOK');
        }
        /** @var array<string, mixed> $eventData */
        $eventData = $data;

        try {
            return new Notification($eventData, $values['x-notification-id'] ?? null, $attempt === null ? null : (int) $attempt);
        } catch (GatewayException|\TypeError) {
            throw new GatewayException(0, 'INVALID_WEBHOOK');
        }
    }

    /**
     * @param  non-empty-string  $method
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, ?array $payload = null): array
    {
        $uri = $this->base.'/api/rest/version/'.$this->version.'/merchant/'.self::segment($this->current->merchantId).'/'.$path;
        $curl = curl_init($uri);
        $body = '';
        $tooLarge = false;
        $maxBytes = 8 * 1024 * 1024;
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json'],
            CURLOPT_WRITEFUNCTION => static function (\CurlHandle $ch, string $chunk) use (&$body, &$tooLarge, $maxBytes): int {
                if (strlen($body) + strlen($chunk) > $maxBytes) {
                    $tooLarge = true;

                    return 0;
                }
                $body .= $chunk;

                return strlen($chunk);
            },
        ]);
        $this->current->authenticate($curl);
        if ($payload !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($payload, JSON_THROW_ON_ERROR));
        }
        $ok = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if ($tooLarge) {
            throw new GatewayException($status, 'INVALID_RESPONSE', 'Gateway response exceeds 8 MiB limit');
        }
        if ($ok === false) {
            throw new GatewayException($status, 'TRANSPORT_FAILURE', 'Reconcile before retrying');
        }
        $data = json_decode($body, true, 64, JSON_BIGINT_AS_STRING);
        $isArray = is_array($data);
        if ($status < 200 || $status >= 300 || ($isArray && (isset($data['error']) || ($data['result'] ?? null) === 'ERROR'))) {
            $error = $isArray && is_array($data['error'] ?? null) ? $data['error'] : [];
            $get = fn (string $name): string => is_string($error[$name] ?? null) ? $this->current->redact($error[$name]) : '';
            throw new GatewayException(
                $status,
                $get('cause') ?: 'GATEWAY_ERROR',
                $get('explanation'),
                $get('field'),
                $get('validationType'),
            );
        }
        if (! $isArray) {
            throw new GatewayException($status, 'INVALID_RESPONSE');
        }

        /** @var array<string, mixed> $result */
        $result = $data;

        return $result;
    }
}
