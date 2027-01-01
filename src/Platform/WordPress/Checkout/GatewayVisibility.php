<?php
declare( strict_types=1 );

namespace PRWC\Platform\WordPress\Checkout;

use WC_Order;
use PRWC\Domain\RoutingContext;
use PRWC\Persistence\GatewayRuleStore;
use PRWC\Platform\WordPress\Routing\ContextFactory;
use PRWC\Platform\WordPress\Routing\RoutingService;
use PRWC\Routing\Gateways\GatewayFilter;
use PRWC\Support\Logging\LoggerInterface;

/**
 * Applies the payment method rules to what checkout offers.
 *
 * @internal
 *
 * Through WooCommerce's own list of available payment methods, which the
 * classic checkout, the block checkout's cart data and both checkouts'
 * order validation all read. So a hidden method is not just out of sight:
 * an order placed with it anyway is refused by WooCommerce itself.
 *
 * Decided again on every call, because the cart and the customer's address
 * change during checkout. Before an address is entered, conditions on country
 * cannot hold; the rule is checked again when the order is placed, with the
 * address known.
 */
final class GatewayVisibility {

	public function __construct(
		private readonly GatewayRuleStore $store,
		private readonly GatewayFilter $filter,
		private readonly ContextFactory $contexts,
		private readonly RoutingService $routing,
		private readonly LoggerInterface $logger
	) {}

	/**
	 * @param mixed $gateways Available payment methods, keyed by id.
	 *
	 * @return mixed
	 */
	public function filter( $gateways ) {
		if ( ! is_array( $gateways ) || [] === $gateways ) {
			return $gateways;
		}

		// Admin screens list gateways for configuration, not for a customer.
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $gateways;
		}

		$rules = $this->store->all();

		if ( [] === $rules ) {
			return $gateways;
		}

		$context = $this->context();

		if ( null === $context ) {
			return $gateways;
		}

		$result = $this->filter->apply(
			$rules,
			$this->routing->prepare( $context ),
			array_map( 'strval', array_keys( $gateways ) )
		);

		foreach ( $result->skipped() as $step ) {
			$this->logger->warning(
				'A payment method rule was not applied because it would have left no way to pay.',
				[ 'rule_uuid' => $step->ruleUuid ]
			);
		}

		return array_intersect_key( $gateways, array_flip( $result->visible ) );
	}

	/**
	 * The order being paid for on the pay-for-order page, otherwise the cart.
	 */
	private function context(): ?RoutingContext {
		if ( function_exists( 'is_checkout_pay_page' ) && is_checkout_pay_page() ) {
			$order = wc_get_order( absint( get_query_var( 'order-pay' ) ) );

			return $order instanceof WC_Order ? $this->contexts->fromOrder( $order ) : null;
		}

		return $this->contexts->fromCart();
	}
}
