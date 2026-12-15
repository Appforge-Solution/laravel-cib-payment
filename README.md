# CIB Bank PayNow payment gateway for PHP and Laravel

[![CI](https://github.com/Appforge-Solution/laravel-cib-payment/actions/workflows/ci.yml/badge.svg)](https://github.com/Appforge-Solution/laravel-cib-payment/actions/workflows/ci.yml)
![Runtime](https://img.shields.io/badge/PHP-8.2–8.5-777BB4)
[![MIT](https://img.shields.io/badge/license-MIT-blue)](LICENSE)

Accept Hungarian online payments through CIB PayNow Hosted Checkout. This independent SDK uses Mastercard Payment Gateway Services (MPGS) REST v100 to initiate purchases or authorizations, retrieve orders and transactions, capture funds, refund payments and void eligible transactions. Card details stay on the hosted payment page.

PHP 8.2–8.5 with cURL. Laravel 11, 12 and 13 are optional.

## Quickstart

Install from the package registry once published.

```sh
composer require appforge-solution/laravel-cib-payment
```

Set `CIB_MERCHANT_ID` and `CIB_API_PASSWORD` in your server environment. For webhook verification set `CIB_WEBHOOK_SECRET` to the 32-character notification secret configured in Merchant Administration. Start with a CIB-issued `TEST` merchant.

```php
<?php
require 'vendor/autoload.php';

use AppForge\CibPayment\{Account, Client};

$client = new Client(new Account(
    (string) getenv('CIB_MERCHANT_ID'),
    (string) getenv('CIB_API_PASSWORD'),
    (string) getenv('CIB_WEBHOOK_SECRET'),
));

$session = $client->initiateCheckout(
    orderId: 'order-42',
    amount: '14900',
    currency: 'HUF',
    merchantName: 'Example',
    returnUrl: 'https://example.org/payments/return',
);
// Persist $session->successIndicator with the local attempt.
// Send $session->sessionId to your checkout view.
```

Use a unique order ID for each payment attempt. Store the success indicator, order ID, account, currency and expected amount on the server. Pass the session ID to the browser using your framework's safe JSON encoder. Load the script from the SDK's checkout URL helper.

```html
<script src="https://cibpaynow.gateway.mastercard.com/static/checkout/checkout.min.js"></script>
<script>
  function openCheckout(id) {
    Checkout.configure({ session: { id } })
    Checkout.showPaymentPage()
  }
</script>
```

Call `openCheckout(id)` from your checkout action. Keep the success indicator and credentials out of page source.

## Framework integration

Laravel discovers `CibPaymentServiceProvider` automatically. Inject `AppForge\CibPayment\Client` or import `AppForge\CibPayment\Facades\CibPayment`. Publish the config with `php artisan vendor:publish --tag=cib-payment-config`. Refresh cached config after credential changes.

```php
$eur = $client->forCurrency('EUR');
$store = $client->forAccount('eu');
$matches = Client::verifyReturn($storedIndicator, $request->query('resultIndicator'));
$event = $client->verifyWebhook($request->headers->all(), $request->getContent());
```

Handle the return and webhook in separate routes. In standalone PHP use `getallheaders()` and `file_get_contents('php://input')`. A successful webhook check returns `Notification` with `notificationId`, `attempt`, `order`, `transaction` and `result`.

## Accounts and gateway settings

The provider reads the default credentials above. To route HUF through the default merchant and EUR through a dedicated account, set the following values and supply `CIB_EU_MERCHANT_ID`, `CIB_EU_API_PASSWORD` and the matching webhook secret separately.

```dotenv
CIB_ACCOUNTS=eu
CIB_HUF_ACCOUNT=default
CIB_EUR_ACCOUNT=eu
CIB_VERSION=100
CIB_BASE_URL=https://cibpaynow.gateway.mastercard.com
```

- List named accounts as comma-separated lowercase names. For each name use `CIB_<NAME>_MERCHANT_ID`, `API_PASSWORD`, `WEBHOOK_SECRET` and optional `SANDBOX` under the same prefix.
- Select a scoped client with `forAccount()` or `forCurrency()`. Currency selection looks for the configured mapping or the lowercase code (`huf`, `eur`, `usd`). Missing accounts fail closed. Keep using the selected client for callbacks and reconciliation.
- `isSandbox()` and `checkoutScriptUrl()` report the current mode and script URL. The `TEST` prefix or `CIB_SANDBOX=true` sets the sandbox indicator. A flag alone cannot turn live credentials into test credentials. Both profiles use the same host.
- The API root is `/api/rest/version/{version}/merchant/{merchantId}`. Only configure a trusted HTTPS proxy. Loopback HTTP is supported for local tests. The SDK supplies Basic authentication as `merchant.{merchantId}` with the API password and rejects redirects.

## Transactions

These are independent calls. Choose the operation for the current payment state. Use fresh transaction IDs for each write and persist them before sending the request.

```php
$order = $client->retrieveOrder('order-42');
$tx = $client->retrieveTransaction('order-42', 'auth-1');
$capture = $client->capture('order-42', 'cap-1', '14900', 'HUF', 'invoice-42');
$refund = $client->refund('order-42', 'ref-1', '900', 'HUF', 'cap-1', 'return-42');
$void = $client->void('order-42', 'void-1', 'auth-1');
```

Use `operation: 'AUTHORIZE'` to authorize first. `GatewayException` exposes `status`, `cause`, `explanation`, `field` and `validationType`. Local validation throws `InvalidArgumentException`. Order status uses `Status` and preserves `rawStatus` for unknown values. Amounts are decimal strings.

Pass positive major-unit amounts as decimal strings. HUF uses whole forints. EUR and USD use two decimal places. Scientific notation, negative values and excess precision are rejected. Compare monetary values with exact decimal arithmetic.

## Reconciliation and webhook delivery

1. Match the return route to the stored attempt and compare `resultIndicator` with the stored `successIndicator` in constant time. Use the result for browser feedback.
2. On the HTTPS notification route, verify `X-Notification-Secret` before using the payload. The verifier rejects missing or duplicate secrets and parses `X-Notification-Id` and `X-Notification-Attempt`. This is a shared header secret. Deduplicate deliveries and handle out-of-order events.
3. Before fulfillment, retrieve the order under the original merchant. Check the ID, currency, captured and refunded totals and status against local records. An authorization alone does not collect funds. Make fulfillment atomic and idempotent across both routes.
4. Check the transaction result even after HTTP success. On timeouts or unknown outcomes, retrieve the original transaction and order before considering another write. The SDK makes no application-level retries.

## Development

The [gateway fixtures](tests/gateway.json) drive local HTTP tests with synthetic credentials. Run from a source checkout.

```sh
composer install && vendor/bin/phpunit tests
```

See [security guidance](SECURITY.md) and [the integration index](llms.txt). Install the optional coding skill with `npx skills add Appforge-Solution/laravel-cib-payment`.

### Official gateway references

[Initiate Checkout](https://cibpaynow.gateway.mastercard.com/api/documentation/apiDocumentation/rest-json/version/100/operation/Hosted%20Checkout%3A%20Initiate%20Checkout.html) · [Retrieve Order](https://cibpaynow.gateway.mastercard.com/api/documentation/apiDocumentation/rest-json/version/100/operation/Transaction%3A%20%20Retrieve%20Order.html) · [CIB gateway authentication](https://cibpaynow.gateway.mastercard.com/api/documentation/integrationGuidelines/directPayment/sendTransactionRequest.html?locale=en_US)

### More AppForge packages

Other CIB SDKs · [Go and Laravel Go](https://github.com/Appforge-Solution/laravel-go-cib-payment) · [Rust and Laravel Rust](https://github.com/Appforge-Solution/laravel-rust-cib-payment)

[OTP SimplePay](https://github.com/Appforge-Solution/laravel-simplepay) · [Hungarian shipping carriers](https://github.com/Appforge-Solution/laravel-hu-carriers)

<sub>Maintained by [AppForge Solution Kft.](https://appforge.hu) — custom enterprise ERP, e-commerce, and production AI engineering in Budapest & the EU.</sub>
