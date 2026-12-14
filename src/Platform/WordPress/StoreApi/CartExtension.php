<?php
declare( strict_types=1 );

namespace PRWC\Platform\WordPress\StoreApi;

use PRWC\Contracts\ProviderRegistryInterface;
use PRWC\Persistence\ConnectionRepository;
use PRWC\Persistence\CredentialStore;
use PRWC\Platform\WordPress\Checkout\ProvisionalDecisionStore;
use PRWC\Platform\WordPress\Routing\RoutingService;
use PRWC\Support\Logging\LoggerInterface;

/**
 * Puts the provisional routing decision on the cart response.
 *
 * @internal
 *
 * This is the first half of two-phase routing. Routing data rides along on
 * `wc/store/v1/cart` under `extensions.prwc`, so every cart mutation refreshes
 * it for free -- no extra endpoint, no polling, and no window in which the
 * client's idea of the cart and its idea of the routing disagree.
 *
 * What the client does with it: re-mount its payment fields when
 * `connection_uuid` changes, and hide the payment method when `can_pay` is
 * false. An uncovered cart therefore shows no payment method rather than
 * failing at the end of checkout.
 *
 * What is NOT here: anything secret. This payload is public to anyone who can
 * see their own cart. The connection uuid is an opaque identifier, and
 * provider data comes from describe(), which is handed public configuration
 * only.
 *
 * The decision carried here is provisional and is never trusted for payment.
 * It is re-resolved against the real order before money moves.
 */
final class CartExtension {

	public const NAMESPACE = 'prwc';

	public function __construct(
		private readonly RoutingService $routing,
		private readonly ConnectionRepository $connections,
		private readonly CredentialStore $credentials,
		private readonly ProviderRegistryInterface $providers,
		private readonly ProvisionalDecisionStore $provisional,
		private readonly LoggerInterface $logger
	) {}

	public function register(): void {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			return;
		}

		woocommerce_store_api_register_endpoint_data(
			[
				'endpoint'        => 'cart',
				'namespace'       => self::NAMESPACE,
				'data_callback'   => [ $this, 'data' ],
				'schema_callback' => [ $this, 'schema' ],
				'schema_type'     => ARRAY_A,
			]
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function data(): array {
		$decision = $this->routing->decideForCart();

		if ( null === $decision ) {
			return $this->unavailable( 'no_cart' );
		}

		$this->provisional->remember( $decision->contextHash() );

		if ( ! $decision->isRouted() ) {
			// The reason is included because it is actionable for the merchant
			// looking at their own store, and meaningless to anyone else.
			return $this->unavailable( $decision->reason()->value );
		}

		$connectionUuid = (string) $decision->connectionUuid();
		$connection     = $this->connections->findByUuid( $connectionUuid );

		if ( null === $connection ) {
			return $this->unavailable( 'connection_missing' );
		}

		$provider = $this->providers->get( $connection->providerId() );

		if ( null === $provider ) {
			// A connection whose provider add-on is inactive cannot take a
			// payment, so the method is hidden rather than offered and failed.
			$this->logger->warning(
				'A routed connection has no active provider.',
				[
					'connection_uuid' => $connectionUuid,
					'provider_id'     => $connection->providerId(),
				]
			);

			return $this->unavailable( 'provider_unavailable' );
		}

		return [
			'can_pay'         => true,
			'reason'          => $decision->reason()->value,
			'connection_uuid' => $connectionUuid,
			'context_hash'    => $decision->contextHash(),
			'provider'        => $provider->describe(
				$this->credentials->publicConfigFor( $connectionUuid )
			),
		];
	}

	/**
	 * @param string $reason Why nothing can be paid.
	 *
	 * @return array<string, mixed>
	 */
	private function unavailable( string $reason ): array {
		return [
			'can_pay'         => false,
			'reason'          => $reason,
			'connection_uuid' => '',
			'context_hash'    => '',
			'provider'        => [],
		];
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	public function schema(): array {
		return [
			'can_pay'         => [
				'description' => __( 'Whether this cart can currently be routed to an account.', 'payment-router-for-woocommerce' ),
				'type'        => 'boolean',
				'context'     => [ 'view', 'edit' ],
				'readonly'    => true,
			],
			'reason'          => [
				'description' => __( 'Why the cart can or cannot be routed.', 'payment-router-for-woocommerce' ),
				'type'        => 'string',
				'context'     => [ 'view', 'edit' ],
				'readonly'    => true,
			],
			'connection_uuid' => [
				'description' => __( 'Identifier of the account this cart would settle to.', 'payment-router-for-woocommerce' ),
				'type'        => 'string',
				'context'     => [ 'view', 'edit' ],
				'readonly'    => true,
			],
			'context_hash'    => [
				'description' => __( 'Fingerprint of the cart facts this decision was made from.', 'payment-router-for-woocommerce' ),
				'type'        => 'string',
				'context'     => [ 'view', 'edit' ],
				'readonly'    => true,
			],
			'provider'        => [
				'description' => __( 'Non-secret data the browser needs to present this provider.', 'payment-router-for-woocommerce' ),
				'type'        => 'object',
				'context'     => [ 'view', 'edit' ],
				'readonly'    => true,
			],
		];
	}
}
