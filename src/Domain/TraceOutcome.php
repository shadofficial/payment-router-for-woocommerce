<?php
declare( strict_types=1 );

namespace PRWC\Domain;

/**
 * What happened to one rule during evaluation.
 *
 * PUBLIC API.
 *
 * @api
 */
enum TraceOutcome: string {

	case Matched = 'matched';

	case NotMatched = 'not_matched';

	/**
	 * The rule itself is switched off.
	 */
	case Disabled = 'disabled';

	/**
	 * The rule matched, but its connection is missing, disabled, or cannot
	 * serve this cart.
	 */
	case ConnectionUnusable = 'connection_unusable';

	/**
	 * A condition could not be evaluated -- unknown id, or a stored value the
	 * condition rejected. Treated as "did not match", never as "matched".
	 */
	case Unevaluatable = 'unevaluatable';
}
