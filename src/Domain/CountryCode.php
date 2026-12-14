<?php
declare( strict_types=1 );
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- these
// messages are developer-facing and never reach a response body. The REST layer
// catches domain exceptions and rethrows with literal-only text, and storage
// failures return a generic string, so no value taken from a request is ever
// echoed back; see Rest\InvalidRequestException and the controllers'
// storageError(). What the messages do reach is the log, where esc_html()
// would turn every quote and arrow into an entity and make the record harder
// to read than the failure it describes.
// esc_html() is also unavailable here: this directory is framework-free, and
// bin/verify-architecture.php fails the build on any WordPress call.

namespace PRWC\Domain;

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

// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
