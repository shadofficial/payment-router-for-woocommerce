<?php
declare( strict_types=1 );

namespace PRWC\Platform\WordPress\Checkout;

use Throwable;
use WC_Order;
use PRWC\Contracts\ChoosesPaymentMethods;
use PRWC\Contracts\ProviderRegistryInterface;
use PRWC\Domain\CurrencyCode;
use PRWC\Domain\InvalidValueException;
use PRWC\Domain\Money;
use PRWC\Domain\PaymentRequest;
use PRWC\Domain\PaymentResult;
use PRWC\Domain\RoutingDecision;
use PRWC\Persistence\ConnectionRepository;
use PRWC\Persistence\CredentialStore;
use PRWC\Persistence\PersistenceException;
use PRWC\Platform\WordPress\Routing\RoutingService;
use PRWC\Support\Logging\LoggerInterface;

/**
 * Decides, checks, and then pays -- in that order.
 *
 * @internal
 *
 * The authoritative half of two-phase routing. Everything the cart said is
 * treated as a hint; the decision that moves money is made here, against the
 * order, immediately before the provider is called.
 *
 * Fails closed at every step. A missing connection, an inactive provider,
 * unreadable credentials, a provider that throws -- each aborts the payment
 * rather than falling back to some other account. There is no sensible default
 * when the question is "whose money is this": being wrong costs a merchant a
 * settlement in someone else's account and a reconciliation they cannot do.
 */
final class PaymentCoordinator {

	/**
	 * Order meta recording where a payment was routed, for support and
	 * reconciliation. Written before the provider is called, so an order that
	 * fails mid-payment still says what it was attempting.
	 */
	public const META_CONNECTION = '_prwc_connection_uuid';
	public const META_RULE       = '_prwc_rule_uuid';
	public const META_HASH       = '_prwc_context_hash';
	public const META_REFERENCE  = '_prwc_payment_reference';

	/**
	 * Which key set took the money: 'test' or 'live'.
	 *
	 * Recorded per order rather than read from the account later, because
	 * the account's mode can be switched afterwards -- and then every past
	 * order would claim to have been paid through whichever set is current.
	 */
	public const META_MODE = '_prwc_mode';

	/**
	 * Provider details worth keeping, as meta key => result-context key.
	 *
	 * An allowlist, and that direction matters. The result context is a
	 * provider-supplied bag that also carries `client_secret`, which permits
	 * confirming the payment and must never be written anywhere durable.
	 * Copying the bag and removing known secrets would fail open the first
	 * time a provider added one; naming what may be kept fails closed.
	 *
	 * @var array<string, string>
	 */
	public const META_DETAILS = [
		'_prwc_charge_id'   => 'charge_id',
		'_prwc_card_brand'  => 'card_brand',
		'_prwc_card_last4'  => 'card_last4',
		'_prwc_fee'         => 'fee',
		'_prwc_net'         => 'net',
		'_prwc_receipt_url' => 'receipt_url',
	];

	/**
	 * Copy the allowlisted details from a result onto an order.
	 *
	 * Shared with PaymentConfirmer: a card charged in one step and one
	 * confirmed after 3-D Secure should leave the same record behind, and
	 * two copies of this logic would eventually disagree about which.
	 *
	 * @param array<string, mixed> $context Provider result context.
	 */
	public static function recordDetails( WC_Order $order, array $context ): void {
		foreach ( self::META_DETAILS as $meta => $key ) {
			$value = $context[ $key ] ?? null;

			if ( is_string( $value ) && '' !== $value ) {
				$order->update_meta_data( $meta, $value );
			}
		}
	}

	public function __construct(
		private readonly RoutingService $routing,
		private readonly ConnectionRepository $connections,
		private readonly CredentialStore $credentials,
		private readonly ProviderRegistryInterface $providers,
		private readonly ProvisionalDecisionStore $provisional,
		private readonly LoggerInterface $logger
	) {}

	/**
	 * Route and pay for one order.
	 */
	public function pay( WC_Order $order ): PaymentResult {
		$decision = $this->routing->decideForOrder( $order );

		if ( null === $decision || ! $decision->isRouted() ) {
			$this->logger->error(
				'Refusing to take a payment that cannot be routed.',
				[
					'order_id' => $order->get_id(),
					'reason'   => null === $decision ? 'unreadable_order' : $decision->reason()->value,
				]
			);

			return PaymentResult::failed(
				__( 'This order cannot be paid for right now.', 'payment-router-for-woocommerce' )
			);
		}

		if ( ! $this->cartStillMatches( $decision, $order ) ) {
			return PaymentResult::failed(
				__( 'Your cart changed while you were paying. Please review it and try again.', 'payment-router-for-woocommerce' )
			);
		}

		return $this->send( $order, $decision );
	}

	/**
	 * Compare the order against the cart the customer was last shown.
	 *
	 * Both hashes are computed server-side -- one when the cart response was
	 * built, one from the order just now -- so this compares two of our own
	 * measurements rather than trusting anything the client sent.
	 *
	 * A missing provisional hash is NOT treated as a mismatch. Orders created
	 * outside the block checkout, or in a session that has since been cleared,
	 * have nothing to compare against, and refusing those would break
	 * legitimate payments to protect against a change that cannot be detected
	 * anyway. The order-side decision is still authoritative.
	 */
	private function cartStillMatches( RoutingDecision $decision, WC_Order $order ): bool {
		$provisional = $this->provisional->recall();

		if ( null === $provisional ) {
			return true;
		}

		if ( hash_equals( $provisional, $decision->contextHash() ) ) {
			return true;
		}

		$this->logger->warning(
			'Aborting payment: the order no longer matches the cart it was quoted from.',
			[ 'order_id' => $order->get_id() ]
		);

		return false;
	}

	private function send( WC_Order $order, RoutingDecision $decision ): PaymentResult {
		$connectionUuid = (string) $decision->connectionUuid();
		$connection     = $this->connections->findByUuid( $connectionUuid );

		if ( null === $connection || ! $connection->isEnabled() ) {
			return $this->refuse( $order, 'connection_unavailable', $connectionUuid );
		}

		$provider = $this->providers->get( $connection->providerId() );

		if ( null === $provider ) {
			return $this->refuse( $order, 'provider_unavailable', $connectionUuid );
		}

		try {
			$request = $this->buildRequest( $order, $decision );
		} catch ( InvalidValueException $error ) {
			$this->logger->error(
				'Could not build a payment request.',
				[
					'order_id' => $order->get_id(),
					'error'    => $error->getMessage(),
				]
			);

			return $this->refuse( $order, 'unbuildable_request', $connectionUuid );
		}

		if ( ! $provider->supports( $request->amount()->currency()->toString() ) ) {
			return $this->refuse( $order, 'currency_unsupported', $connectionUuid );
		}

		$this->recordRouting( $order, $decision );

		try {
			$credentials = $this->credentials->secretsFor( $connectionUuid );

			// The account's chosen set of payment methods, for the key set
			// that is paying. It is public configuration, not a secret, but
			// pay() is where the provider needs it: the payment has to be
			// created with the same set the browser offered.
			if ( $provider instanceof ChoosesPaymentMethods ) {
				$choice = $this->credentials->publicConfigFor( $connectionUuid )[ ChoosesPaymentMethods::CONFIG_KEY ] ?? null;

				if ( is_string( $choice ) && '' !== $choice ) {
					$credentials[ ChoosesPaymentMethods::CONFIG_KEY ] = $choice;
				}
			}
		} catch ( PersistenceException $error ) {
			unset( $error );

			return $this->refuse( $order, 'credentials_unreadable', $connectionUuid );
		}

		try {
			$result = $provider->pay( $request, $credentials );
		} catch ( Throwable $error ) {
			// A provider throwing is a failed payment, never a fatal checkout.
			// The message is not surfaced: it comes from third-party code and
			// may contain anything, including a credential.
			$this->logger->error(
				'A payment provider threw.',
				[
					'order_id'    => $order->get_id(),
					'provider_id' => $provider->id(),
					'error'       => get_class( $error ),
				]
			);

			return PaymentResult::failed(
				__( 'The payment could not be completed. Please try again.', 'payment-router-for-woocommerce' )
			);
		} finally {
			// Shorten the window in which decrypted keys sit in memory.
			$credentials = [];
			unset( $credentials );
		}

		if ( '' !== $result->reference() ) {
			$order->update_meta_data( self::META_REFERENCE, $result->reference() );
		}

		$order->update_meta_data( self::META_MODE, $this->credentials->modeFor( $connectionUuid ) );
		self::recordDetails( $order, $result->context() );
		$order->save();

		$this->logger->info(
			'Payment attempted.',
			[
				'order_id'        => $order->get_id(),
				'connection_uuid' => $connectionUuid,
				'provider_id'     => $provider->id(),
				'status'          => $result->status()->value,
			]
		);

		return $result;
	}

	/**
	 * @throws InvalidValueException When the order's totals cannot be represented.
	 */
	private function buildRequest( WC_Order $order, RoutingDecision $decision ): PaymentRequest {
		$currency = CurrencyCode::fromString( (string) $order->get_currency() );
		$amount   = Money::fromDecimalString( (string) $order->get_total(), $currency );

		return PaymentRequest::create(
			(string) $decision->connectionUuid(),
			$amount,
			$order->get_id(),
			$decision->contextHash(),
			$this->idempotencyKey( $order ),
			[
				'order_number' => $order->get_order_number(),
				'rule_uuid'    => $decision->ruleUuid(),
			]
		);
	}

	/**
	 * Stable for one order and one total.
	 *
	 * Derived rather than random so that a retry of the same attempt reuses
	 * it: a customer double-clicking Pay must not produce two charges. It
	 * changes when the total changes, because that is a different payment.
	 */
	private function idempotencyKey( WC_Order $order ): string {
		return hash( 'sha256', $order->get_id() . '|' . $order->get_order_key() . '|' . $order->get_total() );
	}

	private function recordRouting( WC_Order $order, RoutingDecision $decision ): void {
		$order->update_meta_data( self::META_CONNECTION, (string) $decision->connectionUuid() );
		$order->update_meta_data( self::META_RULE, (string) $decision->ruleUuid() );
		$order->update_meta_data( self::META_HASH, $decision->contextHash() );
		$order->save();
	}

	private function refuse( WC_Order $order, string $reason, string $connectionUuid ): PaymentResult {
		$this->logger->error(
			'Refusing to take a payment.',
			[
				'order_id'        => $order->get_id(),
				'connection_uuid' => $connectionUuid,
				'reason'          => $reason,
			]
		);

		return PaymentResult::failed(
			__( 'This order cannot be paid for right now.', 'payment-router-for-woocommerce' )
		);
	}
}
