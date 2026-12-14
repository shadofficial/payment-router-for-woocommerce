<?php
/**
 * Plugin Name: Acme Pay for Payment Router
 * Description: Reference add-on. Adds a payment provider and a routing condition to WooCommerce Payment Router.
 * Version:     1.0.0
 * Requires PHP: 8.1
 * License:     GPL-2.0-or-later
 *
 * @package AcmePay
 */

declare( strict_types=1 );

namespace Acme\Pay;

use PRWC\Contracts\ConditionRegistryInterface;
use PRWC\Contracts\Hooks;
use PRWC\Contracts\ProviderRegistryInterface;

defined( 'ABSPATH' ) || exit;

/**
 * A complete, working add-on, written against nothing but the public API.
 *
 * It exists to prove the contract is usable from outside, and to be the thing
 * a third-party developer reads first. Everything it imports comes from
 * PRWC\Contracts or PRWC\Domain; if it ever needs anything else, the public API
 * has a gap, and tests/Unit/ExampleAddonTest.php fails to say so.
 *
 * Two extension points are demonstrated:
 *
 *   1. A payment provider -- somewhere money can be routed to.
 *   2. A routing condition -- a new fact rules can be written against, which
 *      appears in the rule builder automatically because it describes its own
 *      value schema.
 */

require_once __DIR__ . '/src/AcmeProvider.php';
require_once __DIR__ . '/src/CustomerTierCondition.php';

/**
 * Register with the router.
 *
 * Hook names come from the Hooks class rather than being typed as strings.
 * A mistyped string is a filter that silently never fires; a mistyped
 * constant is an error at the moment you make it.
 *
 * The router fires these only when it has booted successfully, so there is
 * no need to check whether it is active first.
 */
add_action(
	Hooks::REGISTER_PROVIDERS,
	static function ( ProviderRegistryInterface $providers ): void {
		$providers->register( new AcmeProvider() );
	}
);

add_action(
	Hooks::REGISTER_CONDITIONS,
	static function ( ConditionRegistryInterface $conditions ): void {
		$conditions->register( new CustomerTierCondition() );
	}
);
