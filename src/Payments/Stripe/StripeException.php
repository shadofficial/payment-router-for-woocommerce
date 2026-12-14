<?php
declare( strict_types=1 );

namespace PRWC\Payments\Stripe;

use RuntimeException;

/**
 * Stripe could not be reached, or answered with something unusable.
 *
 * @internal
 *
 * Not used for declines. A declined card is a successful API call that says
 * no, and comes back as a PaymentResult::failed() -- throwing for it would
 * make an ordinary Tuesday look like an outage.
 */
final class StripeException extends RuntimeException {

	public static function unreachable( string $reason ): self {
		return new self( sprintf( 'Stripe could not be reached: %s', $reason ) );
	}

	public static function malformed(): self {
		return new self( 'Stripe returned a response that could not be understood.' );
	}

	public static function missingCredential( string $field ): self {
		return new self( sprintf( 'This connection has no %s configured.', $field ) );
	}
}
