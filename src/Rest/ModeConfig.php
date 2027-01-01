<?php
declare( strict_types=1 );

namespace PRWC\Rest;

/**
 * A connection's public configuration, kept per key set.
 *
 * @internal
 *
 * Public values used to be stored once per connection while secrets were
 * stored per mode. Saving live keys without switching to them therefore put
 * the live publishable key beside the test secret key that was still taking
 * payments, and checkout mounted Elements with one account's key while the
 * server charged with the other's.
 *
 * Each mode now has its own set under `modes`, and the active mode's set is
 * also written at the top level -- so everything that already reads, say,
 * `publishable_key` from the configuration keeps reading the right one
 * without knowing modes exist.
 *
 * A configuration saved before this has no `modes`: its flat values are taken
 * to belong to the mode that was active, which is the only set they can have
 * been used with.
 *
 * Pure, so the rules are testable without WordPress.
 */
final class ModeConfig {

	public const CONFIG_KEY = 'modes';

	public const TEST = 'test';
	public const LIVE = 'live';

	private const MODES = [ self::TEST, self::LIVE ];

	/**
	 * Keys that describe the connection rather than one key set, and are
	 * never mirrored from or into a mode's values.
	 */
	private const RESERVED = [ 'mode', self::CONFIG_KEY, IdentityRecords::CONFIG_KEY ];

	private function __construct() {}

	/**
	 * Which mode takes payments. Test unless the configuration says live.
	 *
	 * @param array<string, mixed> $config Stored configuration.
	 */
	public static function activeMode( array $config ): string {
		return self::LIVE === ( $config['mode'] ?? null ) ? self::LIVE : self::TEST;
	}

	/**
	 * Every mode's values.
	 *
	 * @param array<string, mixed> $config Stored configuration.
	 *
	 * @return array{test: array<string, string>, live: array<string, string>}
	 */
	public static function modes( array $config ): array {
		$modes  = [
			self::TEST => [],
			self::LIVE => [],
		];
		$stored = $config[ self::CONFIG_KEY ] ?? null;

		if ( is_array( $stored ) ) {
			foreach ( self::MODES as $mode ) {
				if ( is_array( $stored[ $mode ] ?? null ) ) {
					$modes[ $mode ] = self::clean( $stored[ $mode ] );
				}
			}

			return $modes;
		}

		$legacy = self::clean( array_diff_key( $config, array_flip( self::RESERVED ) ) );

		if ( self::LIVE === self::activeMode( $config ) ) {
			$modes[ self::LIVE ] = $legacy;
		} else {
			$modes[ self::TEST ] = $legacy;
		}

		return $modes;
	}

	/**
	 * One mode's values.
	 *
	 * @param array<string, mixed> $config Stored configuration.
	 * @param string               $mode   'test' or 'live'.
	 *
	 * @return array<string, string>
	 */
	public static function forMode( array $config, string $mode ): array {
		$modes = self::modes( $config );

		return self::LIVE === $mode ? $modes[ self::LIVE ] : $modes[ self::TEST ];
	}

	/**
	 * Save values for one mode, and say which mode now takes payments.
	 *
	 * Merges: a value not sent is kept, as the credentials form sends only
	 * the fields the merchant filled in.
	 *
	 * @param array<string, mixed> $config Stored configuration.
	 * @param string               $mode   The key set being written.
	 * @param array<string, mixed> $values Its public values.
	 * @param string               $active The mode that takes payments afterwards.
	 *
	 * @return array<string, mixed>
	 */
	public static function withValues( array $config, string $mode, array $values, string $active ): array {
		$modes = self::modes( $config );

		if ( in_array( $mode, self::MODES, true ) ) {
			$modes[ $mode ] = array_merge( $modes[ $mode ], self::clean( $values ) );
		}

		return self::flatten( $config, $modes, self::LIVE === $active ? self::LIVE : self::TEST );
	}

	/**
	 * Set or clear one value for one mode.
	 *
	 * @param array<string, mixed> $config Stored configuration.
	 * @param string               $mode   'test' or 'live'.
	 * @param string               $key    The value's name.
	 * @param string|null          $value  Null removes it.
	 *
	 * @return array<string, mixed>
	 */
	public static function withValue( array $config, string $mode, string $key, ?string $value ): array {
		$modes = self::modes( $config );

		if ( ! in_array( $mode, self::MODES, true ) || in_array( $key, self::RESERVED, true ) ) {
			return $config;
		}

		if ( null === $value ) {
			unset( $modes[ $mode ][ $key ] );
		} else {
			$modes[ $mode ][ $key ] = $value;
		}

		return self::flatten( $config, $modes, self::activeMode( $config ) );
	}

	/**
	 * @param array<string, mixed>                                            $config Stored configuration.
	 * @param array{test: array<string, string>, live: array<string, string>} $modes  Every mode's values.
	 * @param string                                                          $active The mode that takes payments.
	 *
	 * @return array<string, mixed>
	 */
	private static function flatten( array $config, array $modes, string $active ): array {
		// Only the server's own records survive from the old top level; the
		// mirrored values are rebuilt from the active mode, so switching mode
		// can never leave the other mode's key behind.
		$kept = array_intersect_key( $config, [ IdentityRecords::CONFIG_KEY => true ] );

		return array_merge(
			$modes[ $active ],
			$kept,
			[
				'mode'           => $active,
				self::CONFIG_KEY => $modes,
			]
		);
	}

	/**
	 * Keep string-keyed scalar values, as strings; drop anything reserved.
	 *
	 * @param array<mixed> $values Values to clean.
	 *
	 * @return array<string, string>
	 */
	private static function clean( array $values ): array {
		$clean = [];

		foreach ( $values as $key => $value ) {
			if ( is_string( $key ) && ! in_array( $key, self::RESERVED, true ) && is_scalar( $value ) ) {
				$clean[ $key ] = (string) $value;
			}
		}

		return $clean;
	}
}
