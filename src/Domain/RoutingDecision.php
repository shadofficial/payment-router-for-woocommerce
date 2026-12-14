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
 * The engine's answer.
 *
 * PUBLIC API. Add-ons observe this through Hooks::FILTER_ROUTING_DECISION.
 *
 * A decision that routes nowhere is a normal, expected outcome, not an error:
 * the checkout hides the payment method rather than failing. That is why there
 * is no exception for "nothing matched" -- an exception would have to be caught
 * somewhere, and a swallowed exception during checkout is indistinguishable
 * from a bug.
 *
 * @api
 */
final class RoutingDecision {

	private function __construct(
		private readonly ?string $connectionUuid,
		private readonly ?string $ruleUuid,
		private readonly Reason $reason,
		private readonly RoutingTrace $trace,
		private readonly string $contextHash
	) {}

	/**
	 * @param string $contextHash RoutingContext::hash() of the context evaluated.
	 */
	public static function routedByRule(
		string $connectionUuid,
		string $ruleUuid,
		RoutingTrace $trace,
		string $contextHash
	): self {
		return new self( $connectionUuid, $ruleUuid, Reason::RuleMatched, $trace, $contextHash );
	}

	/**
	 * @param string $contextHash RoutingContext::hash() of the context evaluated.
	 */
	public static function routedByDefault(
		string $connectionUuid,
		RoutingTrace $trace,
		string $contextHash
	): self {
		return new self( $connectionUuid, null, Reason::DefaultConnection, $trace, $contextHash );
	}

	/**
	 * @param Reason $reason      Must be a non-routing reason.
	 * @param string $contextHash RoutingContext::hash() of the context evaluated.
	 *
	 * @throws InvalidValueException When handed a reason that describes a successful route.
	 */
	public static function unrouted( Reason $reason, RoutingTrace $trace, string $contextHash ): self {
		if ( $reason->isRouted() ) {
			throw InvalidValueException::notA( 'A non-routing reason', $reason->value );
		}

		return new self( null, null, $reason, $trace, $contextHash );
	}

	public function isRouted(): bool {
		return $this->reason->isRouted();
	}

	/**
	 * @return string|null Null when nothing could be routed to.
	 */
	public function connectionUuid(): ?string {
		return $this->connectionUuid;
	}

	/**
	 * @return string|null Null when the default connection was used.
	 */
	public function ruleUuid(): ?string {
		return $this->ruleUuid;
	}

	public function reason(): Reason {
		return $this->reason;
	}

	public function trace(): RoutingTrace {
		return $this->trace;
	}

	public function contextHash(): string {
		return $this->contextHash;
	}

	/**
	 * Whether this decision was made from the same facts as the given context.
	 *
	 * Phase 5 calls this before creating a PaymentIntent. Compared with
	 * hash_equals rather than === because the hash is echoed to the client and
	 * comes back with the payment request.
	 */
	public function matchesContext( RoutingContext $context ): bool {
		return hash_equals( $this->contextHash, $context->hash() );
	}

	/**
	 * @return array<string, mixed>
	 */
	public function toArray(): array {
		return [
			'connection_uuid' => $this->connectionUuid,
			'context_hash'    => $this->contextHash,
			'reason'          => $this->reason->value,
			'routed'          => $this->isRouted(),
			'rule_uuid'       => $this->ruleUuid,
			'trace'           => $this->trace->toArray(),
		];
	}
}

// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
