<?php

declare(strict_types=1);

namespace AppForge\CibPayment;

final readonly class Session
{
    public function __construct(
        public string $sessionId,
        public ?string $sessionVersion,
        #[\SensitiveParameter]
        public string $successIndicator,
        public ?string $checkoutMode,
        public string $checkoutScriptUrl,
    ) {}

    /** @return array<string, mixed> */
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
}
