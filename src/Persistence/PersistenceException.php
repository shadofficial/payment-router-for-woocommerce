<?php
declare( strict_types=1 );

namespace PRWC\Persistence;

use RuntimeException;

/**
 * A storage operation could not be completed.
 *
 * @internal
 *
 * Carries no SQL and no row data in its message. These messages reach logs, and
 * a failed credential write would otherwise put the credential in one.
 */
final class PersistenceException extends RuntimeException {

	public static function unknownTable( string $table ): self {
		return new self( sprintf( 'Unknown table "%s".', $table ) );
	}

	public static function writeFailed( string $table, string $operation ): self {
		return new self( sprintf( 'Could not %s in %s.', $operation, $table ) );
	}

	public static function malformedRow( string $table, string $detail ): self {
		return new self( sprintf( 'Malformed row in %s: %s', $table, $detail ) );
	}

	/**
	 * Carries the uuid but never the envelope, the key, or the underlying
	 * crypto message. This string reaches the log.
	 */
	public static function credentialsUnreadable( string $uuid ): self {
		return new self(
			sprintf( 'Stored credentials for connection "%s" could not be decrypted.', $uuid )
		);
	}

	public static function unknownConnection( string $uuid ): self {
		return new self( sprintf( 'No connection with uuid "%s".', $uuid ) );
	}
}
