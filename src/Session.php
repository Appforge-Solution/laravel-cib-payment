<?php

declare(strict_types=1);

namespace AppForge\CibPayment;

/**
 * A Hosted Checkout session. The success indicator is kept outside the object's
 * properties (in a WeakMap) so var_dump(), print_r(), var_export(), Symfony
 * VarDumper, json_encode() and reflection never expose it; serialize() throws.
 *
 * @property-read string $successIndicator Deprecated alias of successIndicator().
 */
final class Session implements \JsonSerializable
{
    /** @var \WeakMap<self, string>|null */
    private static ?\WeakMap $vault = null;

    public function __construct(
        public readonly string $sessionId,
        public readonly ?string $sessionVersion,
        #[\SensitiveParameter]
        string $successIndicator,
        public readonly ?string $checkoutMode,
        public readonly string $checkoutScriptUrl,
    ) {
        self::vault()[$this] = $successIndicator;
    }

    /**
     * Persist server-side with the payment attempt, then compare with
     * Client::verifyReturn(). Never send it to the browser.
     */
    public function successIndicator(): string
    {
        return self::vault()[$this] ?? throw new \LogicException('The checkout session lost its success indicator.');
    }

    public function __get(string $name): string
    {
        if ($name === 'successIndicator') {
            return $this->successIndicator();
        }

        throw new \LogicException('Undefined property '.self::class.'::$'.$name);
    }

    public function __isset(string $name): bool
    {
        return $name === 'successIndicator';
    }

    public function __set(string $name, mixed $value): never
    {
        throw new \LogicException('Checkout sessions are immutable.');
    }

    /** @return array<string, string|null> */
    public function __debugInfo(): array
    {
        return [
            'sessionId' => $this->sessionId,
            'sessionVersion' => $this->sessionVersion,
            'successIndicator' => '[redacted]',
            'checkoutMode' => $this->checkoutMode,
            'checkoutScriptUrl' => $this->checkoutScriptUrl,
        ];
    }

    /** @return array<string, string|null> */
    public function jsonSerialize(): array
    {
        return [
            'sessionId' => $this->sessionId,
            'sessionVersion' => $this->sessionVersion,
            'checkoutMode' => $this->checkoutMode,
            'checkoutScriptUrl' => $this->checkoutScriptUrl,
        ];
    }

    /** @return array<string, mixed> */
    public function __serialize(): array
    {
        throw new \LogicException('Checkout sessions hold the success indicator and cannot be serialized.');
    }

    /** @param array<string, mixed> $data */
    public function __unserialize(array $data): void
    {
        throw new \LogicException('Checkout sessions cannot be unserialized.');
    }

    public function __clone()
    {
        throw new \LogicException('Checkout sessions cannot be cloned.');
    }

    /** @return \WeakMap<self, string> */
    private static function vault(): \WeakMap
    {
        return self::$vault ??= new \WeakMap;
    }
}
