<?php
declare( strict_types=1 );

namespace WPR\Domain;

/**
 * An ISO 3166-1 alpha-2 country code.
 *
 * PUBLIC API.
 *
 * Deliberately not validated against a list of real countries. The list
 * changes, WooCommerce ships its own, and a routing engine that rejects a
 * country WooCommerce accepts would block a checkout over a data-freshness
 * disagreement. Shape is validated; membership is not.
 *
 * @api
 */
final class CountryCode {

	private function __construct(
		private readonly string $code
	) {}

	/**
	 * @param string $code Two-letter code, case-insensitive.
	 *
	 * @throws InvalidValueException When the code is not two letters.
	 */
	public static function fromString( string $code ): self {
		$normalised = strtoupper( trim( $code ) );

		if ( 1 !== preg_match( '/^[A-Z]{2}$/', $normalised ) ) {
			throw InvalidValueException::notA( 'A two-letter ISO 3166-1 country code', $code );
		}

		return new self( $normalised );
	}

	public function toString(): string {
		return $this->code;
	}

	public function equals( self $other ): bool {
		return $this->code === $other->code;
	}
}
