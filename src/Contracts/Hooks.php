<?php
declare( strict_types=1 );

namespace PRWC\Contracts;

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
	public const REGISTER_PROVIDERS = 'prwc_register_providers';

	/**
	 * Fired so conditions can register themselves.
	 *
	 * Passes the condition registry. A condition registered here appears in the
	 * rule builder automatically, driven by its own value schema.
	 *
	 * @since 0.1.0
	 */
	public const REGISTER_CONDITIONS = 'prwc_register_conditions';

	/**
	 * Fired so customer-facing payment method types can register themselves.
	 *
	 * @since 0.1.0
	 */
	public const REGISTER_METHOD_TYPES = 'prwc_register_method_types';

	/**
	 * Filters the routing context immediately before rules are evaluated.
	 *
	 * The last opportunity to add data that custom conditions depend on.
	 * Receives and must return a RoutingContext.
	 *
	 * @since 0.1.0
	 */
	public const FILTER_ROUTING_CONTEXT = 'prwc_routing_context';

	/**
	 * Filters the routing decision after the engine has produced it.
	 *
	 * Receives the decision, the context it was made from, and a
	 * ConnectionDirectoryInterface listing every configured account.
	 *
	 * Overriding the decision is supported -- it is how an add-on distributes
	 * orders across accounts -- but two rules bind anything that does so.
	 *
	 * **Eligibility is not re-checked.** The engine's own checks have already
	 * run by the time this fires, so an override that picks an account which
	 * cannot serve the cart fails at the provider instead of falling back. Call
	 * Connection::canServe() before returning a different account.
	 *
	 * **The answer must be stable for a given context.** This filter runs
	 * twice for every order: once for the cart, which decides the publishable
	 * key the browser mounts its card form against, and again for the order
	 * immediately before the charge. Those two runs must choose the same
	 * account. An override keyed on anything that changes between them -- a
	 * counter, a random number, the clock -- will mount the card form against
	 * one account and create the payment on another, and the payment fails in
	 * the browser with no useful message. Derive the choice from
	 * RoutingContext::hash(), which is the same in both runs and changes only
	 * when the cart itself does.
	 *
	 * An add-on that overrides the decision should record why, using
	 * TraceEntry::forExtension(); the simulator reads the trace, and a trace
	 * that still names the account the engine picked would mislead a merchant
	 * reconciling against it.
	 *
	 * @since 0.1.0
	 */
	public const FILTER_ROUTING_DECISION = 'prwc_routing_decision';

	/**
	 * Fired after a routing decision has been made and logged.
	 *
	 * @since 0.1.0
	 */
	public const ROUTING_DECIDED = 'prwc_routing_decided';

	/**
	 * Fired when an order this plugin routed has been paid.
	 *
	 * Passes the WC_Order, already marked paid, and the uuid of the account
	 * that took the payment.
	 *
	 * This is the only event that reports money actually taken. The routing
	 * hooks fire when a decision is made, which is a different and much
	 * larger set: carts are abandoned, cards are declined, customers retry.
	 * An add-on enforcing a ceiling on what an account may receive, or
	 * reporting on what it has, wants this one.
	 *
	 * Fires for every path an order can reach paid by -- a synchronous
	 * payment, a customer returning from authentication, or a provider
	 * webhook arriving later -- because it listens to WooCommerce's own
	 * woocommerce_payment_complete rather than to any of them individually.
	 *
	 * Orders this plugin did not route are not announced.
	 *
	 * It may fire more than once for an order in unusual circumstances.
	 * Make any increment idempotent per order id rather than assuming
	 * otherwise.
	 *
	 * @since 0.2.0
	 */
	public const PAYMENT_COMPLETED = 'prwc_payment_completed';

	/**
	 * Fired after the plugin has finished wiring itself.
	 *
	 * Passes the plugin version, and a ConnectionDirectoryInterface listing
	 * every configured account. An add-on that renders its own settings screens
	 * should keep the directory from here rather than reading the connections
	 * table, which is internal and may change in any release.
	 *
	 * @since 0.1.0
	 */
	public const BOOTED = 'prwc_booted';

	/**
	 * Filters the extensions promoted on the Payment Router home screen.
	 *
	 * Receives a list of arrays, each with:
	 *
	 *   id          string  Unique slug.
	 *   title       string  Extension name.
	 *   description string  One sentence on what it does.
	 *   url         string  Where "Learn more" goes.
	 *   badge       string  Optional short label, e.g. "Add-on".
	 *   active      bool    Optional; true marks it already installed.
	 *
	 * An add-on that ships its own provider can add itself here, and the
	 * store owner sees it alongside the rest rather than nowhere. Anything
	 * malformed is dropped rather than rendered, so a careless filter cannot
	 * break the screen.
	 *
	 * @since 0.1.0
	 */
	public const FILTER_EXTENSIONS = 'prwc_promoted_extensions';

	/**
	 * Fired on the Payment Router admin screen, once its assets are enqueued.
	 *
	 * Passes the script handle of the admin bundle. An add-on that wants a
	 * tab inside this screen enqueues its own script with that handle as a
	 * dependency, and registers from it:
	 *
	 *     add_action( Hooks::ADMIN_ASSETS, function ( string $handle ): void {
	 *         wp_enqueue_script( 'my-addon', $url, [ $handle ], $ver, true );
	 *     } );
	 *
	 * The dependency is the point. It is what guarantees the host bundle has
	 * run -- and therefore that `window.prwc` exists -- before the add-on's
	 * script does. See assets/admin/src/extend.ts for the JavaScript side.
	 *
	 * Fires on this screen only, and only once the build is present, so a
	 * listener does not have to check which screen it is on.
	 *
	 * @since 0.2.0
	 */
	public const ADMIN_ASSETS = 'prwc_admin_assets';

	/**
	 * Not instantiable.
	 */
	private function __construct() {}
}
