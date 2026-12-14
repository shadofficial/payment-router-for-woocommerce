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
 * An exact monetary amount.
 *
 * PUBLIC API.
 *
 * Stored as an integer number of minor units, never a float. A routing rule
 * that fires at "over 100.00" must not depend on whether 100.00 happens to be
 * representable in binary floating point, and a rounding error here selects a
 * different merchant account.
 *
 * Negative amounts are permitted: refunds and credit notes are real.
 *
 * @api
 */
final class Money {

	private function __construct(
		private readonly int $minorAmount,
		private readonly CurrencyCode $currency
	) {}

	/**
	 * @param int $minorAmount Amount in the currency's smallest unit (cents, yen, fils).
	 */
	public static function ofMinor( int $minorAmount, CurrencyCode $currency ): self {
		return new self( $minorAmount, $currency );
	}

	public static function zero( CurrencyCode $currency ): self {
		return new self( 0, $currency );
	}

	/**
	 * Parse a decimal string exactly.
	 *
	 * String rather than float on purpose: WooCommerce hands totals around as
	 * strings, and converting through a float to get back to an integer is how
	 * 19.99 becomes 1998.
	 *
	 * Trailing zeros beyond the currency's precision are accepted ("1.5000" in
	 * USD is 150 cents). Significant digits beyond it are rejected rather than
	 * rounded -- silently rounding a total is how a customer is charged an
	 * amount nobody displayed to them.
	 *
	 * @param string $decimal Such as "19.99", "-5", "1.5000".
	 *
	 * @throws InvalidValueException When the string is not a decimal number, or
	 *                               carries more precision than the currency has.
	 */
	public static function fromDecimalString( string $decimal, CurrencyCode $currency ): self {
		$trimmed = trim( $decimal );

		if ( 1 !== preg_match( '/^(?<sign>[+-]?)(?<whole>\d+)(?:\.(?<fraction>\d*))?$/', $trimmed, $matches ) ) {
			throw InvalidValueException::notA( 'A decimal number', $decimal );
		}

		$exponent = $currency->exponent();
		$fraction = $matches['fraction'] ?? '';

		// Anything beyond the currency's precision must be zeros.
		$excess = substr( $fraction, $exponent );

		if ( '' !== $excess && 0 !== preg_match( '/[1-9]/', $excess ) ) {
			throw InvalidValueException::tooPrecise( $decimal, $currency->toString(), $exponent );
		}

		$significant = str_pad( substr( $fraction, 0, $exponent ), $exponent, '0' );
		$minor       = (int) ( $matches['whole'] . $significant );

		return new self( '-' === $matches['sign'] ? -$minor : $minor, $currency );
	}

	public function minorAmount(): int {
		return $this->minorAmount;
	}

	public function currency(): CurrencyCode {
		return $this->currency;
	}

	/**
	 * Render as a plain decimal string, no symbol, no thousands separator.
	 *
	 * For logs, traces and API payloads. Customer-facing formatting is the
	 * platform layer's job -- it is the only layer that knows the locale.
	 */
	public function toDecimalString(): string {
		$exponent = $this->currency->exponent();
		$sign     = $this->minorAmount < 0 ? '-' : '';
		$absolute = (string) abs( $this->minorAmount );

		if ( 0 === $exponent ) {
			return $sign . $absolute;
		}

		$padded   = str_pad( $absolute, $exponent + 1, '0', STR_PAD_LEFT );
		$whole    = substr( $padded, 0, -$exponent );
		$fraction = substr( $padded, -$exponent );

		return $sign . $whole . '.' . $fraction;
	}

	/**
	 * @throws InvalidValueException When the currencies differ.
	 */
	public function compareTo( self $other ): int {
		$this->assertSameCurrency( $other );

		return $this->minorAmount <=> $other->minorAmount;
	}

	/**
	 * @throws InvalidValueException When the currencies differ.
	 */
	public function isGreaterThan( self $other ): bool {
		return $this->compareTo( $other ) > 0;
	}

	/**
	 * @throws InvalidValueException When the currencies differ.
	 */
	public function isGreaterThanOrEqualTo( self $other ): bool {
		return $this->compareTo( $other ) >= 0;
	}

	/**
	 * @throws InvalidValueException When the currencies differ.
	 */
	public function isLessThan( self $other ): bool {
		return $this->compareTo( $other ) < 0;
	}

	/**
	 * @throws InvalidValueException When the currencies differ.
	 */
	public function isLessThanOrEqualTo( self $other ): bool {
		return $this->compareTo( $other ) <= 0;
	}

	/**
	 * Equality includes the currency: 100 USD does not equal 100 EUR.
	 */
	public function equals( self $other ): bool {
		return $this->minorAmount === $other->minorAmount
			&& $this->currency->equals( $other->currency );
	}

	public function isSameCurrencyAs( self $other ): bool {
		return $this->currency->equals( $other->currency );
	}

	/**
	 * @throws InvalidValueException When the currencies differ.
	 */
	private function assertSameCurrency( self $other ): void {
		if ( ! $this->currency->equals( $other->currency ) ) {
			throw InvalidValueException::currencyMismatch(
				$this->currency->toString(),
				$other->currency->toString()
			);
		}
	}
}

// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
