<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit\Domain;

use PHPUnit\Framework\TestCase;
use PRWC\Domain\AccountIdentity;
use PRWC\Domain\InvalidValueException;

/**
 * @covers \PRWC\Domain\AccountIdentity
 */
final class AccountIdentityTest extends TestCase {

	public function test_keeps_what_identifies_the_account(): void {
		$identity = AccountIdentity::create( ' acct_123 ', 'Acme Store', 'gb', 'gbp' );

		$this->assertSame( 'acct_123', $identity->accountId() );
		$this->assertSame( 'Acme Store', $identity->displayName() );
		$this->assertSame( 'GB', $identity->country() );
		$this->assertSame( 'GBP', $identity->defaultCurrency() );
	}

	public function test_an_account_needs_an_id(): void {
		$this->expectException( InvalidValueException::class );

		AccountIdentity::create( '   ' );
	}

	public function test_an_overlong_id_is_refused(): void {
		$this->expectException( InvalidValueException::class );

		AccountIdentity::create( str_repeat( 'a', 256 ) );
	}

	public function test_codes_that_are_not_codes_are_dropped(): void {
		$identity = AccountIdentity::create( 'acct_1', '', 'Great Britain', 'pounds' );

		$this->assertNull( $identity->country() );
		$this->assertNull( $identity->defaultCurrency() );
	}

	public function test_names_lose_control_characters_and_are_bounded(): void {
		$identity = AccountIdentity::create( 'acct_1', "Acme\n\tStore" . str_repeat( 'x', 300 ) );

		$this->assertStringStartsWith( 'Acme Store', $identity->displayName() );
		$this->assertSame( 200, mb_strlen( $identity->displayName() ) );
	}

	public function test_round_trips_through_storage(): void {
		$identity = AccountIdentity::create( 'acct_1', 'Acme', 'US', 'USD' );

		$this->assertEquals( $identity, AccountIdentity::fromArray( $identity->toArray() ) );
	}

	public function test_an_unreadable_stored_record_is_null_rather_than_an_error(): void {
		$this->assertNull( AccountIdentity::fromArray( 'acct_1' ) );
		$this->assertNull( AccountIdentity::fromArray( [ 'display_name' => 'Acme' ] ) );
		$this->assertNull( AccountIdentity::fromArray( [ 'account_id' => '' ] ) );
	}
}
