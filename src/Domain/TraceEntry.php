<?php
declare( strict_types=1 );

namespace PRWC\Domain;

/**
 * What the engine did with one rule, and why.
 *
 * PUBLIC API.
 *
 * The detail string is diagnostic, not customer-facing, and is never
 * translated: it is read by developers in logs and by merchants in the
 * simulator, where a stable English string is more useful than a localised one
 * nobody can search for.
 *
 * @api
 */
final class TraceEntry {

	private function __construct(
		private readonly ?string $ruleUuid,
		private readonly string $ruleLabel,
		private readonly TraceOutcome $outcome,
		private readonly string $detail
	) {}

	/**
	 * @param string $detail Short diagnostic phrase, untranslated.
	 */
	public static function forRule( Rule $rule, TraceOutcome $outcome, string $detail = '' ): self {
		return new self( $rule->uuid(), $rule->label(), $outcome, $detail );
	}

	/**
	 * An entry about the default connection rather than a rule.
	 *
	 * @param string $detail Short diagnostic phrase, untranslated.
	 */
	public static function forDefault( TraceOutcome $outcome, string $detail = '' ): self {
		return new self( null, 'default connection', $outcome, $detail );
	}

	/**
	 * An entry contributed by an add-on rather than by the engine.
	 *
	 * Without this, an add-on that overrides the decision through
	 * Hooks::FILTER_ROUTING_DECISION leaves no mark on the trace, and the
	 * simulator carries on reporting the rule the engine matched -- naming an
	 * account the checkout will not actually use. A trace that disagrees with
	 * the payment is worse than no trace at all, because merchants reconcile
	 * against it.
	 *
	 * @param string       $source  Which add-on is speaking, e.g. "Weighted Routing".
	 * @param TraceOutcome $outcome What it did.
	 * @param string       $detail  Short diagnostic phrase, untranslated.
	 */
	public static function forExtension( string $source, TraceOutcome $outcome, string $detail = '' ): self {
		$label = trim( $source );

		// Falls back rather than throwing. This is called while a checkout is
		// in flight, and an add-on passing a blank label is not a reason to
		// fail a payment.
		return new self( null, '' === $label ? 'extension' : $label, $outcome, $detail );
	}

	public function ruleUuid(): ?string {
		return $this->ruleUuid;
	}

	public function ruleLabel(): string {
		return $this->ruleLabel;
	}

	public function outcome(): TraceOutcome {
		return $this->outcome;
	}

	public function detail(): string {
		return $this->detail;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function toArray(): array {
		return [
			'detail'     => $this->detail,
			'outcome'    => $this->outcome->value,
			'rule_label' => $this->ruleLabel,
			'rule_uuid'  => $this->ruleUuid,
		];
	}
}
