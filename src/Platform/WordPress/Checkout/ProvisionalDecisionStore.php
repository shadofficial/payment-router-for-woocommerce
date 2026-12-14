<?php
declare( strict_types=1 );

namespace PRWC\Platform\WordPress\Checkout;

/**
 * Remembers what the cart last hashed to.
 *
 * @internal
 *
 * An interface for one method pair, which would be over-engineering anywhere
 * else. It earns its place here: the implementation reads WooCommerce's
 * session, and the code that consumes it -- the context-hash guard -- is the
 * single branch in this plugin where being wrong means charging the wrong
 * merchant account. A guard that cannot be tested because its dependency is a
 * global is a guard nobody has checked.
 */
interface ProvisionalDecisionStore {

	/**
	 * Record the hash of the decision the customer was last shown.
	 */
	public function remember( string $hash ): void;

	/**
	 * @return string|null Null when nothing was recorded, which is a normal
	 *                     state rather than an error.
	 */
	public function recall(): ?string;
}
