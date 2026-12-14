<?php
declare( strict_types=1 );

namespace PRWC\Contracts;

/**
 * A provider that can describe the credentials it needs.
 *
 * PUBLIC API, and optional like the other capability interfaces. A provider
 * that does not implement it still works -- the admin falls back to a generic
 * key/value form -- so this can be added to an existing add-on without
 * breaking it, which is the whole reason it is not a method on
 * PaymentProviderInterface.
 *
 * What this buys the merchant: a credential form with the provider's own field
 * names on it, marked for whether each one is a secret. The alternative, and
 * what this plugin shipped before, is a form that assumes every provider is
 * Stripe.
 *
 * @api
 */
interface DescribesCredentials {

	/**
	 * The credential fields this provider expects.
	 *
	 * Keys are the names the provider will read back from the credential
	 * array. Each entry describes one field:
	 *
	 *   - label:    merchant-facing name, in English; the admin localises it
	 *   - secret:   true if the value must be encrypted and never shown again
	 *   - required: true if the provider cannot take a payment without it
	 *   - help:     one short sentence, or an empty string
	 *
	 * A field with `secret: false` is stored in the clear and may be sent to
	 * the browser -- a publishable key, for instance. Marking a genuine secret
	 * as public would put it in a cart response, so the flag is a security
	 * decision rather than a display hint.
	 *
	 * @return array<string, array{label: string, secret: bool, required: bool, help: string}>
	 */
	public function credentialFields(): array;
}
