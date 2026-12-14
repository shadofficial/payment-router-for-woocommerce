<?php
declare( strict_types=1 );

namespace PRWC\Platform\WordPress\Checkout;

use Throwable;
use WC_Order;
use WC_Order_Refund;
use PRWC\Contracts\ProviderRegistryInterface;
use PRWC\Contracts\SupportsRefunds;
use PRWC\Domain\CurrencyCode;
use PRWC\Domain\InvalidValueException;
use PRWC\Domain\Money;
use PRWC\Domain\RefundRequest;
use PRWC\Domain\RefundResult;
use PRWC\Persistence\ConnectionRepository;
use PRWC\Persistence\CredentialStore;
use PRWC\Persistence\PersistenceException;
use PRWC\Support\Logging\LoggerInterface;

/**
 * Sends money back to the account it came from.
 *
 * @internal
 *
 * The one rule here, and the reason this is a separate class from
 * PaymentCoordinator: **a refund is never routed**. It goes to the connection
 * recorded on the order when the payment was taken, read from order meta.
 *
 * Re-running the engine for a refund would be the natural-looking mistake --
 * the code is right there and it would work in testing, because the rules
 * usually have not changed. The first time they had, the customer's money
 * would come back out of an account that never received it: one account short,
 * another over, and a reconciliation the merchant cannot do without reading
 * this source. So the engine is not involved, and a missing or unusable
 * recorded connection is a refusal rather than a fallback.
 */
final class RefundCoordinator {

	public function __construct(
		private readonly ConnectionRepository $connections,
		private readonly CredentialStore $credentials,
		private readonly ProviderRegistryInterface $providers,
		private readonly LoggerInterface $logger
	) {}

	/**
	 * @param string $amount Decimal amount to refund, as WooCommerce supplies it.
	 * @param string $reason Merchant-supplied note, may be empty.
	 */
	public function refund( WC_Order $order, string $amount, string $reason = '' ): RefundResult {
		$connectionUuid = (string) $order->get_meta( PaymentCoordinator::META_CONNECTION );
		$reference      = (string) $order->get_meta( PaymentCoordinator::META_REFERENCE );

		if ( '' === $connectionUuid || '' === $reference ) {
			// Either this order was not paid through the router, or it was
			// paid before the reference was recorded. Guessing which account
			// to refund from is not available as an option.
			return $this->refuse( $order, 'no_recorded_payment' );
		}

		$connection = $this->connections->findByUuid( $connectionUuid );

		if ( null === $connection ) {
			// The merchant deleted the account the money went to. The refund
			// has to happen in the provider's own dashboard; this plugin no
			// longer holds credentials for it.
			return $this->refuse( $order, 'connection_deleted' );
		}

		$provider = $this->providers->get( $connection->providerId() );

		if ( ! $provider instanceof SupportsRefunds ) {
			return $this->refuse( $order, 'provider_cannot_refund' );
		}

		try {
			$request = RefundRequest::create(
				$connectionUuid,
				$reference,
				Money::fromDecimalString(
					$amount,
					CurrencyCode::fromString( (string) $order->get_currency() )
				),
				$order->get_id(),
				$this->idempotencyKey( $order, $amount ),
				$reason
			);
		} catch ( InvalidValueException $error ) {
			$this->logger->error(
				'Could not build a refund request.',
				[
					'order_id' => $order->get_id(),
					'error'    => $error->getMessage(),
				]
			);

			return $this->refuse( $order, 'unbuildable_request' );
		}

		try {
			$secrets = $this->credentials->secretsFor( $connectionUuid );
		} catch ( PersistenceException $error ) {
			unset( $error );

			return $this->refuse( $order, 'credentials_unreadable' );
		}

		try {
			$result = $provider->refund( $request, $secrets );
		} catch ( Throwable $error ) {
			$this->logger->error(
				'A payment provider threw while refunding.',
				[
					'order_id'    => $order->get_id(),
					'provider_id' => $provider->id(),
					'error'       => get_class( $error ),
				]
			);

			return RefundResult::failed(
				__( 'The refund could not be completed.', 'payment-router-for-woocommerce' )
			);
		} finally {
			$secrets = [];
			unset( $secrets );
		}

		$this->logger->info(
			'Refund attempted.',
			[
				'order_id'        => $order->get_id(),
				'connection_uuid' => $connectionUuid,
				'status'          => $result->status()->value,
			]
		);

		return $result;
	}

	/**
	 * Stable for one refund, different for the next.
	 *
	 * Without this a double-clicked Refund button sends the money back twice,
	 * exactly as a double-clicked Pay button would charge twice -- which the
	 * payment path has always guarded against and this one did not.
	 *
	 * Keyed on the WooCommerce refund record rather than the amount, because
	 * two partial refunds of the same amount against the same order are a
	 * perfectly ordinary thing for a merchant to do, and a key derived from
	 * the amount would make Stripe replay the first one and silently swallow
	 * the second. wc_create_refund() saves that record before calling the
	 * gateway, so by the time this runs it is the newest one on the order.
	 *
	 * @param string $amount Decimal amount, used only when no record exists.
	 */
	private function idempotencyKey( WC_Order $order, string $amount ): string {
		$refunds = $order->get_refunds();
		$latest  = $refunds[0] ?? null;

		// A refund made programmatically, without a WooCommerce record. The
		// count keeps a second deliberate refund of the same amount distinct.
		$discriminator = $latest instanceof WC_Order_Refund
			? 'refund:' . $latest->get_id()
			: 'amount:' . $amount . ':' . count( $refunds );

		return hash(
			'sha256',
			$order->get_id() . '|' . $order->get_order_key() . '|' . $discriminator
		);
	}

	private function refuse( WC_Order $order, string $reason ): RefundResult {
		$this->logger->error(
			'Refusing to refund.',
			[
				'order_id' => $order->get_id(),
				'reason'   => $reason,
			]
		);

		return RefundResult::failed(
			__( 'This order cannot be refunded automatically. Refund it in the provider dashboard instead.', 'payment-router-for-woocommerce' )
		);
	}
}
