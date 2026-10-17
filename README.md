# WooCommerce Payment Router

Route WooCommerce payments to the right payment-provider **account** using
configurable business rules — country, currency, order amount, product
category — without the merchant writing code.

Free core ships with Stripe. Additional providers (PayPal, Mollie, Razorpay,
Adyen) arrive as add-ons built against the public contract in
[`src/Contracts`](src/Contracts/README.md).

> **Status: Phase 0 — foundation.** Tooling, layering guards and cross-cutting
> services only. There is no routing engine, no database schema and no payment
> code yet. See [Roadmap](#roadmap).

---

## Requirements

| | Minimum |
|---|---|
| PHP | 8.1 |
| WordPress | 6.4 |
| WooCommerce | 9.0 |
| Checkout | **Blocks / Store API only** |

The classic `[woocommerce_checkout]` shortcode is **not supported**. The whole
design depends on the Store API cart response being reactive — see
[Architecture](#architecture).

## Install for development

```bash
composer install
npm install
```

Add an encryption key to `wp-config.php` before creating any connection:

```php
define( 'WPR_ENCRYPTION_KEY', '<base64 of 32 random bytes>' );
```

Generate one with:

```bash
php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
```

Without it the plugin derives a key from WordPress's salts and warns in the
admin. That works, but rotating your salts would make every stored credential
permanently undecryptable.

## Commands

```bash
composer check          # everything below, in order
composer lint           # php -l across the tree
composer phpcs          # WordPress coding standards
composer phpstan        # static analysis
composer test           # unit suite (no WordPress needed)
composer verify:api     # public API contract

php bin/verify-architecture.php   # layering rules
./bin/build.sh                    # scoped distribution build
```

The unit suite runs on a bare checkout — `tests/bootstrap.php` falls back to its
own PSR-4 autoloader when `vendor/` is absent.

---

## Architecture

```text
WooCommerce Store API
        ↓
  Platform adapter          ← the only layer that knows WordPress exists
        ↓
  RoutingContext            ← built from a cart OR an order
        ↓
  Routing engine            ← pure PHP, deterministic, no I/O
        ↓
  RoutingDecision           ← connection + rule + reason + trace
        ↓
  PaymentProviderInterface
        ↓
  Stripe adapter
```

### Layering rules

Enforced on every push by `bin/verify-architecture.php` and
`tests/Unit/ArchitectureTest.php`:

| Directory | May import | WordPress? |
|---|---|---|
| `src/Domain` | `WPR\Domain` | ❌ |
| `src/Contracts` | `WPR\Contracts`, `WPR\Domain` | ❌ |
| `src/Routing` | `+ WPR\Routing` | ❌ |
| `src/Support` | `+ WPR\Support` | ❌ |
| `src/Payments` | `+ WPR\Payments`, `WPR\Support`, `WPR\Vendor` | ❌ |
| `src/Persistence`, `src/Rest`, `src/Platform`, `src/Admin` | anything | ✅ |

This is what keeps the routing engine unit-testable in milliseconds with no
WordPress bootstrap, and what will make a second payment provider possible
without rewriting the engine.

### Two-phase routing

A routing decision depends on the cart, which changes while the checkout page is
open — but Stripe.js needs an account-specific publishable key at mount time.

1. **Provisional** — routing data rides along on the `wc/store/v1/cart`
   response under `extensions.wpr`. Every cart mutation refreshes it for free.
   The client re-mounts Elements only when `connection_uuid` changes, and
   `canMakePayment` returns `false` when nothing can route, so an uncovered cart
   hides the payment method rather than breaking checkout.
2. **Authoritative** — re-resolved server-side during payment processing,
   against the real order. A `context_hash` mismatch aborts rather than charges.
   The PaymentIntent is created *after* this, using Stripe's deferred-intent
   flow, so a stale client decision can never charge the wrong account.

### Security

- Credentials: **AES-256-GCM**, key from `wp-config.php`, never in the database,
  never in a REST response, never in a log.
- `Support\Logging\Redactor` sits in front of every log write and strips secrets
  and personal data by key name *and* by value shape. Call sites cannot opt out.
- Webhooks: per-connection endpoints, HMAC verification on the raw body before
  parsing, event-id replay guard.
- Fail closed everywhere: an unevaluatable condition does not match, an
  ineligible connection is skipped, a provider error blocks the payment.

---

## Roadmap

| Phase | Scope | Status |
|---|---|---|
| 0 | Foundation, guards, cross-cutting services | ✅ |
| 1 | Domain + routing engine (pure PHP) | |
| 2 | Persistence, migrations, encrypted credentials | |
| 3 | REST API, connections, routing simulator | |
| 4 | React admin, visual rule builder | |
| 5 | Store API integration (driven by `FakeProvider`) | |
| 6 | Stripe provider | |
| 7 | Webhooks, refunds, order-pay bridge | |
| 8 | Logs, observability, performance | |
| 9 | Add-on SDK freeze + reference add-on | |
| 10 | Release preparation | |

## License

GPL-2.0-or-later
