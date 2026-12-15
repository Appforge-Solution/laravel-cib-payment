---
name: laravel-cib-payment
description: Integrate or troubleshoot CIB Bank PayNow Hosted Checkout, MPGS REST transactions, browser returns and webhooks in PHP and Laravel using appforge-solution/laravel-cib-payment.
---

# CIB PayNow integration

Read the [SDK examples](https://github.com/Appforge-Solution/laravel-cib-payment#quickstart) and [request fixtures](https://github.com/Appforge-Solution/laravel-cib-payment/blob/main/tests/gateway.json) for the installed version.

- Start with `appforge-solution/laravel-cib-payment`. PHP 8.2–8.5 with cURL. Laravel 11, 12 and 13 are optional. Resolve the existing client through the framework when available.
- Select `forAccount()` or `forCurrency()` from trusted local configuration. Use the same scoped merchant on return, webhook and transaction routes. Sandbox testing requires CIB-issued TEST credentials.
- Use `initiateCheckout`, `Client::verifyReturn`, `verifyWebhook`, `retrieveOrder`, `retrieveTransaction`, `capture`, `refund`, `void`. Use `operation: 'AUTHORIZE'` to authorize first. `GatewayException` exposes `status`, `cause`, `explanation`, `field` and `validationType`. Local validation throws `InvalidArgumentException`. Order status uses `Status` and preserves `rawStatus` for unknown values. Amounts are decimal strings.
- Calculate the amount server-side in whole HUF or exact EUR/USD decimals. Save a unique payment attempt and its success indicator before returning the session ID. Load the SDK script and call `Checkout.configure({ session: { id } })`.
- Treat resultIndicator as browser feedback. Verify X-Notification-Secret before handling webhook data. Deduplicate notifications and reconcile order ID, currency, captured amount and refunds against the local attempt. Fulfill once inside a database transaction.
- Persist a fresh transaction ID for each financial operation. A refund or void target identifies the earlier transaction. Resolve ambiguous outcomes by retrieving it and the order before any retry.
- Exercise invalid secrets, duplicate deliveries, mismatched totals and partial captures with local fixtures. Run `composer install && vendor/bin/phpunit tests` in the SDK checkout. Avoid live financial operations during verification.
