<?php
declare( strict_types=1 );

namespace PRWC\Domain;

/**
 * How a rule combines its conditions.
 *
 * PUBLIC API.
 *
 * @api
 */
enum MatchType: string {

	/**
	 * Every condition must match. A rule with no conditions matches nothing.
	 */
	case All = 'all';

	/**
	 * At least one condition must match.
	 */
	case Any = 'any';
}
