<?php
declare( strict_types=1 );

namespace PRWC\Contracts;

/**
 * A provider whose payments can be opened in its own dashboard.
 *
 * PUBLIC API, and a separate capability for the same reason as
 * SupportsRefunds: a provider with no dashboard to link to is a real
 * provider, not a broken one.
 *
 * This is what makes the transaction id on the WooCommerce order screen a
 * link rather than a string to copy. WooCommerce asks the gateway via
 * get_transaction_url(); the gateway cannot know a provider's URL shape, so
 * it asks whoever took the payment.
 *
 * @api
 */
interface LinksToTransactions {

	/**
	 * Where to view one payment in the provider's own dashboard.
	 *
	 * Returns '' when there is nowhere sensible to send the merchant, which
	 * WooCommerce treats as "no link" rather than as an error.
	 *
	 * @param string $reference The provider's own identifier, as returned by pay().
	 * @param string $mode      'test' or 'live'. Providers whose dashboards
	 *                          separate the two need it; others may ignore it.
	 */
	public function transactionUrl( string $reference, string $mode ): string;
}
