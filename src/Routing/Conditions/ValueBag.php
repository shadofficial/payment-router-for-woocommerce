<?php
declare( strict_types=1 );

namespace PRWC\Routing\Conditions;

/**
 * Safe reader for a stored condition value.
 *
 * @internal
 *
 * Stored values outlive the code that wrote them: a rule saved in 0.1.0 is
 * still in the database in 2.0, possibly hand-edited, possibly imported from
 * another store. Every read here is total -- it returns a usable value or the
 * stated fallback, and never a type error. Conditions decide what to do with
 * an empty result; the engine turns a false into "did not match".
 */
final class ValueBag {

	/**
	 * @param array<array-key, mixed> $fields Decoded stored value.
	 */
	private function __construct(
		private readonly array $fields
	) {}

	/**
	 * @param mixed $value Whatever was stored against the rule.
	 */
	public static function from( mixed $value ): self {
		return new self( is_array( $value ) ? $value : [] );
	}

	public function isEmpty(): bool {
		return [] === $this->fields;
	}

	/**
	 * A list of non-empty, trimmed, upper-cased strings.
	 *
	 * Upper-casing is right for every list this plugin stores -- currency and
	 * country codes -- and keeps a rule saved as "us" matching a context
	 * reporting "US".
	 *
	 * @return list<string>
	 */
	public function upperStrings( string $key ): array {
		$found = [];

		foreach ( $this->rawList( $key ) as $item ) {
			if ( ! is_string( $item ) && ! is_numeric( $item ) ) {
				continue;
			}

			$normalised = strtoupper( trim( (string) $item ) );

			if ( '' !== $normalised ) {
				$found[] = $normalised;
			}
		}

		return array_values( array_unique( $found ) );
	}

	/**
	 * A list of positive integers, as term ids are.
	 *
	 * @return list<int>
	 */
	public function positiveInts( string $key ): array {
		$found = [];

		foreach ( $this->rawList( $key ) as $item ) {
			if ( ! is_int( $item ) && ! ( is_string( $item ) && 1 === preg_match( '/^\d+$/', $item ) ) ) {
				continue;
			}

			$number = (int) $item;

			if ( $number > 0 ) {
				$found[] = $number;
			}
		}

		return array_values( array_unique( $found ) );
	}

	/**
	 * A string restricted to a known set.
	 *
	 * @param list<string> $allowed  Permitted values.
	 * @param string       $fallback Returned when the stored value is not one of them.
	 */
	public function enum( string $key, array $allowed, string $fallback ): string {
		$value = $this->fields[ $key ] ?? null;

		if ( is_string( $value ) ) {
			$normalised = strtolower( trim( $value ) );

			if ( in_array( $normalised, $allowed, true ) ) {
				return $normalised;
			}
		}

		return $fallback;
	}

	/**
	 * A decimal amount, as a string, exactly as stored.
	 *
	 * Returned as a string rather than a float so that Money can parse it
	 * without a lossy intermediate.
	 */
	public function decimalString( string $key ): ?string {
		$value = $this->fields[ $key ] ?? null;

		if ( is_int( $value ) ) {
			return (string) $value;
		}

		if ( is_string( $value ) && '' !== trim( $value ) ) {
			return trim( $value );
		}

		return null;
	}

	public function string( string $key ): ?string {
		$value = $this->fields[ $key ] ?? null;

		if ( ! is_string( $value ) ) {
			return null;
		}

		$trimmed = trim( $value );

		return '' === $trimmed ? null : $trimmed;
	}

	/**
	 * @return list<mixed>
	 */
	private function rawList( string $key ): array {
		$value = $this->fields[ $key ] ?? null;

		if ( ! is_array( $value ) ) {
			return [];
		}

		return array_values( $value );
	}
}
