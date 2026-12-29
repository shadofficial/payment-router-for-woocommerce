<?php
declare( strict_types=1 );

namespace PRWC\Rest;

use PRWC\Domain\AccountIdentity;

/**
 * The provider's account details for each key set, kept in a connection's
 * public configuration.
 *
 * @internal
 *
 * One record per mode, because test and live keys can belong to different
 * accounts -- which is one of the mistakes the records exist to show:
 *
 *   found        The provider named the account. Carries its AccountIdentity.
 *   unavailable  The key set is stored, but the provider would not say whose
 *                it is: unreachable, a wrong key, or a restricted key.
 *
 * A mode with no keys has no record. The records are written by the server
 * only. The credentials form replaces the public configuration wholesale on
 * every save, so withoutRecords() strips anything a client sends under the
 * key, and the server puts its own records back.
 *
 * Pure, so the rules are testable without WordPress.
 */
final class IdentityRecords {

	public const CONFIG_KEY = 'account_identities';

	public const FOUND       = 'found';
	public const UNAVAILABLE = 'unavailable';

	private const MODES = [ 'test', 'live' ];

	private function __construct() {}

	/**
	 * The records in a stored configuration, discarding anything malformed.
	 *
	 * @param array<string, mixed> $config Public configuration.
	 *
	 * @return array<string, array<string, mixed>> Keyed by mode.
	 */
	public static function from( array $config ): array {
		$stored  = $config[ self::CONFIG_KEY ] ?? null;
		$records = [];

		if ( ! is_array( $stored ) ) {
			return [];
		}

		foreach ( self::MODES as $mode ) {
			$record = $stored[ $mode ] ?? null;

			if ( ! is_array( $record ) ) {
				continue;
			}

			if ( self::UNAVAILABLE === ( $record['status'] ?? null ) ) {
				$records[ $mode ] = [ 'status' => self::UNAVAILABLE ];
				continue;
			}

			$identity = AccountIdentity::fromArray( $record );

			if ( null !== $identity ) {
				$records[ $mode ] = [ 'status' => self::FOUND ] + $identity->toArray();
			}
		}

		return $records;
	}

	/**
	 * Record what the provider said about one mode's keys.
	 *
	 * @param array<string, array<string, mixed>> $records  Current records.
	 * @param string                              $mode     'test' or 'live'.
	 * @param bool                                $hasKeys  Whether that mode has keys stored.
	 * @param AccountIdentity|null                $identity The provider's answer, or null when it gave none.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function record( array $records, string $mode, bool $hasKeys, ?AccountIdentity $identity ): array {
		if ( ! in_array( $mode, self::MODES, true ) ) {
			return $records;
		}

		if ( ! $hasKeys ) {
			unset( $records[ $mode ] );

			return $records;
		}

		$records[ $mode ] = null === $identity
			? [ 'status' => self::UNAVAILABLE ]
			: [ 'status' => self::FOUND ] + $identity->toArray();

		return $records;
	}

	/**
	 * A configuration without any records, as a client may not write them.
	 *
	 * @param array<string, mixed> $config Public configuration.
	 *
	 * @return array<string, mixed>
	 */
	public static function withoutRecords( array $config ): array {
		unset( $config[ self::CONFIG_KEY ] );

		return $config;
	}

	/**
	 * A configuration carrying these records.
	 *
	 * @param array<string, mixed>                $config  Public configuration.
	 * @param array<string, array<string, mixed>> $records Records to keep.
	 *
	 * @return array<string, mixed>
	 */
	public static function into( array $config, array $records ): array {
		$config = self::withoutRecords( $config );

		if ( [] !== $records ) {
			$config[ self::CONFIG_KEY ] = $records;
		}

		return $config;
	}
}
