<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit\Rest;

use PHPUnit\Framework\TestCase;
use PRWC\Rest\ModeConfig;

/**
 * @covers \PRWC\Rest\ModeConfig
 */
final class ModeConfigTest extends TestCase {

	public function test_storing_live_keys_without_switching_keeps_the_test_key_active(): void {
		$config = ModeConfig::withValues( [], 'test', [ 'publishable_key' => 'pk_test_1' ], 'test' );
		$config = ModeConfig::withValues( $config, 'live', [ 'publishable_key' => 'pk_live_1' ], 'test' );

		$this->assertSame( 'test', $config['mode'] );
		$this->assertSame( 'pk_test_1', $config['publishable_key'] );
		$this->assertSame( 'pk_live_1', ModeConfig::forMode( $config, 'live' )['publishable_key'] );
	}

	public function test_switching_mode_brings_that_modes_values_to_the_top(): void {
		$config = ModeConfig::withValues(
			[],
			'test',
			[
				'publishable_key' => 'pk_test_1',
				'only_test'       => 'x',
			],
			'test'
		);
		$config = ModeConfig::withValues( $config, 'live', [ 'publishable_key' => 'pk_live_1' ], 'live' );

		$this->assertSame( 'live', $config['mode'] );
		$this->assertSame( 'pk_live_1', $config['publishable_key'] );
		$this->assertArrayNotHasKey( 'only_test', $config );
	}

	public function test_a_value_not_sent_is_kept(): void {
		$config = ModeConfig::withValues( [], 'test', [ 'publishable_key' => 'pk_test_1' ], 'test' );
		$config = ModeConfig::withValues( $config, 'test', [], 'test' );

		$this->assertSame( 'pk_test_1', $config['publishable_key'] );
	}

	public function test_a_configuration_saved_before_modes_belongs_to_the_active_mode(): void {
		$legacy = [
			'mode'            => 'live',
			'publishable_key' => 'pk_live_old',
		];

		$this->assertSame( [ 'publishable_key' => 'pk_live_old' ], ModeConfig::forMode( $legacy, 'live' ) );
		$this->assertSame( [], ModeConfig::forMode( $legacy, 'test' ) );
	}

	public function test_legacy_values_survive_the_first_save_of_the_other_mode(): void {
		$legacy = [
			'mode'            => 'test',
			'publishable_key' => 'pk_test_old',
		];
		$config = ModeConfig::withValues( $legacy, 'live', [ 'publishable_key' => 'pk_live_1' ], 'test' );

		$this->assertSame( 'pk_test_old', $config['publishable_key'] );
		$this->assertSame( 'pk_test_old', ModeConfig::forMode( $config, 'test' )['publishable_key'] );
	}

	public function test_the_servers_account_records_are_kept(): void {
		$records = [ 'test' => [ 'status' => 'unavailable' ] ];
		$config  = ModeConfig::withValues( [ 'account_identities' => $records ], 'test', [ 'publishable_key' => 'pk' ], 'test' );

		$this->assertSame( $records, $config['account_identities'] );
	}

	public function test_reserved_keys_cannot_be_written_as_mode_values(): void {
		$config = ModeConfig::withValues(
			[],
			'test',
			[
				'mode'               => 'live',
				'modes'              => 'x',
				'account_identities' => 'x',
			],
			'test'
		);

		$this->assertSame( 'test', $config['mode'] );
		$this->assertSame( [], ModeConfig::forMode( $config, 'test' ) );
		$this->assertSame( $config, ModeConfig::withValue( $config, 'test', 'mode', 'live' ) );
	}

	public function test_one_value_can_be_set_and_cleared_for_one_mode(): void {
		$config = ModeConfig::withValues( [], 'test', [ 'publishable_key' => 'pk' ], 'test' );
		$config = ModeConfig::withValue( $config, 'live', 'choice', 'pmc_live' );

		$this->assertArrayNotHasKey( 'choice', $config );
		$this->assertSame( 'pmc_live', ModeConfig::forMode( $config, 'live' )['choice'] );

		$config = ModeConfig::withValue( $config, 'live', 'choice', null );

		$this->assertArrayNotHasKey( 'choice', ModeConfig::forMode( $config, 'live' ) );
	}

	public function test_non_scalar_values_are_dropped(): void {
		$config = ModeConfig::withValues(
			[],
			'test',
			[
				'publishable_key' => [ 'x' ],
				'n'               => 5,
			],
			'test'
		);

		$this->assertSame( [ 'n' => '5' ], ModeConfig::forMode( $config, 'test' ) );
	}
}
