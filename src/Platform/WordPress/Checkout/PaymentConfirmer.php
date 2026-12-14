<?php
declare( strict_types=1 );

namespace PRWC\Platform\WordPress\Checkout;

use Throwable;
use WC_Order;
use PRWC\Contracts\ProviderRegistryInterface;
use PRWC\Contracts\SupportsPaymentStatus;
use PRWC\Domain\PaymentResult;
use PRWC\Domain\PaymentStatus;
use PRWC\Persistence\ConnectionRepository;
use PRWC\Persistence\CredentialStore;
use PRWC\Persistence\PersistenceException;
use PRWC\Support\Logging\LoggerInterface;

/**
 * Settles an order whose payment finished in the browser.
 *
 * @internal
 *
 * The last step of a 3-D Secure payment. The customer authenticates with
 * their bank, Stripe.js reports success, and the block checkout is ready to
 * redirect -- but at that moment the order is still pending and nothing the
 * server has seen says otherwise. The browser's claim is not evidence: it is
 * the customer's own software, reporting on whether the customer paid.
 *
 * So this re-asks the provider. Everything it acts on comes from either the
 * order (meta written before the charge) or the provider's own answer; the
 * request that triggers it supplies no facts at all beyond which order to
 * look at.
 *
 * Why this exists when webhooks already do it: a webhook arrives when it
 * arrives, and on a local or firewalled site it may never arrive. Without
 * this, a customer completing 3-D Secure lands on an order-received page for
 * an order still marked pending. Both paths end in the same guarded
 * payment_complete(), so whichever gets there first wins and the other is a
 * no-op.
 */
final class PaymentConfirmer {

	public function __construct(
		private readonly ConnectionRepository $connections,
		private readonly CredentialStore $credentials,
		private readonly ProviderRegistryInterface $providers,
		private readonly LoggerInterface $logger
	) {}

	/**
	 * Ask the provider how this order's payment ended, and apply the answer.
	 */
	public function confirm( WC_Order $order ): PaymentResult {
		$reference = (string) $order->get_meta( PaymentCoordinator::META_REFERENCE );

		// Already settled, by a webhook that beat us here or by a second call
		// from a retried request. Reported as success without asking again:
		// the question has been answered and money has moved.
		if ( $order->is_paid() ) {
			return PaymentResult::succeeded( $reference, [ 'status' => 'already_paid' ] );
		}

		$connectionUuid = (string) $order->get_meta( PaymentCoordinator::META_CONNECTION );

		if ( '' === $reference || '' === $connectionUuid ) {
			// Nothing was ever sent to a provider for this order, so there is
			// nothing to confirm. Not an error: an order can reach here after
			// a payment that failed before it started.
			return PaymentResult::failed(
				__( 'This order has no payment to confirm.', 'payment-router-for-woocommerce' )
			);
		}

		$connection = $this->connections->findByUuid( $connectionUuid );

		if ( null === $connection ) {
			return $this->unconfirmable( $order, 'connection_missing' );
		}

		$provider = $this->providers->get( $connection->providerId() );

		if ( ! $provider instanceof SupportsPaymentStatus ) {
			// The provider cannot be asked. The webhook remains the only way
			// this order will settle, which is a wait rather than a failure.
			return $this->unconfirmable( $order, 'provider_cannot_report' );
		}

		try {
			$secrets = $this->credentials->secretsFor( $connectionUuid );
		} catch ( PersistenceException $error ) {
			unset( $error );

			return $this->unconfirmable( $order, 'credentials_unreadable' );
		}

		try {
			$result = $provider->paymentStatus( $reference, $secrets );
		} catch ( Throwable $error ) {
			// Same rule as taking the payment: a provider throwing is never a
			// fatal checkout, and its message never reaches the customer.
			$this->logger->error(
				'A payment provider threw while confirming.',
				[
					'order_id'    => $order->get_id(),
					'provider_id' => $provider->id(),
					'error'       => get_class( $error ),
				]
			);

			return $this->unconfirmable( $order, 'provider_threw' );
		} finally {
			$secrets = [];
			unset( $secrets );
		}

		// The charge only exists once the payment is confirmed, so this is
		// where the card, fee and receipt actually arrive.
		PaymentCoordinator::recordDetails( $order, $result->context() );

		$this->apply( $order, $result );

		return $result;
	}

	/**
	 * Move the order to match what the provider said.
	 */
	private function apply( WC_Order $order, PaymentResult $result ): void {
		$reference = '' === $result->reference()
			? (string) $order->get_meta( PaymentCoordinator::META_REFERENCE )
			: $result->reference();

		match ( $result->status() ) {
			// payment_complete() reduces stock and moves the order out of
			// pending exactly once, so racing a webhook here is harmless.
			PaymentStatus::Succeeded => $this->complete( $order, $reference ),

			// Authentication was abandoned or declined. Marked failed so the
			// customer can try again rather than leaving an order that looks
			// like it may yet pay.
			PaymentStatus::Failed => $order->update_status(
				'failed',
				__( 'The provider reported that the payment was not completed.', 'payment-router-for-woocommerce' )
			),

			// Still in flight at the provider -- an asynchronous method, or a
			// charge Stripe has not finished. Left alone for the webhook.
			PaymentStatus::Pending => null,
		};

		$order->save();

		$this->logger->info(
			'Confirmed a payment with its provider.',
			[
				'order_id' => $order->get_id(),
				'status'   => $result->status()->value,
			]
		);
	}

	private function complete( WC_Order $order, string $reference ): void {
		$order->payment_complete( $reference );

		$order->add_order_note(
			__( 'Payment confirmed with the provider after the customer completed authentication.', 'payment-router-for-woocommerce' )
		);
	}

	/**
	 * Could not get an answer. The order is left exactly as it was.
	 */
	private function unconfirmable( WC_Order $order, string $reason ): PaymentResult {
		$this->logger->warning(
			'Could not confirm a payment with its provider.',
			[
				'order_id' => $order->get_id(),
				'reason'   => $reason,
			]
		);

		return PaymentResult::pending(
			(string) $order->get_meta( PaymentCoordinator::META_REFERENCE ),
			[ 'status' => 'unconfirmed' ]
		);
	}
}
