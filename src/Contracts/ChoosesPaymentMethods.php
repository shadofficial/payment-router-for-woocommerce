<?php
declare( strict_types=1 );

namespace PRWC\Contracts;

/**
 * A provider whose accounts can offer different sets of payment methods.
 *
 * PUBLIC API. Optional, like IdentifiesAccounts. Some providers let one
 * account keep several named sets of payment methods -- Stripe calls them
 * payment method configurations -- so that, for instance, one store offers
 * Klarna and another does not. Implement this and the admin lets the merchant
 * pick a set per account and per key set. A provider that does not implement
 * it offers whatever its account is configured to offer.
 *
 * The choice is stored by the server, after checking it is one of the sets
 * this method returned. It then reaches the provider in two places, under
 * CONFIG_KEY:
 *
 *   - describe() receives it in the public configuration, for the browser;
 *   - pay() receives it in $credentials, alongside the decrypted secrets.
 *
 * Absent means "the account's default", which is how every account starts.
 *
 * @since 0.4.0
 * @api
 */
interface ChoosesPaymentMethods {

	/**
	 * Where the chosen set's id is stored and handed back to the provider.
	 */
	public const CONFIG_KEY = 'payment_method_choice';

	/**
	 * The sets of payment methods these credentials' account offers.
	 *
	 * Each set has the provider's id for it, a name the merchant gave it,
	 * whether it is the account's default, and the ids of the methods it
	 * currently shows to customers (such as "card" or "klarna").
	 *
	 * Return null when the provider cannot say: unreachable, wrong
	 * credentials, or a key not allowed to read them. Must not throw.
	 *
	 * @param array<string, mixed> $credentials Decrypted credentials for one key set.
	 *
	 * @return list<array{id: string, name: string, default: bool, methods: list<string>}>|null
	 */
	public function paymentMethodChoices( array $credentials ): ?array;
}
