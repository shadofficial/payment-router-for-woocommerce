<?php
declare( strict_types=1 );

namespace PRWC\Domain;

/**
 * What a provider did with a RefundRequest.
 *
 * PUBLIC API.
 *
 * Pending is a real outcome here too: some methods return money over days
 * rather than instantly, and reporting that as success would mark an order
 * refunded before the customer has anything back.
 *
 * @api
 */
final class RefundResult {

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
	 * @param string               $reference Provider's identifier for the refund.
	 * @param array<string, mixed> $context   Provider detail, already safe to log.
	 */
	public static function succeeded( string $reference, array $context = [] ): self {
		return new self( PaymentStatus::Succeeded, $reference, '', $context );
	}

	/**
	 * @param string               $reference Provider's identifier for the refund.
	 * @param array<string, mixed> $context   Provider detail, already safe to log.
	 */
	public static function pending( string $reference, array $context = [] ): self {
		return new self( PaymentStatus::Pending, $reference, '', $context );
	}

	/**
	 * @param string               $message   Merchant-facing explanation.
	 * @param array<string, mixed> $context   Provider detail, already safe to log.
	 */
	public static function failed( string $message, array $context = [] ): self {
		return new self( PaymentStatus::Failed, '', $message, $context );
	}

	public function status(): PaymentStatus {
		return $this->status;
	}

	public function isSuccessful(): bool {
		return PaymentStatus::Succeeded === $this->status;
	}

	public function reference(): string {
		return $this->reference;
	}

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
