<?php
declare( strict_types=1 );

namespace PRWC\Routing\Gateways;

/**
 * What a payment method rule does when its conditions hold.
 *
 * @internal
 */
enum GatewayAction: string {

	/**
	 * Take the listed methods away, e.g. no cash on delivery over $100.
	 */
	case Hide = 'hide';

	/**
	 * Offer only the listed methods, e.g. bank transfer alone over $1,000.
	 */
	case Only = 'only';
}
