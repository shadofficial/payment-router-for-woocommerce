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
 * An ISO 4217 currency code.
 *
 * PUBLIC API.
 *
 * Carries its own minor-unit exponent because Money cannot be correct without
 * it: 100 minor units is 1.00 USD but 100 JPY and 0.100 KWD. Hard-coding two
 * decimal places is the single most common money bug in e-commerce code.
 *
 * @api
 */
final class CurrencyCode {

	/**
	 * Currencies with no minor unit.
	 *
	 * @var list<string>
	 */
	private const ZERO_DECIMAL = [
		'BIF',
		'CLP',
		'DJF',
		'GNF',
		'ISK',
		'JPY',
		'KMF',
		'KRW',
		'PYG',
		'RWF',
		'UGX',
		'UYI',
		'VND',
		'VUV',
		'XAF',
		'XOF',
		'XPF',
	];

	/**
	 * Currencies with three minor-unit digits.
	 *
	 * @var list<string>
	 */
	private const THREE_DECIMAL = [
		'BHD',
		'IQD',
		'JOD',
		'KWD',
		'LYD',
		'OMR',
		'TND',
	];

	private function __construct(
		private readonly string $code
	) {}

	/**
	 * @param string $code Three-letter code, case-insensitive.
	 *
	 * @throws InvalidValueException When the code is not three letters.
	 */
	public static function fromString( string $code ): self {
		$normalised = strtoupper( trim( $code ) );

		if ( 1 !== preg_match( '/^[A-Z]{3}$/', $normalised ) ) {
			throw InvalidValueException::notA( 'A three-letter ISO 4217 currency code', $code );
		}

		return new self( $normalised );
	}

	public function toString(): string {
		return $this->code;
	}

	/**
	 * Number of digits after the decimal separator.
	 */
	public function exponent(): int {
		if ( in_array( $this->code, self::ZERO_DECIMAL, true ) ) {
			return 0;
		}

		if ( in_array( $this->code, self::THREE_DECIMAL, true ) ) {
			return 3;
		}

		return 2;
	}

	public function equals( self $other ): bool {
		return $this->code === $other->code;
	}
}

// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
