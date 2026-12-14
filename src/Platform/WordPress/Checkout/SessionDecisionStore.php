<?php
declare( strict_types=1 );

namespace PRWC\Platform\WordPress\Checkout;

/**
 * Keeps the provisional hash in the WooCommerce session.
 *
 * @internal
 *
 * Server-side deliberately. The obvious alternative is to send the hash to the
 * browser with the cart and read it back at payment time, which would be
 * simpler and would also mean the guard compared a server measurement against
 * a client-supplied claim about which basket is being paid for -- exactly what
 * the guard exists to detect. Both sides of the comparison are measured here.
 */
final class SessionDecisionStore implements ProvisionalDecisionStore {

	public const SESSION_KEY = 'prwc_provisional';

	public function remember( string $hash ): void {
		$session = $this->session();

		if ( null !== $session ) {
			$session->set( self::SESSION_KEY, $hash );
		}
	}

	public function recall(): ?string {
		$session = $this->session();

		if ( null === $session ) {
			return null;
		}

		$stored = $session->get( self::SESSION_KEY );

		return is_string( $stored ) && '' !== $stored ? $stored : null;
	}

	/**
	 * @return \WC_Session|null Null on a request with no session, such as a
	 *                          REST call from a logged-out client.
	 */
	private function session() {
		if ( ! function_exists( 'WC' ) ) {
			return null;
		}

		$wc = WC();

		return isset( $wc->session ) ? $wc->session : null;
	}
}
