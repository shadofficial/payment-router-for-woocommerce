<?php
declare( strict_types=1 );

namespace WPR\Contracts;

/**
 * Every extension point this plugin offers, in one place.
 *
 * PUBLIC API. These names are part of the add-on contract and are frozen at
 * 1.0: changing one breaks every third-party integration silently, because a
 * filter that no longer fires raises no error. Add new hooks rather than
 * renaming existing ones.
 *
 * Constants rather than bare strings so that a typo in an add-on is a fatal
 * "undefined constant" at development time instead of a hook that quietly
 * never runs.
 *
 * @api
 */
final class Hooks {

	/**
	 * Fired once, early, so providers can register themselves.
	 *
	 * Passes the provider registry. Add-ons hook this at the default priority.
	 *
	 * @since 0.1.0
	 */
	public const REGISTER_PROVIDERS = 'wpr_register_providers';

	/**
	 * Fired so conditions can register themselves.
	 *
	 * Passes the condition registry. A condition registered here appears in the
	 * rule builder automatically, driven by its own value schema.
	 *
	 * @since 0.1.0
	 */
	public const REGISTER_CONDITIONS = 'wpr_register_conditions';

	/**
	 * Fired so customer-facing payment method types can register themselves.
	 *
	 * @since 0.1.0
	 */
	public const REGISTER_METHOD_TYPES = 'wpr_register_method_types';

	/**
	 * Filters the routing context immediately before rules are evaluated.
	 *
	 * The last opportunity to add data that custom conditions depend on.
	 * Receives and must return a RoutingContext.
	 *
	 * @since 0.1.0
	 */
	public const FILTER_ROUTING_CONTEXT = 'wpr_routing_context';

	/**
	 * Filters the routing decision after the engine has produced it.
	 *
	 * Intended for logging and observation. Overriding the decision here
	 * bypasses eligibility checks, so an override that selects an unusable
	 * connection will fail at the provider rather than fall back.
	 *
	 * @since 0.1.0
	 */
	public const FILTER_ROUTING_DECISION = 'wpr_routing_decision';

	/**
	 * Fired after a routing decision has been made and logged.
	 *
	 * @since 0.1.0
	 */
	public const ROUTING_DECIDED = 'wpr_routing_decided';

	/**
	 * Fired after the plugin has finished wiring itself.
	 *
	 * @since 0.1.0
	 */
	public const BOOTED = 'wpr_booted';

	/**
	 * Not instantiable.
	 */
	private function __construct() {}
}
