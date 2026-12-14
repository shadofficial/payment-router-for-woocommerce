<?php
/**
 * Guards the add-on contract.
 *
 * Third-party add-ons compile against fully-qualified names in PRWC\Contracts
 * and PRWC\Domain. Two things would break them silently:
 *
 *   1. PHP-Scoper prefixing those namespaces during a distribution build.
 *      Nothing errors at build time -- add-ons simply stop matching.
 *   2. A file under src/Contracts declaring some other namespace, so the
 *      documented FQCN does not actually exist.
 *
 * Both are checked here, and this script runs in CI on every push.
 *
 * Usage: php bin/verify-public-api.php
 *
 * @package PRWC
 */

declare( strict_types=1 );

$root = dirname( __DIR__ );

/**
 * Directory => namespace that files inside it must declare.
 */
const PUBLIC_NAMESPACES = [
	'src/Contracts' => 'PRWC\\Contracts',
	'src/Domain'    => 'PRWC\\Domain',
];


/**
 * Remove comments from PHP source.
 *
 * Without this, commenting out an entry still satisfies a textual check -- the
 * exact regression this script exists to catch.
 *
 * @param string $source PHP source code.
 */
function prwc_strip_php_comments( string $source ): string {
	$stripped = '';

	foreach ( token_get_all( $source ) as $token ) {
		if ( is_array( $token ) ) {
			if ( T_COMMENT === $token[0] || T_DOC_COMMENT === $token[0] ) {
				continue;
			}

			$stripped .= $token[1];
			continue;
		}

		$stripped .= $token;
	}

	return $stripped;
}

$errors = [];
$files  = 0;

// ---------------------------------------------------------------------------
// 1. Every file in a public directory declares the matching namespace.
// ---------------------------------------------------------------------------
foreach ( PUBLIC_NAMESPACES as $relative => $expected ) {
	$directory = $root . '/' . $relative;

	if ( ! is_dir( $directory ) ) {
		continue;
	}

	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $directory, FilesystemIterator::SKIP_DOTS )
	);

	foreach ( $iterator as $file ) {
		if ( ! $file instanceof SplFileInfo || 'php' !== $file->getExtension() ) {
			continue;
		}

		++$files;
		$source = (string) file_get_contents( $file->getPathname() );
		$path   = str_replace( $root . '/', '', $file->getPathname() );

		if ( ! preg_match( '/^namespace\s+([^;]+);/m', $source, $matches ) ) {
			$errors[] = sprintf( '%s declares no namespace.', $path );
			continue;
		}

		$declared = trim( $matches[1] );

		if ( $declared !== $expected && ! str_starts_with( $declared, $expected . '\\' ) ) {
			$errors[] = sprintf(
				'%s declares namespace "%s" but must be under "%s".',
				$path,
				$declared,
				$expected
			);
		}
	}
}

// ---------------------------------------------------------------------------
// 2. The scoper config still excludes our own namespace.
// ---------------------------------------------------------------------------
$scoperConfig = $root . '/scoper.inc.php';

if ( ! is_readable( $scoperConfig ) ) {
	$errors[] = 'scoper.inc.php is missing.';
} else {
	// Parsed as text rather than require'd: the config references the scoper
	// PHAR's bundled Finder, which is not present outside a build. This check
	// must run on a plain checkout.
	$configSource = prwc_strip_php_comments( (string) file_get_contents( $scoperConfig ) );

	if ( ! preg_match( '/[\'"]exclude-namespaces[\'"]\s*=>\s*\[(.*?)\]/s', $configSource, $matches ) ) {
		$errors[] = 'scoper.inc.php declares no exclude-namespaces list.';
	} elseif ( ! preg_match( '/[\'"]PRWC[\'"]/', $matches[1] ) ) {
		$errors[] = 'scoper.inc.php must list "PRWC" in exclude-namespaces, or add-ons will break on every build.';
	}
}

// ---------------------------------------------------------------------------
// 3. A distribution build, if present, left the public FQCNs unprefixed.
// ---------------------------------------------------------------------------
$build = $root . '/build';

if ( is_dir( $build ) ) {
	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $build, FilesystemIterator::SKIP_DOTS )
	);

	$prefixed = 0;

	foreach ( $iterator as $file ) {
		if ( ! $file instanceof SplFileInfo || 'php' !== $file->getExtension() ) {
			continue;
		}

		$source = (string) file_get_contents( $file->getPathname() );

		if ( preg_match( '/PRWC\\\\\\\\?Vendor\\\\\\\\?(Contracts|Domain)\\b/', $source ) ) {
			++$prefixed;

			if ( $prefixed <= 5 ) {
				$errors[] = sprintf(
					'Build output %s contains a PREFIXED public namespace. Add-ons will not resolve.',
					str_replace( $root . '/', '', $file->getPathname() )
				);
			}
		}
	}

	if ( $prefixed > 5 ) {
		$errors[] = sprintf( '... and %d more prefixed public-namespace references.', $prefixed - 5 );
	}
}

if ( [] !== $errors ) {
	fwrite( STDERR, "Public API verification FAILED:\n\n" );

	foreach ( $errors as $error ) {
		fwrite( STDERR, '  - ' . $error . "\n" );
	}

	fwrite( STDERR, "\n" );
	exit( 1 );
}

printf( 'Public API verified: %d files, namespaces intact.%s', $files, PHP_EOL );
