<?php
declare( strict_types=1 );

namespace PRWC\Platform\WordPress\Webhooks;

use WC_Order;
use PRWC\Domain\WebhookEvent;
use PRWC\Domain\WebhookEventType;
use PRWC\Platform\WordPress\Checkout\PaymentCoordinator;
use PRWC\Support\Logging\LoggerInterface;
use PRWC\Support\Webhooks\WebhookOwnership;

/**
 * Applies a verified webhook to the order it concerns.
 *
 * @internal
 *
 * Finds the order by the payment reference stored when the payment was taken.
 * That reference is written to order meta before the provider is called, so
 * even a payment that failed mid-flight is findable -- which is exactly when a
 * webhook is most useful.
 *
 * A match on the reference is not enough to act. The order must also belong to
 * the connection whose secret signed the delivery: a signature authenticates a
 * connection, and authority over one connection's payments is not authority
 * over another's. See WebhookOwnership, which is where that rule lives.
 *
 * Every branch is idempotent at the WooCommerce level as well as the delivery
 * level. The replay guard upstream makes a repeat unlikely; payment_complete()
 * being safe to call twice makes it harmless.
 */
final class WebhookProcessor {

	public function __construct(
		private readonly LoggerInterface $logger
	) {}

	public function process( string $connectionUuid, WebhookEvent $event ): void {
		$order = $this->findOrder( $event->paymentReference() );

		if ( null !== $order && ! $this->ownedBy( $order, $connectionUuid, $event ) ) {
			return;
		}

		if ( null === $order ) {
			// Common and not an error: events arrive for payments made outside
			// this store, and for intents abandoned before an order existed.
			$this->logger->info(
				'A webhook referenced a payment with no matching order.',
				[
					'connection_uuid' => $connectionUuid,
					'event_type'      => $event->type()->value,
				]
			);

			return;
		}

		match ( $event->type() ) {
			WebhookEventType::PaymentSucceeded => $this->complete( $order, $event ),
			WebhookEventType::PaymentFailed    => $this->fail( $order ),
			WebhookEventType::RefundSucceeded  => $this->noteRefund( $order, $event ),
			WebhookEventType::DisputeOpened    => $this->noteDispute( $order ),
		};

		$order->save();
	}

	/**
	 * A pending payment finally landed.
	 */
	private function complete( WC_Order $order, WebhookEvent $event ): void {
		if ( $order->is_paid() ) {
			return;
		}

		// payment_complete() is itself guarded: it reduces stock and moves the
		// order out of pending exactly once.
		$order->payment_complete( $event->paymentReference() );

		$order->add_order_note(
			__( 'Payment confirmed by the provider.', 'payment-router-for-woocommerce' )
		);
	}

	private function fail( WC_Order $order ): void {
		if ( $order->is_paid() ) {
			// The provider says a payment failed, but this order is already
			// paid -- a later successful attempt, most likely. Not acted on,
			// because failing a paid order would be worse than a stale note.
			$order->add_order_note(
				__( 'The provider reported a failed payment attempt after this order was paid.', 'payment-router-for-woocommerce' )
			);

			return;
		}

		$order->update_status(
			'failed',
			__( 'The provider reported that the payment failed.', 'payment-router-for-woocommerce' )
		);
	}

	/**
	 * Refunded at the provider rather than through WooCommerce.
	 *
	 * Recorded as a note rather than creating a WooCommerce refund object. A
	 * refund made in the provider's dashboard has no WooCommerce line items
	 * behind it, and inventing them would put numbers in the store's reports
	 * that no one entered.
	 */
	private function noteRefund( WC_Order $order, WebhookEvent $event ): void {
		$amount = $event->amount();

		$order->add_order_note(
			sprintf(
				/* translators: %s: refunded amount, or "unknown amount". */
				__( 'The provider reported a refund of %s. It was not made through WooCommerce, so no refund record was created here.', 'payment-router-for-woocommerce' ),
				null === $amount ? __( 'an unknown amount', 'payment-router-for-woocommerce' ) : $amount->toDecimalString()
			)
		);
	}

	private function noteDispute( WC_Order $order ): void {
		// Not a status change: whether a dispute ends an order is the
		// merchant's decision, and automating it would hide money moving.
		$order->add_order_note(
			__( 'The customer disputed this payment with their bank. Respond in the provider dashboard.', 'payment-router-for-woocommerce' )
		);
	}

	/**
	 * Whether this delivery may act on this order, complaining if not.
	 *
	 * A mismatch is never routine. It means a connection presented a verified
	 * signature alongside a payment reference belonging to a different
	 * connection's order, which is either a misconfiguration worth finding or
	 * an attempt worth seeing. Logged as a warning with enough context to
	 * investigate, and with no part of the signature or secret in it.
	 */
	private function ownedBy( WC_Order $order, string $connectionUuid, WebhookEvent $event ): bool {
		$owner = (string) $order->get_meta( PaymentCoordinator::META_CONNECTION );

		if ( WebhookOwnership::permits( $connectionUuid, $owner ) ) {
			return true;
		}

		$this->logger->warning(
			'A webhook referenced an order belonging to another connection, and was not acted on.',
			[
				'connection_uuid' => $connectionUuid,
				'order_id'        => $order->get_id(),
				'order_owner'     => '' === $owner ? '(not routed by this plugin)' : $owner,
				'event_type'      => $event->type()->value,
			]
		);

		return false;
	}

	/**
	 * Find the order carrying this payment reference.
	 */
	private function findOrder( string $reference ): ?WC_Order {
		if ( '' === $reference ) {
			return null;
		}

		$orders = wc_get_orders(
			[
				'limit'      => 1,
				'meta_key'   => PaymentCoordinator::META_REFERENCE, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- indexed by HPOS, and there is no other handle on the order.
				'meta_value' => $reference, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'return'     => 'objects',
			]
		);

		if ( ! is_array( $orders ) || [] === $orders ) {
			return null;
		}

		$order = reset( $orders );

		return $order instanceof WC_Order ? $order : null;
	}
}
