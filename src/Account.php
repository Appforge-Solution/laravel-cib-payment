<?php

declare(strict_types=1);

namespace AppForge\CibPayment;

final readonly class Account
{
    private \SensitiveParameterValue $password;

    private \SensitiveParameterValue $secret;

    public function __construct(
        public string $merchantId,
        #[\SensitiveParameter] string $apiPassword,
        #[\SensitiveParameter] string $webhookSecret = '',
        public bool $sandbox = false,
    ) {
        Client::segment($merchantId);
        if (strpbrk($merchantId, ":\r\n") !== false || trim($apiPassword) === '' || ($webhookSecret !== '' && ! preg_match('/^[!-~]{32}$/D', $webhookSecret))) {
            throw new \InvalidArgumentException('Invalid merchant credentials');
        }
        $this->password = new \SensitiveParameterValue($apiPassword);
        $this->secret = new \SensitiveParameterValue($webhookSecret);
    }

    public function matches(#[\SensitiveParameter] string $value): bool
    {
        $secret = $this->secret->getValue();

        return $secret !== '' && hash_equals($secret, $value);
    }

    public function authenticate(\CurlHandle $curl): void
    {
        curl_setopt($curl, CURLOPT_USERPWD, 'merchant.'.$this->merchantId.':'.$this->password->getValue());
    }

    public function redact(#[\SensitiveParameter] string $text): string
    {
        $pass = $this->password->getValue();

        return str_replace([base64_encode('merchant.'.$this->merchantId.':'.$pass), $pass, $this->secret->getValue()], '[redacted]', $text);
    }
}
