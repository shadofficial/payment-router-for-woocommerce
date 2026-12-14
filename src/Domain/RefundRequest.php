<?php
declare( strict_types=1 );
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- these
// messages are developer-facing and never reach a response body. The REST layer
// catches domain exceptions and rethrows with literal-only text, and storage
// failures return a generic string, so no value taken from a request is ever
// echoed back; see Rest\InvalidRequestException and the controllers'
// storageError(). What the messages do reach is the log, where esc_html()
// would turn every quote and arrow into an entity and make the record harder
// to read than the failure it describes.
// esc_html() is also unavailable here: this directory is framework-free, and
// bin/verify-architecture.php fails the build on any WordPress call.

namespace PRWC\Domain;

/**
 * A request to send money back.
 *
 * PUBLIC API.
 *
 * Carries the original payment's reference, because a refund is always
 * against a specific charge at a specific provider account -- never a fresh
 * routing decision. Re-routing a refund would return the customer's money from
 * an account that never received it, leaving two merchant accounts wrong at
 * once and a reconciliation nobody can do.
 *
 * @api
 */
final class RefundRequest {

	private function __construct(
		private readonly string $connectionUuid,
		private readonly string $paymentReference,
		private readonly Money $amount,
		private readonly int $orderId,
		private readonly string $reason,
		private readonly string $idempotencyKey
	) {}

	/**
	 * @param string $connectionUuid   Account the original payment went to.
	 * @param string $paymentReference Provider's identifier for that payment.
	 * @param int    $orderId          Order being refunded.
	 * @param string $idempotencyKey   Stable across retries of one refund, and
	 *                                 different between two deliberate refunds.
	 *                                 Required: see the guard below.
	 * @param string $reason           Merchant-supplied note, may be empty.
	 *
	 * @throws InvalidValueException When an identifier is missing or the amount is not positive.
	 */
	public static function create(
		string $connectionUuid,
		string $paymentReference,
		Money $amount,
		int $orderId,
		string $idempotencyKey,
		string $reason = ''
	): self {
		if ( '' === trim( $connectionUuid ) ) {
			throw InvalidValueException::emptyValue( 'A connection uuid' );
		}

		if ( '' === trim( $paymentReference ) ) {
			throw InvalidValueException::emptyValue( 'A payment reference' );
		}

		// Required, and deliberately not defaulted.
		//
		// This used to fall back to a key derived from the payment reference
		// and the amount, which looked safe and was not: two partial refunds
		// of the same amount against one order produced the same key, so
		// Stripe replayed the first and silently swallowed the second. The
		// customer got one refund, WooCommerce recorded two, and nothing
		// anywhere said they disagreed.
		//
		// There is no value this class can derive that distinguishes "a retry
		// of this refund" from "a second, deliberate refund of the same
		// amount". Only the caller knows, so only the caller can say.
		if ( '' === trim( $idempotencyKey ) ) {
			throw InvalidValueException::emptyValue( 'An idempotency key' );
		}

		// A zero or negative refund is a programming error upstream, and
		// providers reject it anyway -- better to fail where the mistake is.
		if ( $amount->minorAmount() <= 0 ) {
			throw InvalidValueException::notA( 'A positive refund amount', $amount->toDecimalString() );
		}

		return new self(
			$connectionUuid,
			$paymentReference,
			$amount,
			$orderId,
			$reason,
			$idempotencyKey
		);
	}

	public function connectionUuid(): string {
		return $this->connectionUuid;
	}

	public function paymentReference(): string {
		return $this->paymentReference;
	}

	public function amount(): Money {
		return $this->amount;
	}

	public function orderId(): int {
		return $this->orderId;
	}

	public function reason(): string {
		return $this->reason;
	}

	public function idempotencyKey(): string {
		return $this->idempotencyKey;
	}
}

// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
