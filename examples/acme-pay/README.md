# Acme Pay — reference add-on

A complete, working add-on for WooCommerce Payment Router, written against
nothing but the public API. Copy this directory as the starting point for a
real one.

It is not a sample that drifted out of date: `tests/Unit/ExampleAddonTest.php`
loads these files, asserts they import nothing outside `PRWC\Contracts` and
`PRWC\Domain`, and runs the condition through the real routing engine. If the
API changes under it, the suite fails.

## What it demonstrates

| File | Shows |
|---|---|
| `acme-pay.php` | Registering through the `Hooks` constants |
| `src/AcmeProvider.php` | A payment provider, with refunds as a separate capability |
| `src/CustomerTierCondition.php` | A new fact to route on, and the three-state return |

## The four things worth copying

**Capabilities are separate interfaces.** `AcmeProvider` implements
`PaymentProviderInterface` plus `DescribesCredentials` and `SupportsRefunds`.
A provider that cannot refund — bank transfer, cash on delivery — simply does
not implement `SupportsRefunds`, and the router checks with `instanceof`
before offering the controls. There is no "unsupported operation" exception
anywhere in this design, and no method you are forced to stub.

**One provider instance serves every account.** Credentials for the account
being charged arrive as an argument to `pay()`, decided per payment by the
router. A provider holding a key as a property could only ever serve one
account, which is the thing the router exists not to do. Do not add a
constructor that takes one.

**Never multiply the amount.** `PaymentRequest` carries `Money`, which already
stores minor units and knows each currency's exponent: 1250 is £12.50 and 1250
is ¥1250. Converting here is the bug that looks most like a fix, and it
overcharges every zero-decimal currency a hundredfold.

**`evaluate()` has three answers, not two.** `true`, `false`, and `null` for
"this cannot be answered for this cart". A condition about the customer's
account, evaluated for a guest, is `null` — not `false`. Under
`match_type: any` the engine reports a rule whose conditions were all `false`
differently from one where some could not be evaluated, and those call for
different fixes when a merchant asks why their rule never fires.

## Registering

Hook names come from `Hooks` rather than being typed as strings. A mistyped
string is a filter that silently never fires; a mistyped constant is an error
the moment you make it.

```php
add_action(
    Hooks::REGISTER_PROVIDERS,
    static function ( ProviderRegistryInterface $providers ): void {
        $providers->register( new AcmeProvider() );
    }
);
```

The router fires these only once it has booted successfully, so there is no
need to check whether it is active first.

## What you may rely on

`PRWC\Contracts` and `PRWC\Domain`, and nothing else. Both are excluded from
PHP-Scoper prefixing so the names stay stable across releases. Everything else
under `src/` is `@internal` and may change in any release — see
[`src/Contracts/README.md`](../../src/Contracts/README.md) for the rules the
maintainers hold themselves to.
