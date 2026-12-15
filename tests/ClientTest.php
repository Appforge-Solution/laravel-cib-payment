<?php

declare(strict_types=1);

use AppForge\CibPayment\Account;
use AppForge\CibPayment\Client;
use AppForge\CibPayment\GatewayException;
use AppForge\CibPayment\Status;
use PHPUnit\Framework\TestCase;

final class ClientTest extends TestCase
{
    private const SECRET = '0123456789abcdef0123456789abcdef';

    public function test_gateway(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        if ($socket === false) {
            self::fail('Cannot reserve a local port');
        }
        $addr = stream_socket_get_name($socket, false);
        fclose($socket);
        if ($addr === false) {
            self::fail('Cannot read the reserved local port');
        }
        $process = proc_open([PHP_BINARY, '-S', $addr, __DIR__.'/router.php'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if ($process === false) {
            self::fail('Cannot start the fixture gateway');
        }
        try {
            for ($i = 0; $i < 100; $i++) {
                $ready = @stream_socket_client('tcp://'.$addr);
                if ($ready) {
                    fclose($ready);
                    break;
                }
                usleep(20000);
            }
            $client = new Client(new Account('main', 'fixture-password', self::SECRET), ['eu' => new Account('TEST/eu', 'fixture-password', self::SECRET)], ['EUR' => 'eu'], "http://$addr/proxy/", 99);
            $c = $client->forCurrency('EUR');
            self::assertTrue($c->isSandbox());
            self::assertFalse($client->isSandbox());
            ob_start();
            var_dump($client);
            $dump = ob_get_clean().print_r($client, true).json_encode($client);
            self::assertStringNotContainsString('fixture-password', $dump);
            self::assertStringNotContainsString(self::SECRET, $dump);
            $session = $c->initiateCheckout('A/B', 12.3, 'EUR', 'Example', 'https://example.org/return', 'AUTHORIZE', 'https://example.org', 'https://example.org/cancel', 'https://example.org/timeout', 'hu_HU', 'Order', 'r');
            self::assertSame('S', $session->sessionId);
            self::assertSame('v', $session->sessionVersion);
            self::assertSame('WEBSITE', $session->checkoutMode);
            self::assertSame("http://$addr/proxy/static/checkout/checkout.min.js", $session->checkoutScriptUrl);
            self::assertTrue(Client::verifyReturn($session->successIndicator(), 'expected'));
            self::assertSame('expected', $session->successIndicator, 'Deprecated property alias keeps working');
            $order = $c->retrieveOrder('A/B');
            self::assertSame(Status::PartiallyCaptured, $order->status);
            self::assertSame('12.30', $order->totalAuthorizedAmount);
            self::assertSame('10', $order->totalCapturedAmount);
            self::assertSame('0', $order->totalRefundedAmount);
            self::assertSame('t/1', $order->transactions[0]->transaction->id);
            self::assertSame('APPROVED', $c->retrieveTransaction('A/B', 't/1')->gatewayCode);
            self::assertSame('CAPTURE', $c->capture('A/B', 't/2', 10, 'EUR', 'r')->transaction->type);
            self::assertSame('REFUND', $c->refund('A/B', 't/3', 10, 'EUR', 't/2', 'r')->transaction->type);
            self::assertSame('VOID', $c->void('A/B', 't/4', 't/2')->transaction->type);
            foreach (['error' => 400, 'redirect' => 307, 'bad' => 0] as $path => $status) {
                try {
                    $c->retrieveOrder($path);
                    self::fail('Missing exception');
                } catch (GatewayException $error) {
                    self::assertSame($status, $error->status);
                    if ($status === 400) {
                        self::assertSame('INVALID_REQUEST', $error->cause);
                        self::assertSame('[redacted] [redacted]', $error->explanation);
                        self::assertSame('order.amount', $error->field);
                        self::assertSame('INVALID', $error->validationType);
                    }
                }
            }
            $purchase = $c->initiateCheckout('B', 14900, 'HUF', 'Example', 'https://example.org/return');
            self::assertSame('HUF-SESSION', $purchase->sessionId);
            self::assertNull($purchase->sessionVersion);
            try {
                $c->retrieveOrder('envelope');
                self::fail('Gateway error returned as success');
            } catch (GatewayException $e) {
                self::assertSame(200, $e->status);
                self::assertSame('SERVER_FAILED', $e->cause);
            }
        } finally {
            proc_terminate($process);
            proc_close($process);
        }
    }

    public function test_verification(): void
    {
        self::assertFalse(Client::verifyReturn('', ''));
        self::assertFalse(Client::verifyReturn('abc', 'bad'));
        $c = new Client(new Account('main', 'fixture', self::SECRET, true));
        self::assertTrue($c->isSandbox());
        $h = ['x-notification-secret' => [self::SECRET], 'X-Notification-Id' => '001', 'X-Notification-Attempt' => '2'];
        $body = '{"order":{"id":"a"},"transaction":{"id":"t"},"result":"SUCCESS"}';
        $n = $c->verifyWebhook($h, $body);
        self::assertSame('001', $n->notificationId);
        self::assertSame(2, $n->attempt);
        self::assertSame('t', $n->transaction->id);
        foreach ([[$h, 'bad'], [$h, '{"order":42,"transaction":{"id":"a"},"result":"SUCCESS"}'], [array_replace($h, ['X-Notification-Attempt' => '-1']), $body], [[], $body], [$h + ['X-Notification-Secret' => self::SECRET], $body], [['x-notification-secret' => 'bad'], $body]] as [$headers,$event]) {
            try {
                $c->verifyWebhook($headers, $event);
                self::fail('Invalid webhook');
            } catch (GatewayException $e) {
                self::assertSame('INVALID_WEBHOOK', $e->cause);
            }
        }
        $this->expectException(InvalidArgumentException::class);
        new Account('id', 'fixture', 'short');
    }

    public function test_amounts(): void
    {
        foreach ([0, -1, 1.1, '0', '-1', '1.1', '1e3', '1,5', ' 1', '1.', '1.000', '1000000000001', NAN, INF] as $invalid) {
            try {
                Client::formatAmount($invalid, 'HUF');
                self::fail('Invalid amount');
            } catch (InvalidArgumentException $e) {
                self::assertNotEmpty($e->getMessage());
            }
        }
        self::assertSame('14900', Client::formatAmount(14900, 'HUF'));
        self::assertSame('14900', Client::formatAmount(14900.0, 'HUF'));
        self::assertSame('1', Client::formatAmount('001.00', 'HUF'));
        self::assertSame('12.30', Client::formatAmount(12.3, 'EUR'));
        self::assertSame('19.95', Client::formatAmount(19.95, 'EUR'));
        self::assertSame('0.10', Client::formatAmount(0.1, 'USD'));
        self::assertSame('99999999999.99', Client::formatAmount(99999999999.99, 'EUR'));
        $this->expectException(InvalidArgumentException::class);
        Client::segment('..');
    }

    public function test_excess_precision_is_rejected_not_rounded(): void
    {
        $cases = [
            [1.0000001, 'HUF'],
            [14900.000001, 'HUF'],
            [1.5, 'HUF'],
            [19.9500001, 'EUR'],
            [19.955, 'EUR'],
            [0.1 + 0.2, 'EUR'],
            [0.001, 'USD'],
            [-19.95, 'EUR'],
            ['19.9500001', 'EUR'],
            ['1.0000001', 'HUF'],
        ];
        foreach ($cases as [$amount, $currency]) {
            try {
                $formatted = Client::formatAmount($amount, $currency);
                self::fail(sprintf('%s %s was silently formatted as %s', var_export($amount, true), $currency, $formatted));
            } catch (InvalidArgumentException $e) {
                self::assertStringContainsString('amount', $e->getMessage());
            }
        }
        self::assertSame('59.85', Client::formatAmount(round(19.95 * 3, 2), 'EUR'));
    }

    public function test_for_currency_routing(): void
    {
        $single = new Client(new Account('main', 'fixture'));
        foreach (['HUF', 'EUR', 'USD'] as $currency) {
            self::assertFalse($single->forCurrency($currency)->isSandbox(), 'A single merchant serves every currency');
        }

        $multi = new Client(new Account('main', 'fixture'), ['huf' => new Account('TEST-huf', 'fixture')]);
        self::assertTrue($multi->forCurrency('HUF')->isSandbox());
        $this->expectException(InvalidArgumentException::class);
        $multi->forCurrency('EUR');
    }
}
