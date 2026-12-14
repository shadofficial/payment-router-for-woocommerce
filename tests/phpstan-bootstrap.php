<?php
/**
 * Constants PHPStan cannot infer.
 *
 * ABSPATH and WP_DEBUG are deliberately NOT defined here. The
 * phpstan-wordpress extension.neon, included ahead of this file by
 * phpstan.neon.dist, bootstraps both already -- so the two define() calls
 * that used to sit here never took effect and did nothing but emit
 * "Constant already defined" warnings on every single PHPStan run.
 *
 * Removing them also clears the only Plugin Check finding in the tree:
 * define( 'WP_DEBUG', ... ) is reported as a production-time change to PHP
 * error reporting. That reading was a false positive -- this file is
 * analysis-only and never ships, as .distignore and bin/package.sh both
 * exclude tests/ -- but the line was redundant regardless, so deleting it
 * beats annotating it.
 *
 * Anything added below must genuinely be absent from the WordPress and
 * WooCommerce stubs. Check for a "Constant already defined" warning on the
 * next run before assuming a new define() is doing any work.
 *
 * @package PRWC
 */

declare( strict_types=1 );

// WC_VERSION is WooCommerce's constant, not this plugin's, and this file
// is a static-analysis stub that never ships — prefixing it would defeat
// the point, which is to stand in for the real thing under PHPStan.
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- third-party constant, test-only stub.
define( 'WC_VERSION', '9.0.0' );
define( 'PRWC_TESTS_ROOT', __DIR__ );
