# Changelog

All notable changes to `appforge-solution/laravel-cib-payment` are documented here. The package follows [Semantic Versioning](https://semver.org/); `0.x` releases may change the public API.

## Unreleased

### Security

- `Session` keeps the success indicator and `Account` keeps the API password and webhook secret in a private `WeakMap` vault. `var_dump()`, `print_r()`, `var_export()`, Symfony VarDumper and `json_encode()` never expose them; `serialize()`, `unserialize()` and `clone` throw `LogicException`.
- `Client::formatAmount()` (and every operation taking an amount) rejects floats with more precision than the currency allows, such as `1.0000001` HUF or `19.9500001` EUR, instead of rounding them.

### Changed

- `Session::successIndicator()` replaces the `successIndicator` property. Reading `$session->successIndicator` still works as a deprecated alias.
- With a single merchant configured, `forCurrency()` returns it for every supported currency. With several merchants, an unmapped currency still fails closed.
- PHPStan level 10 now covers `tests/`; `phpunit.xml` fails on deprecations; Composer `check`, `lint`, `format`, `analyse` and `test` scripts.

### Documentation

- README checkout passes `?order=` in `returnUrl`, webhooks are verified per merchant and recorded before acknowledging, HUF and EUR examples use separate order and transaction IDs, and the multi-currency `.env` example routes currencies explicitly.
- Fixed `llms.txt` and skill anchors.

## 0.1.0

- CIB PayNow Hosted Checkout (`INITIATE_CHECKOUT`), return and webhook verification, order and transaction retrieval, capture, refund and void over MPGS REST v100.
- Laravel 11, 12 and 13 provider, facade and `config:cache`-safe configuration; multi-account and multi-currency routing.
