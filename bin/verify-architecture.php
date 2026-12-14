<?php
/**
 * Enforce the layering rules without needing Composer or PHPUnit.
 *
 * Runs first in CI, so a layering violation is reported as itself rather than
 * as a confusing downstream static-analysis error.
 *
 * Usage: php bin/verify-architecture.php
 *
 * @package PRWC
 */

declare( strict_types=1 );

$root = dirname( __DIR__ );

require_once $root . '/tests/Architecture/DependencyChecker.php';

$violations = ( new PRWC\Tests\Architecture\DependencyChecker() )->check( $root );

if ( [] !== $violations ) {
	fwrite( STDERR, sprintf( "Architecture verification FAILED (%d violations):\n\n", count( $violations ) ) );

	foreach ( $violations as $violation ) {
		fwrite( STDERR, '  - ' . $violation . "\n" );
	}

	fwrite( STDERR, "\n" );
	exit( 1 );
}

echo 'Architecture verified: layering rules hold.' . PHP_EOL;
