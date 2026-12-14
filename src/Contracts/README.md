# `PRWC\Contracts` — public API

Everything in this namespace is **public, frozen API**. Third-party add-ons
compile against these fully-qualified names.

## Rules

1. **Never rename or remove** a class, interface, method, or constant here once
   released. A renamed hook constant is a silent break: the filter simply stops
   firing, and nothing errors.
2. **Never add a method to an existing interface.** Every implementing add-on
   immediately becomes fatal. Add a new capability interface instead — that is
   why `SupportsRefunds` and `SupportsWebhooks` are separate from
   `PaymentProviderInterface`.
3. **Never widen a parameter type or narrow a return type.**
4. This namespace is **excluded from PHP-Scoper prefixing** (see
   `scoper.inc.php`). Prefixing it would rewrite the FQCNs add-ons depend on and
   break every one of them on every release. `bin/verify-public-api.php`
   enforces this in CI.

`PRWC\Domain` is public on the same terms: add-ons receive and return those value
objects.

Everything else in `src/` is marked `@internal` and may change in any release.

## Reference add-on

[`examples/acme-pay`](../../examples/acme-pay) is a complete add-on written
against these interfaces and nothing else. `tests/Unit/ExampleAddonTest.php`
asserts it imports only `PRWC\Contracts` and `PRWC\Domain`, and runs it through
the real engine — so if a change here would break a third-party add-on, it
breaks the suite first. That is the point of it: the rules above are enforced
by a test rather than by memory.

## Decisions taken before the freeze

**`ConditionInterface::evaluate()` returns `?bool`, not `bool`.** The engine
has always modelled three outcomes — matched, not matched, and unevaluatable —
but the interface offered only two, so the only way an add-on could say "I
cannot answer this for this cart" was to throw. The engine catches that, but
as damage limitation, not as a signal. `null` now says it deliberately.

Returning `?bool` is safe for implementers: a condition declaring `: bool`
still satisfies it, because return types may be narrowed. The four built-in
conditions were left as `: bool` to prove that.

**`ConnectionDirectoryInterface` and `TraceEntry::forExtension()` exist but are
unused.** Both are seams for add-ons that override a routing decision — the
first so an add-on can see which accounts a merchant has configured without
reading the connections table, the second so it can record what it did where
the simulator will show it. Nothing in the free plugin calls either.

They are here rather than in the add-on that needs them because this namespace
freezes at 1.0 and cannot gain them afterwards: the repository holding the
accounts is internal, and the alternative — an add-on querying the table
directly — would break on the first schema change. `tests/Unit/AddonSeamsTest.php`
pins both, so a later cleanup cannot mistake them for dead code.

**Overriding a decision carries a constraint the interface cannot express.**
`Hooks::FILTER_ROUTING_DECISION` runs twice per order — once for the cart,
which determines the publishable key the browser mounts its card form against,
and again for the order just before the charge. An override must return the
same account both times. Anything keyed on a counter, the clock or a random
number will mount the card form against one account and create the payment on
another, and the failure surfaces in the browser rather than in PHP. Derive the
choice from `RoutingContext::hash()`. This is documented on the hook constant
itself, which is where someone writing an add-on will actually look.
