<?php
declare( strict_types=1 );

namespace PRWC\Contracts;

use PRWC\Domain\AccountIdentity;

/**
 * A provider that can say which of its accounts a set of credentials opens.
 *
 * PUBLIC API. Optional, like SupportsRefunds: implement it alongside
 * PaymentProviderInterface, and the admin shows the provider's own name and id
 * for each account beside the label the merchant typed. A provider that does
 * not implement it still works; its accounts are shown by label alone.
 *
 * Called on the server when credentials are saved, and when the merchant asks
 * to refresh the details. Never at checkout.
 *
 * @since 0.3.0
 * @api
 */
interface IdentifiesAccounts {

	/**
	 * Ask the provider who these credentials belong to.
	 *
	 * Return null when the provider cannot say: it is unreachable, the
	 * credentials are wrong, or they are valid but not allowed to read the
	 * account (a restricted key, for example). Must not throw. Saving
	 * credentials never depends on this succeeding.
	 *
	 * Return only what identifies the account. Contact details such as an
	 * email address are personal data and do not belong in an AccountIdentity.
	 *
	 * @param array<string, mixed> $credentials Decrypted credentials for one key set.
	 */
	public function identifyAccount( array $credentials ): ?AccountIdentity;
}
