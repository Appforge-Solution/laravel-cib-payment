---
name: laravel-cib-payment
description: Integrate or troubleshoot CIB Bank PayNow Hosted Checkout, MPGS REST transactions, browser returns and webhooks in PHP and Laravel using appforge-solution/laravel-cib-payment.
---

# CIB PayNow integration

Read the [SDK examples](https://github.com/Appforge-Solution/laravel-cib-payment#quickstart-laravel) and [request fixtures](https://github.com/Appforge-Solution/laravel-cib-payment/blob/main/tests/gateway.json) for the installed version.

- Start with `appforge-solution/laravel-cib-payment`. Publish config with `php artisan vendor:publish --tag=cib-payment-config` and resolve via `CibPayment` facade or DI `Client`. Never call `getenv()` or `env()` in Laravel runtime code (breaks `php artisan config:cache`).
- Select `forAccount()` or `forCurrency()` from `config/cib-payment.php`. Use the same scoped merchant on return, webhook and transaction routes. Sandbox testing requires CIB-issued TEST credentials.
- Use `initiateCheckout`, `Client::verifyReturn`, `verifyWebhook`, `retrieveOrder`, `retrieveTransaction`, `capture`, `refund`, `void`. Pass numeric amounts (`14900`, `19.95` — `int|float|string` accepted; whole forints for HUF, max 2 decimals for EUR/USD; floats with excess precision such as `19.9500001` throw instead of rounding). Use `operation: 'AUTHORIZE'` to authorize first. `GatewayException` exposes `status`, `cause`, `explanation`, `field` and `validationType`. Local validation throws `InvalidArgumentException`. Order status uses `Status` and preserves `rawStatus` for unknown values.
- Calculate the amount server-side in whole HUF or exact EUR/USD decimals. Put the order ID in the `returnUrl` query (`route('payments.cib.return', ['order' => $orderId])`). Save a unique payment attempt and `$session->successIndicator()` before returning the session ID. Load the SDK script and call `Checkout.configure({ session: { id } })`.
- Treat resultIndicator as browser feedback. Use one webhook URL per merchant and verify X-Notification-Secret with `forAccount($merchant)->verifyWebhook()`. Record the notification durably before answering 2xx. Deduplicate notifications and reconcile order ID, currency, captured amount and refunds against the local attempt. Fulfill once inside a database transaction.
- Persist a fresh transaction ID for each financial operation. A refund or void target identifies the earlier transaction. Resolve ambiguous outcomes by retrieving it and the order before any retry.
- Exercise invalid secrets, duplicate deliveries, mismatched totals and partial captures with local fixtures. Run `composer install && vendor/bin/phpunit tests` in the SDK checkout. Avoid live financial operations during verification.
