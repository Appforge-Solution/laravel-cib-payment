# CIB Bank PayNow Payment Gateway for Laravel and PHP

[![CI](https://github.com/Appforge-Solution/laravel-cib-payment/actions/workflows/ci.yml/badge.svg)](https://github.com/Appforge-Solution/laravel-cib-payment/actions/workflows/ci.yml)
[![PHP 8.2–8.5](https://img.shields.io/badge/PHP-8.2--8.5-777BB4.svg)](composer.json)
[![Laravel 11 | 12 | 13](https://img.shields.io/badge/Laravel-11%20%7C%2012%20%7C%2013-FF2D20.svg)](composer.json)
[![PHPStan level 10](https://img.shields.io/badge/PHPStan-level%2010-2a5ea7.svg)](phpstan.neon)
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

$orderId = 'order-1001';

$session = CibPayment::forCurrency('HUF')->initiateCheckout(
    orderId: $orderId,
    amount: 14900,
    currency: 'HUF',
    merchantName: config('app.name'),
    returnUrl: route('payments.cib.return', ['order' => $orderId]), // the return route looks the attempt up by ?order=
);

PaymentAttempt::create([
    'order_id' => $orderId,
    'currency' => 'HUF',
    'amount' => 14900,
    'success_indicator' => $session->successIndicator(), // server-side only
]);

// Pass $session->sessionId and $session->checkoutScriptUrl to your Blade/Inertia view.
```

With a single merchant configured, `forCurrency()` returns it for HUF, EUR and USD. With several merchants, see [multi-currency configuration](#multi-account--multi-currency-configuration).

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

Keep `$session->successIndicator()` and gateway credentials strictly on the server. `Session` and `Account` redact them from `var_dump()`, `print_r()`, Symfony VarDumper and `json_encode()`, and refuse `serialize()` with a `LogicException`.

### 2. Verify Browser Return & Server Webhook

Handle the browser return and the server-to-server webhook on separate routes (exempt the webhook route from CSRF):

```php
use AppForge\CibPayment\Client;
use AppForge\CibPayment\Facades\CibPayment;
use AppForge\CibPayment\GatewayException;
use Illuminate\Http\Request;

// Return route: ?order= comes from the returnUrl above. Browser feedback only.
Route::get('/payments/cib/return', function (Request $request) {
    $attempt = PaymentAttempt::where('order_id', $request->string('order')->value())->firstOrFail();

    abort_unless(
        Client::verifyReturn($attempt->success_indicator, $request->query('resultIndicator')),
        400,
    );

    // Same merchant that created the session, then reconcile before fulfilling.
    $order = CibPayment::forCurrency($attempt->currency)->retrieveOrder($attempt->order_id);

    return view('payments.result', ['order' => $order]);
})->name('payments.cib.return');

// Server webhook route, one URL per merchant (exempt from CSRF).
// Register https://shop.example/webhooks/cib/huf for the HUF merchant, .../eur for EUR.
Route::post('/webhooks/cib/{merchant}', function (Request $request, string $merchant) {
    try {
        $event = CibPayment::forAccount($merchant)   // verify with THIS merchant's secret
            ->verifyWebhook($request->headers->all(), $request->getContent());
    } catch (GatewayException|InvalidArgumentException) {
        abort(400);
    }

    // Record durably BEFORE acknowledging: a 2xx stops the gateway's retries.
    $record = CibWebhookEvent::firstOrCreate(
        ['merchant' => $merchant, 'notification_id' => $event->notificationId ?? hash('sha256', $request->getContent())],
        ['order_id' => $event->order?->id, 'payload' => $request->getContent()],
    );

    if ($record->wasRecentlyCreated) {
        // The job calls retrieveOrder() on the same merchant and fulfills once, in a DB transaction.
        ReconcileCibOrder::dispatch($merchant, $event->order?->id);
    }

    return response()->noContent();
})->whereIn('merchant', ['default', 'huf', 'eur'])->name('webhooks.cib');
```

### 3. Transactions (Retrieve, Capture, Refund, Void)

Pass positive numeric amounts (`int`, `float`, or exact decimal strings). HUF requires whole forints; EUR and USD allow up to 2 decimal places:

```php
use AppForge\CibPayment\Facades\CibPayment;

// HUF order on the HUF merchant
$huf     = CibPayment::forCurrency('HUF');
$order   = $huf->retrieveOrder('order-1001');
$tx      = $huf->retrieveTransaction('order-1001', 'auth-1001');
$capture = $huf->capture('order-1001', 'capture-1001', 14900, 'HUF', 'invoice-1001');
$void    = $huf->void('order-1002', 'void-1002', 'auth-1002'); // cancel another, uncaptured authorization

// EUR order on the EUR merchant: its own order and transaction IDs
$refund  = CibPayment::forCurrency('EUR')->refund('order-2001', 'refund-2001', 19.95, 'EUR', 'capture-2001', 'return-2001');
```

Floats must already be exact: `19.9500001` (EUR) or `1.0000001` (HUF) throws `InvalidArgumentException` instead of being rounded. Round explicitly (`round($total, 2)`) if that is what you mean.

Use `operation: 'AUTHORIZE'` in `initiateCheckout()` for two-step authorize-then-capture flows. `GatewayException` exposes `status`, `cause`, `explanation`, `field`, and `validationType`.

## Multi-Account & Multi-Currency Configuration

Configure one terminal per currency in `.env` (blank accounts are ignored automatically). The webhook secret is the 32-character notification secret from Merchant Administration:

```dotenv
CIB_HUF_MERCHANT_ID=TEST_HUF_01
CIB_HUF_API_PASSWORD=huf-api-password
CIB_HUF_WEBHOOK_SECRET=huf-notification-secret-32-chars
CIB_HUF_SANDBOX=true

CIB_EUR_MERCHANT_ID=TEST_EUR_01
CIB_EUR_API_PASSWORD=eur-api-password
CIB_EUR_WEBHOOK_SECRET=eur-notification-secret-32-chars
CIB_EUR_SANDBOX=true

# Route currencies to the named accounts above
CIB_HUF_ACCOUNT=huf
CIB_EUR_ACCOUNT=eur
```

`CibPayment::forCurrency('HUF')` then uses the `huf` merchant and `forCurrency('EUR')` the `eur` merchant; `forAccount('eur')` selects one by name. When several merchants are configured, an unmapped currency (here `USD`) fails closed with `InvalidArgumentException` instead of falling back to another terminal. `CIB_BASE_URL` and `CIB_VERSION` default to `https://cibpaynow.gateway.mastercard.com` and `100`.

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
composer check   # Pint, PHPStan level 10 (src, config, tests), PHPUnit
```

See [security guidance](SECURITY.md), the [changelog](CHANGELOG.md) and [llms.txt](llms.txt). Install the AI coding skill with:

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
