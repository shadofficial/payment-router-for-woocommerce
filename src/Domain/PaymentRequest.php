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
 * Everything a provider needs to take one payment.
 *
 * PUBLIC API.
 *
 * Carries no credentials. The provider adapter resolves those by connection
 * uuid from the encrypted store, so a request object can be logged, queued or
 * passed through a filter without becoming a secret.
 *
 * The context hash travels with the request because the decision that produced
 * it was made earlier, against a cart. Before money moves, the caller compares
 * this hash against the order's -- see the two-phase routing section in the
 * README. A request whose hash no longer matches describes a basket that no
 * longer exists.
 *
 * @api
 */
final class PaymentRequest {

	/**
	 * @param array<string, mixed> $metadata Provider-agnostic extras.
	 */
	private function __construct(
		private readonly string $connectionUuid,
		private readonly Money $amount,
		private readonly int $orderId,
		private readonly string $contextHash,
		private readonly string $idempotencyKey,
		private readonly array $metadata
	) {}

	/**
	 * @param string               $connectionUuid Account the decision selected.
	 * @param int                  $orderId        Order being paid for.
	 * @param string               $contextHash    Hash of the context the decision was made from.
	 * @param string               $idempotencyKey Stable per payment attempt.
	 * @param array<string, mixed> $metadata       Provider-agnostic extras.
	 *
	 * @throws InvalidValueException When an identifier is empty or the order id is not positive.
	 */
	public static function create(
		string $connectionUuid,
		Money $amount,
		int $orderId,
		string $contextHash,
		string $idempotencyKey,
		array $metadata = []
	): self {
		if ( '' === trim( $connectionUuid ) ) {
			throw InvalidValueException::emptyValue( 'A connection uuid' );
		}

		if ( '' === trim( $idempotencyKey ) ) {
			throw InvalidValueException::emptyValue( 'An idempotency key' );
		}

		if ( $orderId <= 0 ) {
			throw InvalidValueException::notA( 'A positive order id', (string) $orderId );
		}

		return new self( $connectionUuid, $amount, $orderId, $contextHash, $idempotencyKey, $metadata );
	}

	public function connectionUuid(): string {
		return $this->connectionUuid;
	}

	public function amount(): Money {
		return $this->amount;
	}

	public function orderId(): int {
		return $this->orderId;
	}

	public function contextHash(): string {
		return $this->contextHash;
	}

	/**
	 * Stable across retries of the same attempt.
	 *
	 * A customer double-clicking Pay, or a gateway timing out and the shopper
	 * retrying, must not produce two charges. Providers that support
	 * idempotency keys are handed this one.
	 */
	public function idempotencyKey(): string {
		return $this->idempotencyKey;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function metadata(): array {
		return $this->metadata;
	}
}

// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
