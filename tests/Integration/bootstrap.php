<?php
/**
 * Integration bootstrap.
 *
 * Loads a real WordPress with a real WooCommerce, because the code these tests
 * cover -- PaymentCoordinator, the context factories, the Store API extension
 * -- is defined by its interaction with both. A mock of WC_Order would test
 * the mock.
 *
 * This deliberately uses an existing development install rather than the
 * WordPress test library. The test library gives a clean database per run,
 * which is better; it also needs an SVN checkout and a second MySQL database,
 * which is why tests/Integration sat empty for five phases. A suite that runs
 * is worth more than a tidier one that does not.
 *
 * The consequence is that these tests write to a real database, so there are
 * two gates before anything runs:
 *
 *   1. PRWC_INTEGRATION=1 must be set explicitly. Nothing happens by accident.
 *   2. The site must not report itself as production.
 *
 * Every test cleans up what it created. See the base TestCase.
 *
 * @package PRWC
 */

declare( strict_types=1 );

if ( '1' !== getenv( 'PRWC_INTEGRATION' ) ) {
	fwrite(
		STDERR,
		"Integration tests are opt-in: they create and delete real orders.\n" .
		"Run them with:  PRWC_INTEGRATION=1 composer test:integration\n" .
		"If the site connects over a socket, add PRWC_DB_SOCKET=/path/to/mysqld.sock\n"
	);

	exit( 1 );
}

$prwc_plugin_root = dirname( __DIR__, 2 );
$prwc_wp_root     = getenv( 'PRWC_WP_ROOT' );

if ( ! is_string( $prwc_wp_root ) || '' === $prwc_wp_root ) {
	// wp-content/plugins/<this plugin> -- three levels up is the WordPress root.
	$prwc_wp_root = dirname( $prwc_plugin_root, 3 );
}

if ( ! is_readable( $prwc_wp_root . '/wp-load.php' ) ) {
	fwrite(
		STDERR,
		sprintf(
			"Could not find WordPress at %s.\nSet PRWC_WP_ROOT to the directory containing wp-load.php.\n",
			$prwc_wp_root
		)
	);

	exit( 1 );
}

// A site whose DB_HOST is 'localhost' connects over a Unix socket, and the
// path is compiled into the PHP that serves the site -- not into whichever PHP
// runs this suite. Local by Flywheel puts it under its own run directory, so
// the CLI needs telling.
$prwc_db_socket = getenv( 'PRWC_DB_SOCKET' );

if ( is_string( $prwc_db_socket ) && '' !== $prwc_db_socket ) {
	if ( ! file_exists( $prwc_db_socket ) ) {
		fwrite( STDERR, sprintf( "No MySQL socket at %s.\n", $prwc_db_socket ) );

		exit( 1 );
	}

	ini_set( 'mysqli.default_socket', $prwc_db_socket );
	ini_set( 'pdo_mysql.default_socket', $prwc_db_socket );
}

// Must be defined before plugins load, or the provider will not register.
define( 'PRWC_ENABLE_FAKE_PROVIDER', true );

require_once $prwc_plugin_root . '/vendor/autoload.php';

// WordPress writes to the output buffer during load; tests assert on return
// values, not on what a page printed.
ob_start();
require_once $prwc_wp_root . '/wp-load.php';
ob_end_clean();

if ( function_exists( 'wp_get_environment_type' ) && 'production' === wp_get_environment_type() ) {
	fwrite( STDERR, "Refusing to run: this site reports itself as production.\n" );

	exit( 1 );
}

if ( ! class_exists( 'WooCommerce' ) ) {
	fwrite( STDERR, "WooCommerce is not active on this site.\n" );

	exit( 1 );
}

if ( null === \PRWC\Plugin::instance() ) {
	fwrite( STDERR, "The plugin did not boot. Is it activated, and is vendor/ installed?\n" );

	exit( 1 );
}

define( 'PRWC_INTEGRATION_ROOT', $prwc_plugin_root );
