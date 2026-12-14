<?php
declare( strict_types=1 );

namespace PRWC\Platform\WordPress;

/**
 * Verifies WooCommerce is present and new enough.
 *
 * Runs on `plugins_loaded`, which is the earliest point at which another
 * plugin's presence can be judged reliably. PHP and WordPress versions are
 * checked earlier still, in the bootstrap file, because those failures would
 * otherwise manifest as a parse error.
 *
 * @internal
 */
final class Requirements {

	/**
	 * @param array{php: string, wp: string, wc: string} $requirements Minimum versions.
	 */
	public static function check( array $requirements ): RequirementsResult {
		if ( ! class_exists( 'WooCommerce', false ) && ! defined( 'WC_VERSION' ) ) {
			return RequirementsResult::failed(
				__( 'requires WooCommerce to be installed and active.', 'payment-router-for-woocommerce' )
			);
		}

		$installed = self::wooCommerceVersion();

		if ( null === $installed ) {
			// WooCommerce is loaded but will not say which version. Treat as
			// unsupported rather than guessing -- every integration point this
			// plugin uses is version-sensitive.
			return RequirementsResult::failed(
				__( 'could not determine the installed WooCommerce version.', 'payment-router-for-woocommerce' )
			);
		}

		if ( version_compare( $installed, $requirements['wc'], '<' ) ) {
			return RequirementsResult::failed(
				sprintf(
					/* translators: 1: required WooCommerce version, 2: installed WooCommerce version */
					__( 'requires WooCommerce %1$s or newer. This site runs WooCommerce %2$s.', 'payment-router-for-woocommerce' ),
					$requirements['wc'],
					$installed
				)
			);
		}

		return RequirementsResult::satisfied();
	}

	/**
	 * @return string|null Installed WooCommerce version, or null when unknown.
	 */
	private static function wooCommerceVersion(): ?string {
		if ( defined( 'WC_VERSION' ) && is_string( constant( 'WC_VERSION' ) ) ) {
			return (string) constant( 'WC_VERSION' );
		}

		return null;
	}
}
