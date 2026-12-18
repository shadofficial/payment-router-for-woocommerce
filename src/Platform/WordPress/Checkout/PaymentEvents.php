<?php
declare( strict_types=1 );

namespace PRWC\Platform\WordPress\Checkout;

use WC_Order;
use PRWC\Contracts\Hooks;

/**
 * Announces that a routed order has been paid.
 *
 * @internal The class is internal; the hook it fires is public API.
 *
 * An add-on that needs to know what a merchant account has actually taken --
 * a cap, a ceiling imposed by an acquirer, a report -- cannot get it from
 * anywhere else. The routing hooks fire when a decision is made, which is not
 * the same thing: carts are abandoned, cards are declined, customers retry.
 * Only this plugin knows both that an order was paid and which account took
 * it, because it is the one that stored that.
 *
 * ## Why one listener rather than three announcements
 *
 * An order reaches paid down three paths here: the gateway completing a
 * synchronous payment, PaymentConfirmer completing one the customer returned
 * from authenticating, and WebhookProcessor completing one the provider told
 * us about later. Firing from each would mean three places to keep in step,
 * and the failure mode of forgetting a fourth is an add-on that silently
 * undercounts.
 *
 * All three go through WC_Order::payment_complete(), and WooCommerce fires
 * woocommerce_payment_complete inside it. Listening there covers every path,
 * including any added later, without those paths having to know this exists.
 *
 * ## What is guaranteed
 *
 * Only that the order was paid and that this plugin routed it. Orders this
 * plugin did not route are skipped -- a store may have other gateways, and an
 * add-on counting against a merchant account should not be told about a
 * payment taken somewhere else entirely.
 *
 * Not guaranteed: that it fires exactly once. payment_complete() is itself
 * guarded against repeating for an order already paid, so in practice it does,
 * but a listener keeping a running total should make its own increment
 * idempotent per order rather than rely on that.
 */
final class PaymentEvents {

	public function register(): void {
		add_action( 'woocommerce_payment_complete', [ $this, 'announce' ] );
	}

	/**
	 * @param mixed $orderId The order WooCommerce just marked paid.
	 */
	public function announce( $orderId ): void {
		if ( ! is_numeric( $orderId ) ) {
			return;
		}

		$order = wc_get_order( (int) $orderId );

		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$connectionUuid = (string) $order->get_meta( PaymentCoordinator::META_CONNECTION );

		if ( '' === $connectionUuid ) {
			// Paid through something else. Not ours to announce.
			return;
		}

		/**
		 * Fires when an order this plugin routed has been paid.
		 *
		 * The one event that says a merchant account actually took money,
		 * as opposed to having been chosen. Use it for anything that counts
		 * what an account has received; the routing hooks fire on decisions,
		 * which include carts nobody ever pays for.
		 *
		 * May fire more than once for an order in unusual circumstances, so
		 * make any increment idempotent per order id.
		 *
		 * @since 0.2.0
		 *
		 * @param WC_Order $order          The order, already marked paid.
		 * @param string   $connectionUuid The account that took the payment.
		 */
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- the name is a Hooks:: constant, which the sniff cannot resolve; PRWC\Tests\Unit\Contracts\HooksTest asserts every one of them is prefixed.
		do_action( Hooks::PAYMENT_COMPLETED, $order, $connectionUuid );
	}
}
