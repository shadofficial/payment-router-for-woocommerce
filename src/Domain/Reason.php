<?php
declare( strict_types=1 );

namespace PRWC\Domain;

/**
 * Why the engine decided what it decided.
 *
 * PUBLIC API. Stored with the order and shown in the simulator, so the values
 * are stable strings rather than ordinals.
 *
 * @api
 */
enum Reason: string {

	/**
	 * A rule matched and its connection was usable.
	 */
	case RuleMatched = 'rule_matched';

	/**
	 * No rule matched, so the default connection was used.
	 */
	case DefaultConnection = 'default_connection';

	/**
	 * No rule matched and no default connection is configured.
	 */
	case NoRuleMatched = 'no_rule_matched';

	/**
	 * Rules matched, but every connection they pointed at was unusable, and
	 * the default -- if any -- was unusable too.
	 */
	case NoEligibleConnection = 'no_eligible_connection';

	/**
	 * Whether this reason describes a decision that can take payment.
	 */
	public function isRouted(): bool {
		return self::RuleMatched === $this || self::DefaultConnection === $this;
	}
}
