<?php

declare(strict_types=1);

namespace AppForge\CibPayment;

/**
 * One CIB PayNow merchant. The API password and the webhook notification secret
 * are kept outside the object's properties (in a WeakMap) so var_dump(),
 * print_r(), var_export(), Symfony VarDumper, json_encode() and reflection never
 * expose them; serialize() throws.
 */
final class Account implements \JsonSerializable
{
    /** @var \WeakMap<self, array{password: string, secret: string}>|null */
    private static ?\WeakMap $vault = null;

    public function __construct(
        public readonly string $merchantId,
        #[\SensitiveParameter] string $apiPassword,
        #[\SensitiveParameter] string $webhookSecret = '',
        public readonly bool $sandbox = false,
    ) {
        Client::segment($merchantId);
        if (strpbrk($merchantId, ":\r\n") !== false || trim($apiPassword) === '' || ($webhookSecret !== '' && ! preg_match('/^[!-~]{32}$/D', $webhookSecret))) {
            throw new \InvalidArgumentException('Invalid merchant credentials');
        }
        self::vault()[$this] = ['password' => $apiPassword, 'secret' => $webhookSecret];
    }

    public function matches(#[\SensitiveParameter] string $value): bool
    {
        $secret = $this->credentials()['secret'];

        return $secret !== '' && hash_equals($secret, $value);
    }

    public function authenticate(\CurlHandle $curl): void
    {
        curl_setopt($curl, CURLOPT_USERPWD, 'merchant.'.$this->merchantId.':'.$this->credentials()['password']);
    }

    public function redact(#[\SensitiveParameter] string $text): string
    {
        ['password' => $pass, 'secret' => $secret] = $this->credentials();
        $needles = array_values(array_filter(
            [base64_encode('merchant.'.$this->merchantId.':'.$pass), $pass, $secret],
            static fn (string $needle): bool => $needle !== '',
        ));

        return str_replace($needles, '[redacted]', $text);
    }

    /** @return array<string, string|bool> */
    public function __debugInfo(): array
    {
        return [
            'merchantId' => $this->merchantId,
            'apiPassword' => '[redacted]',
            'webhookSecret' => '[redacted]',
            'sandbox' => $this->sandbox,
        ];
    }

    /** @return array<string, string|bool> */
    public function jsonSerialize(): array
    {
        return ['merchantId' => $this->merchantId, 'sandbox' => $this->sandbox];
    }

    /** @return array<string, mixed> */
    public function __serialize(): array
    {
        throw new \LogicException('CIB merchant accounts hold credentials and cannot be serialized.');
    }

    /** @param array<string, mixed> $data */
    public function __unserialize(array $data): void
    {
        throw new \LogicException('CIB merchant accounts cannot be unserialized.');
    }

    public function __clone()
    {
        throw new \LogicException('CIB merchant accounts cannot be cloned.');
    }

    /** @return array{password: string, secret: string} */
    private function credentials(): array
    {
        return self::vault()[$this] ?? throw new \LogicException('The CIB merchant account lost its credentials.');
    }

    /** @return \WeakMap<self, array{password: string, secret: string}> */
    private static function vault(): \WeakMap
    {
        return self::$vault ??= new \WeakMap;
    }
}
