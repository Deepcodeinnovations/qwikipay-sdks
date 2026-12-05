# QwikiPay client packages

| Package | For | Key | Folder |
|---|---|---|---|
| `qwikipay` (Python 3.10+) | your server | secret | `python/` |
| `@qwikipay/node` (Node 18+) | your server | secret | `node/` |
| `qwikipay/qwikipay-php` (PHP 8.1+) | your server | secret | `php/` |
| `qwikipay` (Dart / Flutter) | your app | public | `flutter/` |

None has dependencies beyond the language's own standard library.

Every server package does the same things:

- `charges.create` / `authorize` / `retrieve`;
- `payments.create` / `retrieve`;
- `account`, `balance`, `rates`, `convert`;
- webhook verification.

Errors carry `code`, `request_id`, and for charges `charge_created` / `charge_id`: when `charge_created` is true, look the charge up before trying again.

The Flutter package turns a card into a token, starts a hosted checkout, and reads `next_step`. Your server does the charging.

## Tests

    cd python && PYTHONPATH=. python -m pytest tests
    cd node && npm test
    cd php && php tests/run.php
    cd flutter && dart run test/qwikipay_test.dart
