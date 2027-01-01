<?php
declare( strict_types=1 );

namespace PRWC\Platform\WordPress\Checkout;

/**
 * The gateway's stored settings, read through an allowlist.
 *
 * @internal
 *
 * The values are saved by WooCommerce's settings screen, but they reach the
 * storefront and a third-party script, so each one is checked against the
 * values it may take rather than trusted because an admin saved it. Anything
 * else falls back to the default.
 */
final class GatewaySettings {

	public const LAYOUT_TABS      = 'tabs';
	public const LAYOUT_ACCORDION = 'accordion';

	public const PAY_LATER_PRODUCT = 'product';
	public const PAY_LATER_CART    = 'cart';

	/**
	 * @param array<string, mixed> $settings The stored option.
	 */
	public function __construct( private readonly array $settings ) {}

	public static function load(): self {
		$stored = get_option( 'woocommerce_' . RouterGateway::GATEWAY_ID . '_settings', [] );

		return new self( is_array( $stored ) ? $stored : [] );
	}

	/**
	 * Whether the payment method is switched on. On unless turned off, as the
	 * gateway's own default is.
	 */
	public function enabled(): bool {
		return 'no' !== ( $this->settings['enabled'] ?? 'yes' );
	}

	/**
	 * How the payment form arranges its methods: tabs, or a list.
	 */
	public function layout(): string {
		return self::LAYOUT_ACCORDION === ( $this->settings['payment_layout'] ?? '' )
			? self::LAYOUT_ACCORDION
			: self::LAYOUT_TABS;
	}

	/**
	 * Whether pay-later messages are shown in one place. Off unless turned on.
	 *
	 * @param string $location One of the PAY_LATER_* constants.
	 */
	public function showsPayLater( string $location ): bool {
		$key = match ( $location ) {
			self::PAY_LATER_PRODUCT => 'pay_later_product',
			self::PAY_LATER_CART    => 'pay_later_cart',
			default                 => null,
		};

		return null !== $key && 'yes' === ( $this->settings[ $key ] ?? 'no' );
	}
}
