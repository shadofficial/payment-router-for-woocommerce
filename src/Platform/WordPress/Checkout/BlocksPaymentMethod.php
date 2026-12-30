<?php
declare( strict_types=1 );

namespace PRWC\Platform\WordPress\Checkout;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;
use PRWC\Rest\RestRoutes;

/**
 * Registers the gateway with the block checkout.
 *
 * @internal
 *
 * Carries almost no data. Everything that varies by cart -- whether a payment
 * can be routed at all, which account it would settle to, and that account's
 * publishable key -- arrives on the cart response under `extensions.prwc`,
 * because it changes every time the cart does. Putting it here instead would
 * freeze it at page load, and the customer would be paying through whichever
 * account was correct when the page was first rendered.
 */
final class BlocksPaymentMethod extends AbstractPaymentMethodType {

	/**
	 * @var string
	 */
	protected $name = RouterGateway::GATEWAY_ID;

	public function __construct(
		private readonly string $pluginFile,
		private readonly string $version
	) {}

	public function initialize(): void {
		// The gateway's own stored settings, under the option name
		// WooCommerce uses for every gateway. Reading them is what keeps the
		// block checkout in step with the Payments screen: this used to
		// report itself active unconditionally, so switching the gateway off
		// there left it still offered at a block checkout.
		$stored = get_option( 'woocommerce_' . RouterGateway::GATEWAY_ID . '_settings', [] );

		$this->settings = is_array( $stored ) ? $stored : [];
	}

	/**
	 * @return bool
	 */
	public function is_active() {
		// Defaults to enabled for the same reason the gateway's own setting
		// does: the plugin exists for this method, and it hides itself when
		// no account can serve the cart.
		return 'no' !== ( $this->settings['enabled'] ?? 'yes' );
	}

	/**
	 * @return list<string>
	 */
	public function get_payment_method_script_handles() {
		$handle = 'prwc-checkout';
		$base   = plugin_dir_path( $this->pluginFile ) . 'assets/checkout/build/';
		$asset  = $base . 'index.asset.php';

		if ( ! is_readable( $asset ) ) {
			// No build, no payment method. Registering a handle for a script
			// that 404s would leave the checkout with a payment option that
			// silently never initialises.
			return [];
		}

		/**
		 * @var array{dependencies: list<string>, version: string} $manifest
		 */
		$manifest = require $asset;

		wp_register_script(
			$handle,
			plugin_dir_url( $this->pluginFile ) . 'assets/checkout/build/index.js',
			$manifest['dependencies'],
			$manifest['version'],
			true
		);

		wp_set_script_translations( $handle, 'payment-router-for-woocommerce' );

		return [ $handle ];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function get_payment_method_data() {
		return [
			// The merchant's words, not ours. Falls back to the same
			// defaults the gateway declares, so an install that has never
			// opened the settings screen still reads sensibly.
			'title'       => $this->get_setting( 'title' ) !== ''
				? (string) $this->get_setting( 'title' )
				: __( 'Card', 'payment-router-for-woocommerce' ),
			'description' => (string) $this->get_setting( 'description' ),
			'supports'    => [ 'products' ],
			// Allowlisted: it is handed to the payment form as-is.
			'layout'      => ( new GatewaySettings( $this->settings ) )->layout(),
			'version'     => $this->version,
			// Where the browser reports back after the customer completes
			// 3-D Secure. Authorisation there is by order key, not by this
			// nonce -- the payer is usually a guest and has no capability --
			// but a logged-in shopper sends cookies, and the REST API
			// rejects a cookie-authenticated request without one.
			'confirm_url' => esc_url_raw( rest_url( RestRoutes::NAMESPACE . '/checkout/confirm' ) ),
			'nonce'       => wp_create_nonce( 'wp_rest' ),
		];
	}
}
