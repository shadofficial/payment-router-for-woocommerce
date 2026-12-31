<?php
declare( strict_types=1 );

namespace PRWC\Routing\Gateways;

/**
 * What one payment method rule did to one cart.
 *
 * @internal
 */
final class GatewayStep {

	/**
	 * The rule matched, but applying it would have left nothing to pay with.
	 */
	public const SKIPPED = 'skipped';

	/**
	 * @param list<string> $removed Payment methods this rule took away.
	 */
	private function __construct(
		public readonly string $ruleUuid,
		public readonly string $label,
		public readonly string $outcome,
		public readonly array $removed,
		public readonly string $detail
	) {}

	/**
	 * @param list<string> $removed Payment methods this rule took away.
	 */
	public static function of( GatewayRule $rule, string $outcome, array $removed, string $detail ): self {
		return new self( $rule->uuid(), $rule->label(), $outcome, $removed, $detail );
	}

	/**
	 * @return array{rule_uuid: string, label: string, outcome: string, removed: list<string>, detail: string}
	 */
	public function toArray(): array {
		return [
			'rule_uuid' => $this->ruleUuid,
			'label'     => $this->label,
			'outcome'   => $this->outcome,
			'removed'   => $this->removed,
			'detail'    => $this->detail,
		];
	}
}
