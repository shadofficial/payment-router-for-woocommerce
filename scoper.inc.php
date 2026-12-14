<?php
/**
 * PHP-Scoper configuration.
 *
 * Third-party dependencies are prefixed into PRWC\Vendor so that this plugin can
 * coexist with any other plugin shipping the same library. This is not
 * hypothetical: the official WooCommerce Stripe gateway bundles its own copy of
 * the Stripe PHP SDK, and two unprefixed copies in one process is a fatal
 * class-redeclaration.
 *
 * Our OWN namespaces are excluded from prefixing. Add-ons compile against
 * \PRWC\Contracts\PaymentProviderInterface; rewriting that FQCN at build time
 * would break every add-on on every release. bin/verify-public-api.php asserts
 * this held after a build.
 *
 * @package PRWC
 */

declare( strict_types=1 );

use Isolated\Symfony\Component\Finder\Finder;

return [
	'prefix' => 'PRWC\\Vendor',

	'finders' => [
		Finder::create()
			->files()
			->ignoreVCS( true )
			->notName( '/LICENSE|.*\\.md|.*\\.dist|Makefile|composer\\.(json|lock)/' )
			->exclude(
				[
					'doc',
					'docs',
					'test',
					'tests',
					'Test',
					'Tests',
					'vendor-bin',
				]
			)
			->in( 'vendor' ),
		Finder::create()->append( [ 'composer.json' ] ),
	],

	/**
	 * Namespaces left untouched.
	 *
	 * PRWC          - our own code; see the file header.
	 * Automattic   - WooCommerce, provided by the host site, never bundled.
	 * Composer     - the autoloader's own runtime.
	 */
	'exclude-namespaces' => [
		'PRWC',
		'Automattic',
		'Composer',
	],

	/**
	 * WordPress and WooCommerce globals are provided by the host and must not
	 * be prefixed. The full symbol list is generated at build time by
	 * bin/build.sh from the sniccowp/php-scoper-wordpress-excludes package.
	 */
	'exclude-files' => [],

	'exclude-constants' => [
		'/^ABSPATH$/',
		'/^WP_[A-Z_]+$/',
		'/^WC_[A-Z_]+$/',
		'/^PRWC_[A-Z_]+$/',
	],

	'exclude-functions' => [
		// Populated from the generated WordPress exclude list at build time.
	],

	'exclude-classes' => [
		'/^WP_[A-Za-z_]+$/',
		'/^WC_[A-Za-z_]+$/',
		'/^WooCommerce$/',
	],
];
