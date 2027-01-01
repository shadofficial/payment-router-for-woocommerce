<?php
/**
 * Plugin Name:       Payment Router – Multiple Stripe Accounts & Payment Method Rules for WooCommerce
 * Plugin URI:        https://wordpress.org/plugins/payment-router-for-woocommerce/
 * Description:       Use multiple Stripe accounts in one WooCommerce store, and show or hide payment methods by country, currency or order total.
 * Version:           0.4.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Requires Plugins:  woocommerce
 * Author:            Iamdev
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       payment-router-for-woocommerce
 * Domain Path:       /languages
 *
 * WC requires at least: 9.0
 * WC tested up to:      11.4
 *
 * @package PRWC
 */

declare( strict_types=1 );

namespace PRWC;

defined( 'ABSPATH' ) || exit;

/**
 * This file is a bootstrap and nothing else. It resolves the autoloader,
 * verifies the environment, and hands control to Plugin::boot(). No business
 * logic, no hooks beyond the guards, no side effects on failure.
 */

const VERSION     = '0.4.0';
const PLUGIN_FILE = __FILE__;

/**
 * Minimum environment. Enforced before anything is loaded, because a fatal
 * error on an incompatible host is indistinguishable from a broken store.
 */
const REQUIREMENTS = [
	'php' => '8.1',
	'wp'  => '6.4',
	'wc'  => '9.0',
];

/**
 * Resolve the Composer autoloader.
 *
 * Distribution builds ship a scoped autoloader under build/vendor (see
 * scoper.inc.php). Development checkouts use the unscoped vendor directory.
 *
 * @return string|null Absolute path to autoload.php, or null when absent.
 */
function locate_autoloader(): ?string {
	$candidates = [
		__DIR__ . '/build/vendor/autoload.php',
		__DIR__ . '/vendor/autoload.php',
	];

	foreach ( $candidates as $candidate ) {
		if ( is_readable( $candidate ) ) {
			return $candidate;
		}
	}

	return null;
}

/**
 * Render a dismissible-free admin error notice.
 *
 * Used only for fatal environment problems, so it is deliberately not
 * dismissible: the plugin is inert until the problem is fixed.
 *
 * @param string $message Already-translated, plain-text message.
 */
function render_blocking_notice( string $message ): void {
	add_action(
		'admin_notices',
		static function () use ( $message ): void {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}

			printf(
				'<div class="notice notice-error"><p><strong>%1$s</strong> %2$s</p></div>',
				esc_html__( 'Payment Router for WooCommerce', 'payment-router-for-woocommerce' ),
				esc_html( $message )
			);
		}
	);
}

/**
 * Check the environment and boot, or explain why we did not.
 */
function bootstrap(): void {
	if ( version_compare( PHP_VERSION, REQUIREMENTS['php'], '<' ) ) {
		render_blocking_notice(
			sprintf(
				/* translators: 1: required PHP version, 2: current PHP version */
				__( 'requires PHP %1$s or newer. This site runs PHP %2$s.', 'payment-router-for-woocommerce' ),
				REQUIREMENTS['php'],
				PHP_VERSION
			)
		);
		return;
	}

	if ( version_compare( get_bloginfo( 'version' ), REQUIREMENTS['wp'], '<' ) ) {
		render_blocking_notice(
			sprintf(
				/* translators: 1: required WordPress version, 2: current WordPress version */
				__( 'requires WordPress %1$s or newer. This site runs WordPress %2$s.', 'payment-router-for-woocommerce' ),
				REQUIREMENTS['wp'],
				get_bloginfo( 'version' )
			)
		);
		return;
	}

	$autoloader = locate_autoloader();

	if ( null === $autoloader ) {
		render_blocking_notice(
			__( 'is missing its dependencies. Run "composer install" in the plugin directory.', 'payment-router-for-woocommerce' )
		);
		return;
	}

	require_once $autoloader;

	// WooCommerce availability can only be judged once all plugins are loaded,
	// so the remaining checks and the boot itself happen on plugins_loaded.
	//
	// Priority 5 is deliberate: it runs after WooCommerce (priority 10 on
	// `plugins_loaded` for its own init is later still) but leaves room for
	// provider add-ons to register on `prwc_register_providers` at the default
	// priority without racing core's own registration.
	add_action( 'plugins_loaded', __NAMESPACE__ . '\\boot', 5 );

	// Compatibility declarations must be made on `before_woocommerce_init`,
	// which fires earlier than `plugins_loaded`, so it is registered here.
	add_action( 'before_woocommerce_init', __NAMESPACE__ . '\\declare_compatibility' );
}

/**
 * Declare feature compatibility to WooCommerce.
 *
 * HPOS and Blocks checkout are both hard requirements of this plugin's design,
 * not optional modes, so these declarations are unconditional.
 */
function declare_compatibility(): void {
	if ( ! class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		return;
	}

	\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', PLUGIN_FILE, true );
	\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', PLUGIN_FILE, true );
}

/**
 * Verify WooCommerce, then hand off to the composition root.
 */
function boot(): void {
	$result = Platform\WordPress\Requirements::check( REQUIREMENTS );

	if ( ! $result->isSatisfied() ) {
		render_blocking_notice( $result->message() );
		return;
	}

	Plugin::boot( PLUGIN_FILE, VERSION );
}

bootstrap();
