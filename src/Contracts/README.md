# `WPR\Contracts` — public API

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

`WPR\Domain` is public on the same terms: add-ons receive and return those value
objects.

Everything else in `src/` is marked `@internal` and may change in any release.
