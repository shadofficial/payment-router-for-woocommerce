<?php
/**
 * Syntax-check every PHP file in the plugin.
 *
 * Runs before PHPCS and PHPStan in CI because a parse error makes both of those
 * report something misleading instead of the actual problem.
 *
 * Usage: php bin/lint.php
 *
 * @package PRWC
 */

declare( strict_types=1 );

$root = dirname( __DIR__ );

$skip = [
	$root . '/vendor',
	$root . '/node_modules',
	$root . '/build',
];

$iterator = new RecursiveIteratorIterator(
	new RecursiveCallbackFilterIterator(
		new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ),
		static function ( SplFileInfo $file ) use ( $skip ): bool {
			foreach ( $skip as $excluded ) {
				if ( str_starts_with( $file->getPathname(), $excluded ) ) {
					return false;
				}
			}

			return true;
		}
	)
);

$checked = 0;
$failed  = [];

foreach ( $iterator as $file ) {
	if ( ! $file instanceof SplFileInfo || 'php' !== $file->getExtension() ) {
		continue;
	}

	$output = [];
	$status = 0;

	exec(
		escapeshellarg( PHP_BINARY ) . ' -l ' . escapeshellarg( $file->getPathname() ) . ' 2>&1',
		$output,
		$status
	);

	++$checked;

	if ( 0 !== $status ) {
		$failed[] = str_replace( $root . '/', '', $file->getPathname() ) . "\n    " . implode( "\n    ", $output );
	}
}

if ( [] !== $failed ) {
	fwrite( STDERR, sprintf( "Syntax errors in %d of %d files:\n\n", count( $failed ), $checked ) );
	fwrite( STDERR, implode( "\n", $failed ) . "\n" );
	exit( 1 );
}

printf( "No syntax errors in %d PHP files.%s", $checked, PHP_EOL );
