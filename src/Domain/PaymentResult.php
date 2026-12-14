<?php
declare( strict_types=1 );

namespace PRWC\Domain;

/**
 * What a provider did with a PaymentRequest.
 *
 * PUBLIC API.
 *
 * Three outcomes rather than a boolean, because "not yet" is a real state:
 * 3-D Secure, redirects and bank transfers all end a request without the money
 * having moved or failed. Collapsing that into false would make the order fail
 * while the customer is still mid-authentication.
 *
 * @api
 */
final class PaymentResult {

	/**
	 * @param array<string, mixed> $context Provider detail, already safe to log.
	 */
	private function __construct(
		private readonly PaymentStatus $status,
		private readonly string $reference,
		private readonly string $message,
		private readonly array $context
	) {}

	/**
	 * @param string               $reference Provider's identifier for the payment.
	 * @param array<string, mixed> $context   Provider detail, already safe to log.
	 */
	public static function succeeded( string $reference, array $context = [] ): self {
		return new self( PaymentStatus::Succeeded, $reference, '', $context );
	}

	/**
	 * The customer has more to do -- authenticate, or be redirected.
	 *
	 * @param string               $reference Provider's identifier for the payment.
	 * @param array<string, mixed> $context   What the client needs to continue.
	 */
	public static function pending( string $reference, array $context = [] ): self {
		return new self( PaymentStatus::Pending, $reference, '', $context );
	}

	/**
	 * @param string               $message   Customer-safe explanation.
	 * @param string               $reference Provider's identifier, when there is one.
	 * @param array<string, mixed> $context   Provider detail, already safe to log.
	 */
	public static function failed( string $message, string $reference = '', array $context = [] ): self {
		return new self( PaymentStatus::Failed, $reference, $message, $context );
	}

	public function status(): PaymentStatus {
		return $this->status;
	}

	public function isSuccessful(): bool {
		return PaymentStatus::Succeeded === $this->status;
	}

	public function isPending(): bool {
		return PaymentStatus::Pending === $this->status;
	}

	public function reference(): string {
		return $this->reference;
	}

	/**
	 * Customer-safe failure text. Empty unless the payment failed.
	 */
	public function message(): string {
		return $this->message;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function context(): array {
		return $this->context;
	}
}
