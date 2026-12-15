# CIB Bank PayNow Payment Gateway for Laravel and PHP

[![CI](https://github.com/Appforge-Solution/laravel-cib-payment/actions/workflows/ci.yml/badge.svg)](https://github.com/Appforge-Solution/laravel-cib-payment/actions/workflows/ci.yml)
[![PHP 8.2–8.5](https://img.shields.io/badge/PHP-8.2--8.5-777BB4.svg)](composer.json)
[![Laravel 11 | 12 | 13](https://img.shields.io/badge/Laravel-11%20%7C%2012%20%7C%2013-FF2D20.svg)](composer.json)
[![MIT](https://img.shields.io/badge/license-MIT-blue)](LICENSE)

Accept Hungarian and international card payments through **CIB Bank PayNow Hosted Checkout** (Mastercard Payment Gateway Services — MPGS REST v100) in **Laravel 11, 12, and 13** or standalone **PHP 8.2–8.5** with native cURL.

- Full lifecycle: `initiateCheckout`, `verifyReturn`, `verifyWebhook`, `retrieveOrder`, `retrieveTransaction`, `capture`, `refund`, and `void`.
- Native Laravel auto-discovery (`CibPaymentServiceProvider` + `CibPayment` facade + `config/cib-payment.php`), 100% compatible with `php artisan config:cache`.
- Ergonomic numeric amounts (`14900`, `19.95`) — accepts `int`, `float`, or exact decimal strings, with strict currency precision validation (whole forints for HUF, up to 2 decimals for EUR/USD).
- Multi-account & multi-currency routing (`forAccount()`, `forCurrency()`), constant-time return & webhook verification, and credential redaction in exceptions and dumps.

## Installation (Laravel)

```sh
composer require appforge-solution/laravel-cib-payment
php artisan vendor:publish --tag=cib-payment-config
```

Laravel discovers `CibPaymentServiceProvider` and the `CibPayment` facade automatically. Add your CIB PayNow credentials to `.env`:

```dotenv
CIB_MERCHANT_ID=TEST123456
CIB_API_PASSWORD=your-api-password
CIB_WEBHOOK_SECRET=your-32-char-notification-secret
CIB_SANDBOX=true
```

All configuration is read exclusively from `config/cib-payment.php` via Laravel's config repository — `env()` is never called at runtime, so `php artisan config:cache` works out of the box. Refresh cached config (`php artisan config:clear && php artisan config:cache`) after updating credentials.

## Quickstart (Laravel)

### 1. Start Hosted Checkout

Use the `CibPayment` facade or inject `AppForge\CibPayment\Client` in your controller:

```php
use AppForge\CibPayment\Facades\CibPayment;

$session = CibPayment::initiateCheckout(
    orderId: 'order-42',
    amount: 14900,
    currency: 'HUF',
    merchantName: config('app.name'),
    returnUrl: route('payments.cib.return'),
);

// Persist $session->successIndicator with your local payment attempt.
// Pass $session->sessionId and $session->checkoutScriptUrl to your Blade/Inertia view.
```

Load the Hosted Checkout script using `$session->checkoutScriptUrl` and open the payment page:

```html
<script src="https://cibpaynow.gateway.mastercard.com/static/checkout/checkout.min.js"></script>
<script>
  function openCheckout(sessionId) {
    Checkout.configure({ session: { id: sessionId } })
    Checkout.showPaymentPage()
  }
</script>
```

Keep `$session->successIndicator` and gateway credentials strictly on the server.

### 2. Verify Browser Return & Server Webhook

Handle the browser return and the server-to-server webhook on separate routes (exempt the webhook route from CSRF):

```php
use AppForge\CibPayment\Client;
use AppForge\CibPayment\Facades\CibPayment;
use AppForge\CibPayment\GatewayException;
use Illuminate\Http\Request;

// Return route (browser feedback only — reconcile before fulfilling)
Route::get('/payments/cib/return', function (Request $request) {
    $attempt = PaymentAttempt::where('order_id', $request->string('order'))->firstOrFail();

    abort_unless(
        Client::verifyReturn($attempt->success_indicator, $request->query('resultIndicator')),
        400,
    );

    $order = CibPayment::forCurrency($attempt->currency)->retrieveOrder($attempt->order_id);

    return view('payments.result', ['order' => $order]);
})->name('payments.cib.return');

// Server webhook route (exempt from CSRF)
Route::post('/webhooks/cib', function (Request $request) {
    try {
        $event = CibPayment::verifyWebhook($request->headers->all(), $request->getContent());
    } catch (GatewayException) {
        abort(400);
    }

    // Reconcile via retrieveOrder() and fulfill atomically & idempotently.
    return response()->noContent();
});
```

### 3. Transactions (Retrieve, Capture, Refund, Void)

Pass positive numeric amounts (`int`, `float`, or exact decimal strings). HUF requires whole forints; EUR and USD allow up to 2 decimal places:

```php
use AppForge\CibPayment\Facades\CibPayment;

$order   = CibPayment::retrieveOrder('order-42');
$tx      = CibPayment::retrieveTransaction('order-42', 'auth-1');
$capture = CibPayment::capture('order-42', 'cap-1', 14900, 'HUF', 'invoice-42');
$refund  = CibPayment::forCurrency('EUR')->refund('order-42', 'ref-1', 19.95, 'EUR', 'cap-1', 'return-42');
$void    = CibPayment::void('order-42', 'void-1', 'auth-1');
```

Use `operation: 'AUTHORIZE'` in `initiateCheckout()` for two-step authorize-then-capture flows. `GatewayException` exposes `status`, `cause`, `explanation`, `field`, and `validationType`.

## Multi-Account & Multi-Currency Configuration

Configure dedicated terminals per currency in `.env` or directly in `config/cib-payment.php` (blank accounts are ignored automatically):

```dotenv
CIB_HUF_MERCHANT_ID=TEST_HUF_01
CIB_HUF_API_PASSWORD=...
CIB_HUF_WEBHOOK_SECRET=...

CIB_EUR_MERCHANT_ID=TEST_EUR_01
CIB_EUR_API_PASSWORD=...
CIB_EUR_WEBHOOK_SECRET=...

CIB_VERSION=100
CIB_BASE_URL=https://cibpaynow.gateway.mastercard.com
```

Select a scoped client with `CibPayment::forCurrency('EUR')` or `CibPayment::forAccount('eur')`. Missing accounts fail closed.

## Reconciliation & Security Checklist

1. Compare `resultIndicator` against your stored `successIndicator` using `Client::verifyReturn()` (constant-time `hash_equals`). Never fulfill solely from a browser redirect.
2. Verify `X-Notification-Secret` with `verifyWebhook()` before trusting any webhook payload. Deduplicate deliveries using `notificationId`.
3. Before fulfilling, call `retrieveOrder()` under the same merchant account and verify order ID, currency, status, and captured/refunded totals against local records.
4. On timeouts or transport failures, call `retrieveTransaction()` / `retrieveOrder()` before sending any retry.

## Standalone PHP (without Laravel)

When using the package outside Laravel, pass credentials directly from your application's configuration loader:

```php
use AppForge\CibPayment\Account;
use AppForge\CibPayment\Client;

$client = new Client(new Account(
    merchantId: $config['cib']['merchant_id'],
    apiPassword: $config['cib']['api_password'],
    webhookSecret: $config['cib']['webhook_secret'],
));

$session = $client->initiateCheckout(
    orderId: 'order-42',
    amount: 14900,
    currency: 'HUF',
    merchantName: 'Example Shop',
    returnUrl: 'https://example.org/payments/return',
);
```

In Laravel applications, always use `config/cib-payment.php` and the `CibPayment` facade / DI container so `php artisan config:cache` continues to work reliably.

## Development & Testing

```sh
composer install
vendor/bin/pint --test src config tests
vendor/bin/phpstan analyse
vendor/bin/phpunit tests
```

See [security guidance](SECURITY.md) and [the integration index](llms.txt). Install the AI coding skill with:

```sh
npx skills add Appforge-Solution/laravel-cib-payment
```

### Official Gateway References

[Initiate Checkout](https://cibpaynow.gateway.mastercard.com/api/documentation/apiDocumentation/rest-json/version/100/operation/Hosted%20Checkout%3A%20Initiate%20Checkout.html) · [Retrieve Order](https://cibpaynow.gateway.mastercard.com/api/documentation/apiDocumentation/rest-json/version/100/operation/Transaction%3A%20%20Retrieve%20Order.html) · [CIB gateway authentication](https://cibpaynow.gateway.mastercard.com/api/documentation/integrationGuidelines/directPayment/sendTransactionRequest.html?locale=en_US)

### More AppForge Packages

- CIB PayNow SDKs: [Go / Laravel Go](https://github.com/Appforge-Solution/laravel-go-cib-payment) · [Rust / Laravel Rust](https://github.com/Appforge-Solution/laravel-rust-cib-payment)
- OTP SimplePay v2: [PHP / Laravel](https://github.com/Appforge-Solution/laravel-simplepay) · [Go](https://github.com/Appforge-Solution/laravel-go-simplepay) · [Rust](https://github.com/Appforge-Solution/laravel-rust-simplepay)
- Hungarian shipping carriers (GLS, MPL, Foxpost, Packeta): [PHP / Laravel](https://github.com/Appforge-Solution/laravel-hu-carriers) · [Go](https://github.com/Appforge-Solution/laravel-go-hu-carriers) · [Rust](https://github.com/Appforge-Solution/laravel-rust-hu-carriers)

---

<sub>Maintained by [AppForge Solution Kft.](https://appforge.hu) — custom enterprise ERP, e-commerce, and production AI engineering in Budapest & the EU.</sub>
