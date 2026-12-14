<?php
declare( strict_types=1 );

namespace PRWC\Support\Exception;

use RuntimeException;

/**
 * Raised when the container cannot satisfy a service id.
 *
 * Always a programming error, never a runtime condition, so it is deliberately
 * unchecked and carries detail useful only to developers.
 *
 * @internal
 */
final class ServiceNotFoundException extends RuntimeException {

	public static function forId( string $id ): self {
		return new self( sprintf( 'No service registered for "%s".', $id ) );
	}

	/**
	 * @param string        $id    The id that closed the loop.
	 * @param array<string> $chain Ids currently mid-resolution.
	 */
	public static function circular( string $id, array $chain ): self {
		return new self(
			sprintf(
				'Circular service definition for "%s". Resolution chain: %s.',
				$id,
				implode( ' -> ', [ ...$chain, $id ] )
			)
		);
	}

	public static function wrongType( string $expected, string $actual ): self {
		return new self(
			sprintf( 'Service "%s" resolved to %s, which is not an instance of it.', $expected, $actual )
		);
	}
}
