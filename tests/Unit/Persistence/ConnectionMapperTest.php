<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit\Persistence;

use PHPUnit\Framework\TestCase;
use PRWC\Domain\Connection;
use PRWC\Domain\CurrencyCode;
use PRWC\Persistence\ConnectionMapper;
use PRWC\Persistence\PersistenceException;

/**
 * @covers \PRWC\Persistence\ConnectionMapper
 * @covers \PRWC\Persistence\PersistenceException
 */
final class ConnectionMapperTest extends TestCase {

	private ConnectionMapper $mapper;

	protected function setUp(): void {
		parent::setUp();
		$this->mapper = new ConnectionMapper();
	}

	public function test_maps_a_row_to_a_connection(): void {
		$connection = $this->mapper->toDomain(
			$this->row(
				[
					'supported_currencies' => '["USD","EUR"]',
					'supported_countries'  => '["US"]',
				]
			)
		);

		$this->assertSame( 'c1', $connection->uuid() );
		$this->assertSame( 'stripe', $connection->providerId() );
		$this->assertSame( 'Main account', $connection->label() );
		$this->assertTrue( $connection->isEnabled() );
		$this->assertCount( 2, $connection->supportedCurrencies() );
		$this->assertSame( 'US', $connection->supportedCountries()[0]->toString() );
	}

	/**
	 * MySQL hands tinyint back as a string on some driver and PHP combinations,
	 * so neither (bool) nor === 1 is safe alone.
	 *
	 * @dataProvider booleanShapes
	 */
	public function test_tinyint_columns_survive_the_driver( mixed $stored, bool $expected ): void {
		$connection = $this->mapper->toDomain( $this->row( [ 'enabled' => $stored ] ) );

		$this->assertSame( $expected, $connection->isEnabled() );
	}

	/**
	 * @return array<string, array{mixed, bool}>
	 */
	public static function booleanShapes(): array {
		return [
			'int one'     => [ 1, true ],
			'string one'  => [ '1', true ],
			'real true'   => [ true, true ],
			'int zero'    => [ 0, false ],
			'string zero' => [ '0', false ],
			'null'        => [ null, false ],
		];
	}

	/**
	 * @dataProvider emptyRestrictions
	 */
	public function test_an_absent_restriction_list_means_unrestricted( mixed $stored ): void {
		$connection = $this->mapper->toDomain( $this->row( [ 'supported_currencies' => $stored ] ) );

		$this->assertSame( [], $connection->supportedCurrencies() );
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public static function emptyRestrictions(): array {
		return [
			'null'         => [ null ],
			'empty string' => [ '' ],
			'empty array'  => [ '[]' ],
		];
	}

	/**
	 * The important one. A restriction list that will not parse must NOT come
	 * back as "no restriction" -- that would turn a EUR-only account into one
	 * that serves every currency, which is a fail-open on a corrupt row.
	 *
	 * @dataProvider corruptRestrictions
	 */
	public function test_a_corrupt_restriction_list_throws_rather_than_widening( mixed $stored ): void {
		$this->expectException( PersistenceException::class );

		$this->mapper->toDomain( $this->row( [ 'supported_currencies' => $stored ] ) );
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public static function corruptRestrictions(): array {
		return [
			'truncated json'  => [ '["USD"' ],
			'not json at all' => [ 'USD,EUR' ],
			'nested entry'    => [ '[["USD"]]' ],
			'numeric entry'   => [ '[840]' ],
			'invalid code'    => [ '["DOLLARS"]' ],
		];
	}

	/**
	 * json_encode() turns an array with non-sequential keys into an object, so
	 * a stored {"0":"USD"} is a benign artefact rather than corruption. The
	 * values are still validated, which is the check that protects against
	 * widening what the connection serves.
	 */
	public function test_a_json_object_is_read_as_a_list(): void {
		$connection = $this->mapper->toDomain(
			$this->row( [ 'supported_currencies' => '{"0":"USD","2":"EUR"}' ] )
		);

		$this->assertSame(
			[ 'USD', 'EUR' ],
			array_map(
				static fn ( $code ): string => $code->toString(),
				$connection->supportedCurrencies()
			)
		);
	}

	/**
	 * @dataProvider missingColumns
	 */
	public function test_required_columns_are_required( string $column ): void {
		$row = $this->row();
		unset( $row[ $column ] );

		$this->expectException( PersistenceException::class );
		$this->expectExceptionMessageMatches( '/' . $column . ' is missing/' );

		$this->mapper->toDomain( $row );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function missingColumns(): array {
		return [
			'uuid'        => [ 'uuid' ],
			'provider_id' => [ 'provider_id' ],
		];
	}

	public function test_maps_a_connection_back_to_a_row(): void {
		$connection = Connection::create(
			'c1',
			'stripe',
			'Main account',
			true,
			true,
			[ CurrencyCode::fromString( 'USD' ) ]
		);

		$row = $this->mapper->toRow( $connection, '2026-11-26 10:00:00' );

		$this->assertSame( 'c1', $row['uuid'] );
		$this->assertSame( 1, $row['enabled'] );
		$this->assertSame( 1, $row['is_default'] );
		$this->assertSame( '["USD"]', $row['supported_currencies'] );
		$this->assertSame( '[]', $row['supported_countries'] );
		$this->assertSame( '2026-11-26 10:00:00', $row['updated_at'] );
	}

	/**
	 * Credentials must not travel with an ordinary connection save, or editing
	 * a label would blank an API key.
	 */
	public function test_a_mapped_row_carries_no_credentials(): void {
		$row = $this->mapper->toRow( Connection::create( 'c1', 'stripe', 'Main' ), '2026-11-26 10:00:00' );

		$this->assertArrayNotHasKey( 'secrets', $row );
		$this->assertArrayNotHasKey( 'public_config', $row );
	}

	public function test_round_trips(): void {
		$original = Connection::create(
			'c1',
			'stripe',
			'Main account',
			true,
			false,
			[ CurrencyCode::fromString( 'EUR' ) ]
		);

		$row       = $this->mapper->toRow( $original, '2026-11-26 10:00:00' );
		$recovered = $this->mapper->toDomain( $row );

		$this->assertSame( $original->uuid(), $recovered->uuid() );
		$this->assertSame( $original->isEnabled(), $recovered->isEnabled() );
		$this->assertSame(
			$original->supportedCurrencies()[0]->toString(),
			$recovered->supportedCurrencies()[0]->toString()
		);
	}

	/**
	 * @param array<string, mixed> $overrides Columns to change.
	 *
	 * @return array<string, mixed>
	 */
	private function row( array $overrides = [] ): array {
		return array_merge(
			[
				'uuid'                 => 'c1',
				'provider_id'          => 'stripe',
				'label'                => 'Main account',
				'enabled'              => '1',
				'is_default'           => '0',
				'supported_currencies' => null,
				'supported_countries'  => null,
			],
			$overrides
		);
	}
}
