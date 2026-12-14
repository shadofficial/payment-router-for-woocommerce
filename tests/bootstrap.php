<?php
/**
 * PHPUnit bootstrap.
 *
 * Falls back to a hand-rolled PSR-4 autoloader when vendor/ is absent, so the
 * unit suite runs on a bare checkout. The unit tests cover pure PHP with no
 * third-party dependencies, so there is nothing for Composer to provide.
 *
 * @package WPR
 */

declare( strict_types=1 );

$wpr_root = dirname( __DIR__ );

if ( is_readable( $wpr_root . '/vendor/autoload.php' ) ) {
	require_once $wpr_root . '/vendor/autoload.php';
} else {
	spl_autoload_register(
		static function ( string $className ) use ( $wpr_root ): void {
			$prefixes = [
				'WPR\\Tests\\' => $wpr_root . '/tests/',
				'WPR\\'        => $wpr_root . '/src/',
			];

			foreach ( $prefixes as $prefix => $directory ) {
				if ( ! str_starts_with( $className, $prefix ) ) {
					continue;
				}

				$relative = substr( $className, strlen( $prefix ) );
				$path     = $directory . str_replace( '\\', '/', $relative ) . '.php';

				if ( is_readable( $path ) ) {
					require_once $path;
				}

				return;
			}
		}
	);
}

define( 'WPR_TESTS_ROOT', $wpr_root );
