<?php
declare( strict_types=1 );

namespace PRWC\Platform\WordPress\Checkout;

use PRWC\Routing\Gateways\GatewayRule;

/**
 * The payment methods installed on this store, as WooCommerce lists them.
 *
 * @internal
 *
 * The allowlist a payment method rule is checked against: a rule may only
 * name a method that exists here.
 */
final class GatewayCatalogue {

	/**
	 * @return list<array{id: string, title: string, method_title: string, enabled: bool}>
	 */
	public function all(): array {
		if ( ! function_exists( 'WC' ) ) {
			return [];
		}

		$gateways = [];

		foreach ( WC()->payment_gateways()->payment_gateways() as $gateway ) {
			$id = (string) $gateway->id;

			if ( 1 !== preg_match( GatewayRule::GATEWAY_ID_PATTERN, $id ) ) {
				continue;
			}

			$gateways[] = [
				'id'           => $id,
				// The merchant's name for it, as customers see it, and
				// WooCommerce's, which says what it actually is.
				'title'        => wp_strip_all_tags( (string) $gateway->get_title() ),
				'method_title' => wp_strip_all_tags( (string) $gateway->get_method_title() ),
				'enabled'      => 'yes' === $gateway->enabled,
			];
		}

		return $gateways;
	}

	/**
	 * Ids of the methods switched on, which is what checkout starts from.
	 *
	 * @return list<string>
	 */
	public function enabledIds(): array {
		return array_values(
			array_map(
				static fn ( array $gateway ): string => $gateway['id'],
				array_filter( $this->all(), static fn ( array $gateway ): bool => $gateway['enabled'] )
			)
		);
	}
}
