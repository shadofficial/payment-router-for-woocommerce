<?php
/**
 * Guards the release metadata.
 *
 * A plugin's identity is spread across four files that nothing keeps in step:
 * the bootstrap's header block, the VERSION constant beside it, readme.txt's
 * Stable tag, and package.json. Every one of them is edited by hand at release
 * time, and the failure mode when one is missed is quiet and expensive:
 *
 *   1. Stable tag disagreeing with the header version is the single most
 *      common reason a WordPress.org deploy ships the wrong code -- .org
 *      serves whatever Stable tag points at, so the zip can be correct and
 *      the download still wrong.
 *   2. The VERSION constant drifting from the header silently breaks every
 *      upgrade routine keyed on it; migrations re-run or never run at all.
 *   3. A requirement raised in the header but not in readme.txt (or not in
 *      REQUIREMENTS, which is what actually blocks the boot) lets a store on
 *      an unsupported platform install a plugin that refuses to start.
 *
 * None of this is caught by the test suite, PHPStan or PHP_CodeSniffer: the
 * code is correct in every case. It is caught here, and this script runs in
 * CI on every push alongside the architecture and public-API guards.
 *
 * Screenshot captions are reported as a notice rather than an error. The
 * images live in the WordPress.org SVN assets/ directory, which is not part
 * of this repository and not part of the zip, so their absence here is not a
 * build failure -- but a caption with no image behind it ships a broken
 * plugin page, and that is worth saying out loud before a release.
 *
 * Usage: php bin/verify-release.php
 *
 * @package PRWC
 */

declare( strict_types=1 );

$root = dirname( __DIR__ );
$slug = 'payment-router-for-woocommerce';

/**
 * Headers readme.txt must declare for WordPress.org to accept the plugin.
 */
const REQUIRED_README_HEADERS = [
	'Contributors',
	'Tags',
	'Requires at least',
	'Tested up to',
	'Requires PHP',
	'Stable tag',
	'License',
	'License URI',
];

/**
 * Translation functions whose final string argument is the text domain.
 */
const I18N_FUNCTIONS = [
	'__',
	'_e',
	'_n',
	'_x',
	'_nx',
	'_n_noop',
	'_nx_noop',
	'esc_html__',
	'esc_html_e',
	'esc_html_x',
	'esc_attr__',
	'esc_attr_e',
	'esc_attr_x',
];

/**
 * WordPress.org limits. Exceeding either is rejected at upload time.
 */
const MAX_SHORT_DESCRIPTION = 150;
const MAX_TAGS              = 5;

$errors  = [];
$notices = [];

/**
 * Read a file or record why we could not.
 *
 * @param string               $path   Absolute path.
 * @param string               $label  Human-readable name for the error.
 * @param array<int,string>    $errors Error accumulator, by reference.
 */
function prwc_read_file( string $path, string $label, array &$errors ): ?string {
	if ( ! is_readable( $path ) ) {
		$errors[] = sprintf( '%s is missing or unreadable.', $label );
		return null;
	}

	return (string) file_get_contents( $path );
}

/**
 * Pull a value out of a plugin or readme header line.
 *
 * @param string $source Full file contents.
 * @param string $field  Header name, without the colon.
 */
function prwc_header_value( string $source, string $field ): ?string {
	$pattern = '/^[ \t\/*#@]*' . preg_quote( $field, '/' ) . '\s*:\s*(.+)$/mi';

	if ( ! preg_match( $pattern, $source, $matches ) ) {
		return null;
	}

	return trim( $matches[1] );
}

/**
 * Record an error unless every supplied value agrees.
 *
 * @param string                 $label  What is being compared.
 * @param array<string,?string>  $values Source description => value.
 * @param array<int,string>      $errors Error accumulator, by reference.
 */
function prwc_require_agreement( string $label, array $values, array &$errors ): void {
	$missing = [];

	foreach ( $values as $source => $value ) {
		if ( null === $value || '' === $value ) {
			$missing[] = $source;
		}
	}

	if ( [] !== $missing ) {
		$errors[] = sprintf( '%s could not be read from: %s.', $label, implode( ', ', $missing ) );
		return;
	}

	if ( count( array_unique( array_values( $values ) ) ) === 1 ) {
		return;
	}

	$parts = [];

	foreach ( $values as $source => $value ) {
		$parts[] = sprintf( '%s = %s', $source, $value );
	}

	$errors[] = sprintf( '%s disagrees across files: %s.', $label, implode( ', ', $parts ) );
}

// ---------------------------------------------------------------------------
// Load the four files that carry release metadata.
// ---------------------------------------------------------------------------
$bootstrapPath = $root . '/' . $slug . '.php';
$bootstrap     = prwc_read_file( $bootstrapPath, $slug . '.php', $errors );
$readme        = prwc_read_file( $root . '/readme.txt', 'readme.txt', $errors );
$packageJson   = prwc_read_file( $root . '/package.json', 'package.json', $errors );
$composerJson  = prwc_read_file( $root . '/composer.json', 'composer.json', $errors );

if ( null === $bootstrap || null === $readme ) {
	fwrite( STDERR, "Release verification FAILED:\n\n" );

	foreach ( $errors as $error ) {
		fwrite( STDERR, '  - ' . $error . "\n" );
	}

	fwrite( STDERR, "\n" );
	exit( 1 );
}

$package  = null === $packageJson ? [] : (array) json_decode( $packageJson, true );
$composer = null === $composerJson ? [] : (array) json_decode( $composerJson, true );

// The readme header block ends at the first blank line; limiting the search to
// it stops a "Requires PHP" mentioned in prose from being read as the header.
$readmeHeader = preg_split( '/\R\s*\R/', $readme )[0] ?? $readme;

// ---------------------------------------------------------------------------
// 1. The version agrees everywhere it is written down.
// ---------------------------------------------------------------------------
$headerVersion = prwc_header_value( $bootstrap, 'Version' );
$stableTag     = prwc_header_value( $readmeHeader, 'Stable tag' );

$constVersion = null;

if ( preg_match( '/const\s+VERSION\s*=\s*[\'"]([^\'"]+)[\'"]/', $bootstrap, $matches ) ) {
	$constVersion = $matches[1];
}

prwc_require_agreement(
	'Version',
	[
		$slug . '.php header'   => $headerVersion,
		$slug . '.php VERSION'  => $constVersion,
		'readme.txt Stable tag' => $stableTag,
		'package.json'          => isset( $package['version'] ) ? (string) $package['version'] : null,
	],
	$errors
);

// ---------------------------------------------------------------------------
// 2. Requirements agree between the headers and what actually blocks the boot.
//
// REQUIREMENTS is the only one of these with teeth -- bootstrap() reads it and
// refuses to boot -- so a header promising more than it enforces, or less, is
// the dangerous direction in both cases.
// ---------------------------------------------------------------------------
$requirements = [];

if ( preg_match( '/const\s+REQUIREMENTS\s*=\s*\[(.*?)\];/s', $bootstrap, $matches ) ) {
	preg_match_all( '/[\'"](php|wp|wc)[\'"]\s*=>\s*[\'"]([^\'"]+)[\'"]/', $matches[1], $pairs, PREG_SET_ORDER );

	foreach ( $pairs as $pair ) {
		$requirements[ $pair[1] ] = $pair[2];
	}
}

if ( [] === $requirements ) {
	$errors[] = sprintf( 'Could not read the REQUIREMENTS constant from %s.php.', $slug );
} else {
	prwc_require_agreement(
		'Required WordPress version',
		[
			$slug . '.php header'          => prwc_header_value( $bootstrap, 'Requires at least' ),
			$slug . '.php REQUIREMENTS'    => $requirements['wp'] ?? null,
			'readme.txt Requires at least' => prwc_header_value( $readmeHeader, 'Requires at least' ),
		],
		$errors
	);

	prwc_require_agreement(
		'Required PHP version',
		[
			$slug . '.php header'       => prwc_header_value( $bootstrap, 'Requires PHP' ),
			$slug . '.php REQUIREMENTS' => $requirements['php'] ?? null,
			'readme.txt Requires PHP'   => prwc_header_value( $readmeHeader, 'Requires PHP' ),
		],
		$errors
	);

	prwc_require_agreement(
		'Required WooCommerce version',
		[
			$slug . '.php header'       => prwc_header_value( $bootstrap, 'WC requires at least' ),
			$slug . '.php REQUIREMENTS' => $requirements['wc'] ?? null,
		],
		$errors
	);

	// composer.json pins the floor the autoloader and CI build against. It is
	// a constraint rather than a bare version, so it is compared loosely.
	$composerPhp = isset( $composer['require']['php'] ) ? (string) $composer['require']['php'] : null;

	if ( null !== $composerPhp && isset( $requirements['php'] )
		&& ! str_contains( $composerPhp, $requirements['php'] ) ) {
		$errors[] = sprintf(
			'composer.json requires php "%s" but the plugin enforces PHP %s.',
			$composerPhp,
			$requirements['php']
		);
	}
}

// ---------------------------------------------------------------------------
// 3. readme.txt carries everything WordPress.org demands, within its limits.
// ---------------------------------------------------------------------------
foreach ( REQUIRED_README_HEADERS as $field ) {
	if ( null === prwc_header_value( $readmeHeader, $field ) ) {
		$errors[] = sprintf( 'readme.txt is missing the "%s" header.', $field );
	}
}

$tagsValue = prwc_header_value( $readmeHeader, 'Tags' );

if ( null !== $tagsValue ) {
	$tags = array_filter( array_map( 'trim', explode( ',', $tagsValue ) ) );

	if ( count( $tags ) > MAX_TAGS ) {
		$errors[] = sprintf(
			'readme.txt declares %d tags; WordPress.org allows at most %d.',
			count( $tags ),
			MAX_TAGS
		);
	}
}

// The short description is the first prose line after the header block.
$shortDescription = '';

foreach ( preg_split( '/\R/', (string) preg_replace( '/^===.*?===/s', '', $readme ) ) ?: [] as $line ) {
	$line = trim( $line );

	if ( '' === $line || preg_match( '/^[A-Za-z][A-Za-z ]*:/', $line ) ) {
		continue;
	}

	$shortDescription = $line;
	break;
}

if ( '' === $shortDescription ) {
	$errors[] = 'readme.txt has no short description.';
} elseif ( mb_strlen( $shortDescription ) > MAX_SHORT_DESCRIPTION ) {
	$errors[] = sprintf(
		'readme.txt short description is %d characters; WordPress.org truncates above %d.',
		mb_strlen( $shortDescription ),
		MAX_SHORT_DESCRIPTION
	);
}

// ---------------------------------------------------------------------------
// 4. The version being shipped is described to the people upgrading to it.
// ---------------------------------------------------------------------------
if ( null !== $stableTag ) {
	foreach ( [ 'Changelog', 'Upgrade Notice' ] as $section ) {
		if ( ! preg_match( '/==\s*' . preg_quote( $section, '/' ) . '\s*==(.*?)(?===\s|\z)/s', $readme, $matches ) ) {
			$errors[] = sprintf( 'readme.txt has no "%s" section.', $section );
			continue;
		}

		if ( ! preg_match( '/^=\s*' . preg_quote( $stableTag, '/' ) . '\s*=/m', $matches[1] ) ) {
			$errors[] = sprintf(
				'readme.txt %s has no "= %s =" entry for the version being released.',
				$section,
				$stableTag
			);
		}
	}
}

// ---------------------------------------------------------------------------
// 5. The text domain matches the slug, in the header and at every call site.
//
// WordPress loads translations by slug. A single call carrying a different
// domain is not an error anywhere else in the toolchain -- it simply never
// translates, in whichever language the store runs.
// ---------------------------------------------------------------------------
$headerDomain = prwc_header_value( $bootstrap, 'Text Domain' );

if ( $headerDomain !== $slug ) {
	$errors[] = sprintf(
		'%s.php declares Text Domain "%s"; it must be the plugin slug "%s".',
		$slug,
		(string) $headerDomain,
		$slug
	);
}

/**
 * Find translation calls whose final string argument is not the text domain.
 *
 * Tokenised rather than matched with a regular expression: a multi-line call,
 * or a translated string containing a bracket, defeats the regex and the
 * mismatch it was looking for goes unreported.
 *
 * @param string $source PHP source code.
 * @param string $slug   Expected text domain.
 *
 * @return array<int,array{line:int,domain:string}> Offending calls.
 */
function prwc_find_foreign_text_domains( string $source, string $slug ): array {
	$tokens = token_get_all( $source );
	$found  = [];
	$count  = count( $tokens );

	for ( $i = 0; $i < $count; $i++ ) {
		$token = $tokens[ $i ];

		if ( ! is_array( $token ) || T_STRING !== $token[0] || ! in_array( $token[1], I18N_FUNCTIONS, true ) ) {
			continue;
		}

		// A method or property of the same name is not a translation call.
		for ( $back = $i - 1; $back >= 0; $back-- ) {
			if ( is_array( $tokens[ $back ] ) && T_WHITESPACE === $tokens[ $back ][0] ) {
				continue;
			}

			$previous = $tokens[ $back ];
			break;
		}

		if ( isset( $previous ) && is_array( $previous )
			&& in_array( $previous[0], [ T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION ], true ) ) {
			continue;
		}

		// Walk the argument list, remembering the last literal at depth 1.
		$depth    = 0;
		$lastText = null;
		$opened   = false;

		for ( $j = $i + 1; $j < $count; $j++ ) {
			$inner = $tokens[ $j ];

			if ( '(' === $inner ) {
				++$depth;
				$opened = true;
				continue;
			}

			if ( ')' === $inner ) {
				--$depth;

				if ( 0 === $depth ) {
					break;
				}

				continue;
			}

			if ( ! $opened ) {
				// Whitespace between the name and its bracket is fine;
				// anything else means this was not a call.
				if ( is_array( $inner ) && T_WHITESPACE === $inner[0] ) {
					continue;
				}

				break;
			}

			if ( 1 === $depth && is_array( $inner ) && T_CONSTANT_ENCAPSED_STRING === $inner[0] ) {
				$lastText = trim( $inner[1], '\'"' );
			}
		}

		if ( null !== $lastText && $lastText !== $slug ) {
			$found[] = [
				'line'   => $token[2],
				'domain' => $lastText,
			];
		}
	}

	return $found;
}

$i18nPaths = [ $bootstrapPath, $root . '/uninstall.php' ];
$srcDir    = $root . '/src';

if ( is_dir( $srcDir ) ) {
	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $srcDir, FilesystemIterator::SKIP_DOTS )
	);

	foreach ( $iterator as $file ) {
		if ( $file instanceof SplFileInfo && 'php' === $file->getExtension() ) {
			$i18nPaths[] = $file->getPathname();
		}
	}
}

$reported = 0;

foreach ( $i18nPaths as $path ) {
	if ( ! is_readable( $path ) ) {
		continue;
	}

	foreach ( prwc_find_foreign_text_domains( (string) file_get_contents( $path ), $slug ) as $hit ) {
		++$reported;

		if ( $reported <= 10 ) {
			$errors[] = sprintf(
				'%s:%d uses text domain "%s" instead of "%s".',
				str_replace( $root . '/', '', $path ),
				$hit['line'],
				$hit['domain'],
				$slug
			);
		}
	}
}

if ( $reported > 10 ) {
	$errors[] = sprintf( '... and %d more calls using the wrong text domain.', $reported - 10 );
}

// ---------------------------------------------------------------------------
// 6. Translations are extractable: the shipped .pot exists and names the slug.
// ---------------------------------------------------------------------------
$potPath = $root . '/languages/' . $slug . '.pot';

if ( ! is_readable( $potPath ) ) {
	$errors[] = sprintf( 'languages/%s.pot is missing; the plugin ships untranslatable.', $slug );
}

// ---------------------------------------------------------------------------
// 7. Screenshot captions have images behind them. A notice, not an error:
//    the files live in WordPress.org SVN, outside this repository.
// ---------------------------------------------------------------------------
if ( preg_match( '/==\s*Screenshots\s*==(.*?)(?===\s|\z)/s', $readme, $matches ) ) {
	preg_match_all( '/^\s*(\d+)\.\s+\S/m', $matches[1], $captions );

	$missing = [];

	foreach ( $captions[1] as $number ) {
		$hasImage = false;

		foreach ( [ '.wordpress-org', 'assets', '.github/assets' ] as $directory ) {
			foreach ( [ 'png', 'jpg', 'jpeg', 'gif' ] as $extension ) {
				if ( is_readable( sprintf( '%s/%s/screenshot-%s.%s', $root, $directory, $number, $extension ) ) ) {
					$hasImage = true;
					break 2;
				}
			}
		}

		if ( ! $hasImage ) {
			$missing[] = $number;
		}
	}

	if ( [] !== $missing ) {
		$notices[] = sprintf(
			'readme.txt describes screenshot(s) %s with no image file in the repository. '
				. 'Upload screenshot-N.png to the WordPress.org SVN assets/ directory before release, '
				. 'or the plugin page shows captions with nothing beside them.',
			implode( ', ', $missing )
		);
	}
}

// ---------------------------------------------------------------------------
// Report.
// ---------------------------------------------------------------------------
if ( [] !== $errors ) {
	fwrite( STDERR, sprintf( "Release verification FAILED (%d problems):\n\n", count( $errors ) ) );

	foreach ( $errors as $error ) {
		fwrite( STDERR, '  - ' . $error . "\n" );
	}

	fwrite( STDERR, "\n" );
	exit( 1 );
}

foreach ( $notices as $notice ) {
	fwrite( STDERR, 'NOTICE: ' . $notice . PHP_EOL );
}

printf(
	'Release verified: version %s consistent across 4 files, readme.txt complete, text domain intact.%s',
	(string) $stableTag,
	PHP_EOL
);
