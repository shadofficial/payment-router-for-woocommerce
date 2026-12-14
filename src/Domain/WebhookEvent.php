<?php
declare( strict_types=1 );

namespace PRWC\Domain;

/**
 * A provider notification, reduced to what this plugin acts on.
 *
 * PUBLIC API.
 *
 * Providers send dozens of event types; this plugin cares about a handful.
 * Reducing them to a small vocabulary here means the code that reacts does
 * not grow a switch over every provider's naming scheme.
 *
 * @api
 */
final class WebhookEvent {

	/**
	 * @param array<string, mixed> $data Provider detail, already safe to log.
	 */
	private function __construct(
		private readonly string $id,
		private readonly WebhookEventType $type,
		private readonly string $paymentReference,
		private readonly ?Money $amount,
		private readonly array $data
	) {}

	/**
	 * @param string               $id               Provider's event id, used as the replay guard key.
	 * @param string               $paymentReference Payment the event concerns.
	 * @param array<string, mixed> $data             Provider detail, already safe to log.
	 *
	 * @throws InvalidValueException When the event has no id to deduplicate on.
	 */
	public static function create(
		string $id,
		WebhookEventType $type,
		string $paymentReference,
		?Money $amount = null,
		array $data = []
	): self {
		// Without an id there is no replay guard, and a provider retrying a
		// delivery would be processed twice. Refusing is safer than guessing
		// at a surrogate key.
		if ( '' === trim( $id ) ) {
			throw InvalidValueException::emptyValue( 'A webhook event id' );
		}

		return new self( $id, $type, $paymentReference, $amount, $data );
	}

	public function id(): string {
		return $this->id;
	}

	public function type(): WebhookEventType {
		return $this->type;
	}

	public function paymentReference(): string {
		return $this->paymentReference;
	}

	public function amount(): ?Money {
		return $this->amount;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function data(): array {
		return $this->data;
	}
}
