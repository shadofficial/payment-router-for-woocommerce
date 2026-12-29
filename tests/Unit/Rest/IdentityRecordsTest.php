<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit\Rest;

use PHPUnit\Framework\TestCase;
use PRWC\Domain\AccountIdentity;
use PRWC\Rest\IdentityRecords;

/**
 * @covers \PRWC\Rest\IdentityRecords
 */
final class IdentityRecordsTest extends TestCase {

	public function test_records_what_the_provider_said_per_mode(): void {
		$records = IdentityRecords::record( [], 'test', true, AccountIdentity::create( 'acct_1', 'Acme' ) );
		$records = IdentityRecords::record( $records, 'live', true, null );

		$this->assertSame( 'found', $records['test']['status'] );
		$this->assertSame( 'acct_1', $records['test']['account_id'] );
		$this->assertSame( [ 'status' => 'unavailable' ], $records['live'] );
	}

	public function test_a_mode_without_keys_has_no_record(): void {
		$records = IdentityRecords::record( [ 'live' => [ 'status' => 'unavailable' ] ], 'live', false, null );

		$this->assertSame( [], $records );
	}

	public function test_an_unknown_mode_is_ignored(): void {
		$this->assertSame( [], IdentityRecords::record( [], 'staging', true, AccountIdentity::create( 'acct_1' ) ) );
	}

	public function test_a_client_cannot_write_records(): void {
		$config = IdentityRecords::withoutRecords(
			[
				'mode'               => 'test',
				'account_identities' => [
					'test' => [
						'status'     => 'found',
						'account_id' => 'acct_forged',
					],
				],
			]
		);

		$this->assertSame( [ 'mode' => 'test' ], $config );
	}

	public function test_records_survive_a_round_trip_through_the_configuration(): void {
		$records = IdentityRecords::record( [], 'test', true, AccountIdentity::create( 'acct_1', 'Acme', 'US', 'USD' ) );
		$config  = IdentityRecords::into( [ 'mode' => 'test' ], $records );

		$this->assertSame( 'test', $config['mode'] );
		$this->assertSame( $records, IdentityRecords::from( $config ) );
	}

	public function test_no_records_leaves_no_key(): void {
		$this->assertSame( [ 'mode' => 'live' ], IdentityRecords::into( [ 'mode' => 'live' ], [] ) );
	}

	public function test_malformed_stored_records_are_dropped(): void {
		$config = [
			'account_identities' => [
				'test'    => [ 'status' => 'found' ],
				'live'    => 'acct_1',
				'staging' => [
					'status'     => 'found',
					'account_id' => 'acct_2',
				],
			],
		];

		$this->assertSame( [], IdentityRecords::from( $config ) );
	}
}
