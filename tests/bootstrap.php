<?php
/**
 * PHPUnit bootstrap.
 *
 * Falls back to a hand-rolled PSR-4 autoloader when vendor/ is absent, so the
 * unit suite runs on a bare checkout. The unit tests cover pure PHP with no
 * third-party dependencies, so there is nothing for Composer to provide.
 *
 * @package PRWC
 */

declare( strict_types=1 );

$prwc_root = dirname( __DIR__ );

if ( is_readable( $prwc_root . '/vendor/autoload.php' ) ) {
	require_once $prwc_root . '/vendor/autoload.php';
} else {
	spl_autoload_register(
		static function ( string $className ) use ( $prwc_root ): void {
			$prefixes = [
				'PRWC\\Tests\\' => $prwc_root . '/tests/',
				'PRWC\\'        => $prwc_root . '/src/',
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

define( 'PRWC_TESTS_ROOT', $prwc_root );
