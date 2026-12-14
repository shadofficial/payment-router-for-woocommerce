<?php
declare( strict_types=1 );

namespace PRWC\Admin;

/**
 * What an order's routing meta says, as facts rather than sentences.
 *
 * @internal
 *
 * Returns state, not wording. An earlier version returned finished strings
 * and called __() to build them, which quietly made it WordPress-dependent
 * and untestable in a suite that runs without WordPress loaded. Phrasing is
 * OrderRoutingPanel's job; deciding what is true is this class's.
 *
 * The distinctions it preserves are the ones that matter a year later, while
 * someone reconciles a statement:
 *
 *   - never routed      vs  routed to an account that still exists
 *   - routed by a rule  vs  fell through to the default account
 *   - a rule that exists vs one deleted since the payment
 *
 * Collapsing any pair would turn a real answer into a blank cell.
 */
final class OrderRoutingSummary {

	public function __construct(
		private readonly string $connectionUuid,
		private readonly ?string $connectionLabel,
		private readonly string $ruleUuid,
		private readonly ?string $ruleLabel,
		private readonly string $reference,
		private readonly string $contextHash
	) {}

	/**
	 * Whether this order went through the router at all.
	 *
	 * False for orders paid by another gateway, and for any that predate the
	 * plugin.
	 */
	public function wasRouted(): bool {
		return '' !== $this->connectionUuid;
	}

	/**
	 * The account's name, or null when it has been deleted since.
	 */
	public function accountName(): ?string {
		return null === $this->connectionLabel || '' === $this->connectionLabel
			? null
			: $this->connectionLabel;
	}

	/**
	 * The account's identifier, shortened for reading.
	 *
	 * Still worth showing when the account is gone: it is the only remaining
	 * handle tying this order to a provider dashboard.
	 */
	public function accountReference(): string {
		return $this->shorten( $this->connectionUuid );
	}

	/**
	 * Whether no rule matched and the engine fell back to the default.
	 *
	 * A normal outcome, and distinct from a rule that has been deleted.
	 */
	public function usedDefaultAccount(): bool {
		return '' === $this->ruleUuid;
	}

	/**
	 * The deciding rule's name, or null when it has been deleted since.
	 */
	public function ruleName(): ?string {
		return null === $this->ruleLabel || '' === $this->ruleLabel
			? null
			: $this->ruleLabel;
	}

	public function ruleReference(): string {
		return $this->shorten( $this->ruleUuid );
	}

	/**
	 * The provider's own identifier for the payment, or '' if none was kept.
	 */
	public function reference(): string {
		return $this->reference;
	}

	/**
	 * The cart fingerprint the decision was made from, shortened, or ''.
	 *
	 * Shortened because the full hash is unreadable and its only use here is
	 * matching one record against another.
	 */
	public function contextHash(): string {
		return $this->shorten( $this->contextHash );
	}

	/**
	 * Whether any name above had to be reconstructed from an identifier.
	 *
	 * Surfaced so a merchant knows they are reading a record of deleted
	 * configuration rather than live configuration.
	 */
	public function referencesDeletedConfig(): bool {
		if ( '' !== $this->connectionUuid && null === $this->accountName() ) {
			return true;
		}

		return '' !== $this->ruleUuid && null === $this->ruleName();
	}

	private function shorten( string $value ): string {
		if ( '' === $value || strlen( $value ) <= 12 ) {
			return $value;
		}

		return substr( $value, 0, 12 ) . '…';
	}
}
