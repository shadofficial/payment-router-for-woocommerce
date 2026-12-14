<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit\Domain;

use PHPUnit\Framework\TestCase;
use PRWC\Domain\CurrencyCode;
use PRWC\Domain\InvalidValueException;
use PRWC\Domain\Money;

/**
 * @covers \PRWC\Domain\Money
 * @covers \PRWC\Domain\CurrencyCode
 */
final class MoneyTest extends TestCase {

	public function test_minor_units_round_trip(): void {
		$money = Money::ofMinor( 1999, CurrencyCode::fromString( 'USD' ) );

		$this->assertSame( 1999, $money->minorAmount() );
		$this->assertSame( '19.99', $money->toDecimalString() );
	}

	/**
	 * The entire reason this class exists: 19.99 through a float and back is
	 * 1998 minor units often enough to matter.
	 */
	public function test_decimal_strings_parse_exactly(): void {
		$usd = CurrencyCode::fromString( 'USD' );

		$this->assertSame( 1999, Money::fromDecimalString( '19.99', $usd )->minorAmount() );
		$this->assertSame( 1000, Money::fromDecimalString( '10', $usd )->minorAmount() );
		$this->assertSame( 150, Money::fromDecimalString( '1.5', $usd )->minorAmount() );
		$this->assertSame( 150, Money::fromDecimalString( '1.5000', $usd )->minorAmount() );
		$this->assertSame( -2550, Money::fromDecimalString( '-25.50', $usd )->minorAmount() );
	}

	/**
	 * @dataProvider currencyExponents
	 */
	public function test_minor_units_follow_the_currency( string $code, int $exponent, string $decimal, int $minor ): void {
		$currency = CurrencyCode::fromString( $code );

		$this->assertSame( $exponent, $currency->exponent() );
		$this->assertSame( $minor, Money::fromDecimalString( $decimal, $currency )->minorAmount() );
		$this->assertSame( $decimal, Money::ofMinor( $minor, $currency )->toDecimalString() );
	}

	/**
	 * @return array<string, array{string, int, string, int}>
	 */
	public static function currencyExponents(): array {
		return [
			'two decimals'   => [ 'USD', 2, '12.34', 1234 ],
			'no minor unit'  => [ 'JPY', 0, '1234', 1234 ],
			'three decimals' => [ 'KWD', 3, '1.234', 1234 ],
		];
	}

	/**
	 * Rounding here would charge an amount nobody displayed to the customer.
	 */
	public function test_excess_precision_is_rejected_not_rounded(): void {
		$this->expectException( InvalidValueException::class );
		$this->expectExceptionMessageMatches( '/more precision than USD allows/' );

		Money::fromDecimalString( '19.999', CurrencyCode::fromString( 'USD' ) );
	}

	public function test_trailing_zeros_beyond_precision_are_accepted(): void {
		$money = Money::fromDecimalString( '19.9900', CurrencyCode::fromString( 'USD' ) );

		$this->assertSame( 1999, $money->minorAmount() );
	}

	/**
	 * @dataProvider malformedAmounts
	 */
	public function test_malformed_amounts_are_rejected( string $amount ): void {
		$this->expectException( InvalidValueException::class );

		Money::fromDecimalString( $amount, CurrencyCode::fromString( 'USD' ) );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function malformedAmounts(): array {
		return [
			'empty'       => [ '' ],
			'words'       => [ 'free' ],
			'thousands'   => [ '1,000.00' ],
			'symbol'      => [ '$10.00' ],
			'no whole'    => [ '.50' ],
			'two dots'    => [ '1.0.0' ],
			'exponential' => [ '1e3' ],
		];
	}

	public function test_comparisons(): void {
		$usd  = CurrencyCode::fromString( 'USD' );
		$ten  = Money::ofMinor( 1000, $usd );
		$five = Money::ofMinor( 500, $usd );

		$this->assertTrue( $ten->isGreaterThan( $five ) );
		$this->assertTrue( $ten->isGreaterThanOrEqualTo( $ten ) );
		$this->assertTrue( $five->isLessThan( $ten ) );
		$this->assertTrue( $five->isLessThanOrEqualTo( $five ) );
		$this->assertFalse( $five->isGreaterThan( $ten ) );
		$this->assertSame( 0, $ten->compareTo( Money::ofMinor( 1000, $usd ) ) );
	}

	/**
	 * Comparing across currencies would need a rate, and a rate makes the
	 * engine non-deterministic.
	 */
	public function test_comparing_different_currencies_throws(): void {
		$this->expectException( InvalidValueException::class );
		$this->expectExceptionMessageMatches( '/different currencies/' );

		Money::ofMinor( 1000, CurrencyCode::fromString( 'USD' ) )
			->isGreaterThan( Money::ofMinor( 100, CurrencyCode::fromString( 'EUR' ) ) );
	}

	public function test_equality_includes_the_currency(): void {
		$amount = Money::ofMinor( 1000, CurrencyCode::fromString( 'USD' ) );

		$this->assertTrue( $amount->equals( Money::ofMinor( 1000, CurrencyCode::fromString( 'USD' ) ) ) );
		$this->assertFalse( $amount->equals( Money::ofMinor( 1000, CurrencyCode::fromString( 'EUR' ) ) ) );
		$this->assertFalse( $amount->isSameCurrencyAs( Money::ofMinor( 1, CurrencyCode::fromString( 'EUR' ) ) ) );
	}

	public function test_negative_amounts_render_correctly(): void {
		$this->assertSame(
			'-0.05',
			Money::ofMinor( -5, CurrencyCode::fromString( 'USD' ) )->toDecimalString()
		);
	}

	public function test_zero(): void {
		$zero = Money::zero( CurrencyCode::fromString( 'USD' ) );

		$this->assertSame( 0, $zero->minorAmount() );
		$this->assertSame( '0.00', $zero->toDecimalString() );
	}

	/**
	 * @dataProvider badCurrencyCodes
	 */
	public function test_currency_codes_are_validated( string $code ): void {
		$this->expectException( InvalidValueException::class );

		CurrencyCode::fromString( $code );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function badCurrencyCodes(): array {
		return [
			'too short' => [ 'US' ],
			'too long'  => [ 'USDD' ],
			'numeric'   => [ '840' ],
			'empty'     => [ '' ],
		];
	}

	public function test_currency_codes_are_case_insensitive(): void {
		$this->assertSame( 'EUR', CurrencyCode::fromString( ' eur ' )->toString() );
	}
}
