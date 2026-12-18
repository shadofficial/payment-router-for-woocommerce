<?php
declare( strict_types=1 );

namespace PRWC\Support\Webhooks;

/**
 * Whether a verified webhook is allowed to act on a given order.
 *
 * A signature proves which connection sent a delivery. It proves nothing
 * about which order that connection may touch, and those are different
 * questions: every connection has its own signing secret, so a verified
 * delivery is only authority over that connection's own payments.
 *
 * Without this check, a holder of one connection's webhook secret could name
 * another connection's payment reference and have the plugin act on an order
 * that is none of their business -- marking it paid, failing it, or annotating
 * it. On a store whose connections belong to different parties, which is the
 * case this plugin exists to serve, that is one tenant reaching into another's
 * orders. Signature verification is authentication; this is authorisation, and
 * the first has never implied the second.
 *
 * Separated out and tested because it is a security control. A rule that only
 * exists as a condition inside a longer method is a rule that can be moved,
 * inverted or dropped by someone who does not know it is load-bearing.
 */
final class WebhookOwnership {

	/**
	 * Not instantiable.
	 */
	private function __construct() {}

	/**
	 * @param string $deliveredTo The connection whose secret signed the delivery.
	 * @param string $orderOwner  The connection recorded on the order when it was routed.
	 *
	 * @return bool True only when the order belongs to the connection that signed.
	 */
	public static function permits( string $deliveredTo, string $orderOwner ): bool {
		// Default deny. An empty owner is an order this plugin did not route
		// -- paid by another gateway, or created before it was installed --
		// and nothing about a webhook makes it ours to touch. Treating a
		// missing value as a match is the classic way an ownership check
		// becomes decorative.
		if ( '' === $deliveredTo || '' === $orderOwner ) {
			return false;
		}

		// hash_equals rather than ===, for the same reason every other
		// comparison of a secret-adjacent value in this plugin uses it: these
		// are attacker-influenced strings, and a timing-variable comparison on
		// a value an attacker can grind is a free oracle.
		return hash_equals( $orderOwner, $deliveredTo );
	}
}
