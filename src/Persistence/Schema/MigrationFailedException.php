<?php
declare( strict_types=1 );

namespace PRWC\Persistence\Schema;

use RuntimeException;

/**
 * Raised when a migration cannot be applied.
 *
 * @internal
 */
final class MigrationFailedException extends RuntimeException {

	public static function forVersion( string $version, string $reason ): self {
		return new self( sprintf( 'Migration %s failed: %s', $version, $reason ) );
	}
}
