<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit\Domain;

use PHPUnit\Framework\TestCase;
use PRWC\Domain\Connection;
use PRWC\Domain\ContextOrigin;
use PRWC\Domain\CountryCode;
use PRWC\Domain\CurrencyCode;
use PRWC\Domain\InvalidValueException;
use PRWC\Domain\Money;
use PRWC\Domain\RoutingContext;

/**
 * @covers \PRWC\Domain\Connection
 */
final class ConnectionTest extends TestCase {

	public function test_an_unrestricted_enabled_connection_serves_anything(): void {
		$this->assertTrue( $this->connection()->canServe( $this->context( 'USD', 'US' ) ) );
		$this->assertTrue( $this->connection()->canServe( $this->context( 'JPY', 'JP' ) ) );
	}

	public function test_a_disabled_connection_serves_nothing(): void {
		$connection = Connection::create( 'c1', 'stripe', 'Main', false );

		$this->assertFalse( $connection->canServe( $this->context( 'USD', 'US' ) ) );
	}

	public function test_currency_restriction(): void {
		$connection = Connection::create(
			'c1',
			'stripe',
			'Euro account',
			true,
			false,
			[ CurrencyCode::fromString( 'EUR' ) ]
		);

		$this->assertTrue( $connection->canServe( $this->context( 'EUR', 'DE' ) ) );
		$this->assertFalse( $connection->canServe( $this->context( 'USD', 'DE' ) ) );
	}

	public function test_country_restriction_accepts_either_address(): void {
		$connection = $this->restrictedToCountries( [ 'CA' ] );

		$this->assertTrue( $connection->canServe( $this->context( 'USD', 'CA' ) ) );
		$this->assertTrue( $connection->canServe( $this->context( 'USD', null, 'CA' ) ) );
		$this->assertFalse( $connection->canServe( $this->context( 'USD', 'US' ) ) );
	}

	/**
	 * Routing to a country-restricted account on the hope that the customer
	 * turns out to be in the right country is how a payment gets declined
	 * after the order already exists.
	 */
	public function test_country_restricted_connection_will_not_serve_an_unknown_country(): void {
		$this->assertFalse(
			$this->restrictedToCountries( [ 'CA' ] )->canServe( $this->context( 'USD', null ) )
		);
	}

	/**
	 * An unrestricted connection has nothing to disagree with, so an unknown
	 * country is fine -- otherwise no cart could route before the address form
	 * is filled in.
	 */
	public function test_unrestricted_connection_serves_an_unknown_country(): void {
		$this->assertTrue( $this->connection()->canServe( $this->context( 'USD', null ) ) );
	}

	/**
	 * @dataProvider emptyIdentifiers
	 */
	public function test_identifiers_are_required( string $uuid, string $providerId ): void {
		$this->expectException( InvalidValueException::class );

		Connection::create( $uuid, $providerId, 'Label' );
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function emptyIdentifiers(): array {
		return [
			'no uuid'     => [ '  ', 'stripe' ],
			'no provider' => [ 'c1', '' ],
		];
	}

	public function test_exposes_its_configuration(): void {
		$connection = Connection::create( 'c1', 'stripe', 'Main', true, true );

		$this->assertSame( 'c1', $connection->uuid() );
		$this->assertSame( 'stripe', $connection->providerId() );
		$this->assertSame( 'Main', $connection->label() );
		$this->assertTrue( $connection->isEnabled() );
		$this->assertTrue( $connection->isDefault() );
		$this->assertSame( [], $connection->supportedCurrencies() );
		$this->assertSame( [], $connection->supportedCountries() );
	}

	private function connection(): Connection {
		return Connection::create( 'c1', 'stripe', 'Main' );
	}

	/**
	 * @param list<string> $countries Country codes.
	 */
	private function restrictedToCountries( array $countries ): Connection {
		return Connection::create(
			'c1',
			'stripe',
			'Restricted',
			true,
			false,
			[],
			array_map( static fn ( string $c ): CountryCode => CountryCode::fromString( $c ), $countries )
		);
	}

	private function context( string $currency, ?string $billing, ?string $shipping = null ): RoutingContext {
		$code = CurrencyCode::fromString( $currency );

		return RoutingContext::create(
			ContextOrigin::Cart,
			$code,
			Money::ofMinor( 1000, $code ),
			null === $billing ? null : CountryCode::fromString( $billing ),
			null === $shipping ? null : CountryCode::fromString( $shipping )
		);
	}
}
