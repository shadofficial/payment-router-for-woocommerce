<?php
declare( strict_types=1 );

namespace PRWC\Rest;

use WC_Order;
use PRWC\Domain\PaymentStatus;
use PRWC\Platform\WordPress\Checkout\PaymentConfirmer;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Lets the checkout ask the server to settle an order it has just authenticated.
 *
 * @internal
 *
 * Called once, from onCheckoutSuccess, after the customer completes 3-D
 * Secure and before the block checkout redirects. Its whole job is to turn
 * "the browser says authentication worked" into "the provider says this was
 * paid", which are different claims from different parties.
 *
 * Authentication is deliberately not the admin capability used everywhere
 * else in this namespace. The person who needs this endpoint is the shopper,
 * usually a guest with no account at all; requiring manage_woocommerce would
 * mean no real customer could ever complete a 3-D Secure payment. Instead the
 * caller proves they hold the order key -- the same unguessable per-order
 * secret WooCommerce itself accepts for guest access to order-received and
 * order-pay pages.
 *
 * The request supplies no facts about the payment. It names an order and
 * proves it may act on it; everything else comes from order meta written
 * before the charge, and from the provider's own answer.
 */
final class CheckoutController {

	public function __construct(
		private readonly PaymentConfirmer $confirmer
	) {}

	/**
	 * @param non-falsy-string $restNamespace REST namespace to register under.
	 */
	public function registerRoutes( string $restNamespace ): void {
		register_rest_route(
			$restNamespace,
			'/checkout/confirm',
			[
				[
					'methods'             => 'POST',
					'callback'            => [ $this, 'confirm' ],
					// Authorisation is per-order and happens in the callback,
					// against the order key. There is no capability that
					// describes "the person who is paying for this order".
					'permission_callback' => '__return_true',
					'args'                => [
						'order_id'  => [
							'required'          => true,
							'type'              => 'integer',
							'sanitize_callback' => 'absint',
						],
						'order_key' => [
							'required'          => true,
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						],
					],
				],
			]
		);
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function confirm( WP_REST_Request $request ) {
		$orderId  = (int) $request->get_param( 'order_id' );
		$orderKey = (string) $request->get_param( 'order_key' );

		$order = $orderId > 0 ? wc_get_order( $orderId ) : false;

		if ( ! $order instanceof WC_Order || ! $this->mayConfirm( $order, $orderKey ) ) {
			// One answer for "no such order" and "not your order". Telling
			// the two apart would let anyone walk the id space and learn
			// which orders exist.
			return new WP_Error(
				'prwc_not_found',
				__( 'Not found.', 'payment-router-for-woocommerce' ),
				[ 'status' => 404 ]
			);
		}

		$result = $this->confirmer->confirm( $order );

		return new WP_REST_Response(
			[
				'paid'   => PaymentStatus::Succeeded === $result->status(),
				'status' => $result->status()->value,
			],
			200
		);
	}

	/**
	 * Whether this caller may act on this order.
	 *
	 * hash_equals because the comparison is against a secret and a timing
	 * difference would leak it a character at a time. Shop managers are
	 * allowed through without a key so that an order paid from the admin's
	 * order-pay screen can still be confirmed.
	 */
	private function mayConfirm( WC_Order $order, string $orderKey ): bool {
		$expected = (string) $order->get_order_key();

		if ( '' !== $expected && '' !== $orderKey && hash_equals( $expected, $orderKey ) ) {
			return true;
		}

		return current_user_can( Permissions::CAPABILITY );
	}
}
