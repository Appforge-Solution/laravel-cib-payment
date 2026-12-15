<?php

declare(strict_types=1);

use AppForge\CibPayment\Account;
use AppForge\CibPayment\Client;
use AppForge\CibPayment\Session;
use PHPUnit\Framework\TestCase;
use Symfony\Component\VarDumper\Cloner\VarCloner;
use Symfony\Component\VarDumper\Dumper\CliDumper;

final class SecretsTest extends TestCase
{
    private const PASSWORD = 'api-password-must-not-leak';

    private const SECRET = 'webhook-secret-0123456789abcdefg';

    private const INDICATOR = 'success-indicator-must-not-leak';

    public function test_account_credentials_never_leak(): void
    {
        $account = new Account('TEST-merchant', self::PASSWORD, self::SECRET);
        $client = new Client($account, ['eur' => new Account('TEST-eur', self::PASSWORD, self::SECRET)]);

        foreach ([$account, $client] as $subject) {
            $dump = $this->dumps($subject);
            self::assertStringNotContainsString(self::PASSWORD, $dump);
            self::assertStringNotContainsString(self::SECRET, $dump);
            self::assertStringNotContainsString(base64_encode('merchant.TEST-merchant:'.self::PASSWORD), $dump);
        }
        self::assertStringContainsString('[redacted]', print_r($account, true));
        self::assertSame('{"merchantId":"TEST-merchant","sandbox":false}', json_encode($account));
        self::assertTrue($account->matches(self::SECRET));
        self::assertSame('x [redacted] y', $account->redact('x '.self::PASSWORD.' y'));

        $this->assertSerializeThrows($account);
        $this->assertSerializeThrows($client);
    }

    public function test_session_success_indicator_never_leaks(): void
    {
        $session = new Session('SESSION-1', 'v1', self::INDICATOR, 'WEBSITE', 'https://example.org/checkout.min.js');

        $dump = $this->dumps($session);
        self::assertStringNotContainsString(self::INDICATOR, $dump);
        self::assertStringContainsString('SESSION-1', $dump);
        self::assertSame(self::INDICATOR, $session->successIndicator());
        self::assertSame(
            '{"sessionId":"SESSION-1","sessionVersion":"v1","checkoutMode":"WEBSITE","checkoutScriptUrl":"https:\/\/example.org\/checkout.min.js"}',
            json_encode($session),
        );
        $this->assertSerializeThrows($session);
    }

    public function test_symfony_var_dumper_never_sees_secrets(): void
    {
        if (! class_exists(VarCloner::class)) {
            self::markTestSkipped('symfony/var-dumper is not installed');
        }
        $session = new Session('SESSION-1', null, self::INDICATOR, null, 'https://example.org/checkout.min.js');
        $account = new Account('TEST-merchant', self::PASSWORD, self::SECRET);

        $output = '';
        $dumper = new CliDumper(static function (string $line) use (&$output): void {
            $output .= $line."\n";
        });
        $dumper->setColors(false);
        $dumper->dump((new VarCloner)->cloneVar([$session, $account]));

        self::assertStringContainsString('SESSION-1', $output);
        self::assertStringNotContainsString(self::INDICATOR, $output);
        self::assertStringNotContainsString(self::PASSWORD, $output);
        self::assertStringNotContainsString(self::SECRET, $output);
    }

    public function test_secret_holders_cannot_be_cloned(): void
    {
        $this->expectException(LogicException::class);
        $copy = clone new Account('TEST-merchant', self::PASSWORD);
        self::fail('cloned '.$copy->merchantId);
    }

    private function dumps(object $subject): string
    {
        ob_start();
        var_dump($subject);
        $varDump = (string) ob_get_clean();

        return $varDump
            .print_r($subject, true)
            .var_export((array) $subject, true)
            .json_encode($subject)
            .json_encode((array) $subject);
    }

    private function assertSerializeThrows(object $subject): void
    {
        try {
            $serialized = serialize($subject);
            self::fail('Serialized secret holder: '.$serialized);
        } catch (LogicException $e) {
            self::assertStringNotContainsString(self::PASSWORD, $e->getMessage());
            self::assertStringNotContainsString(self::INDICATOR, $e->getMessage());
        }
    }
}
