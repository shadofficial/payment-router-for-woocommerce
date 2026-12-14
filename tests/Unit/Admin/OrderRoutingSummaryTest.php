<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit\Admin;

use PHPUnit\Framework\TestCase;
use PRWC\Admin\OrderRoutingSummary;

/**
 * Reading an order's routing back, long after it was paid.
 *
 * The cases worth covering are the ones where configuration has moved on
 * since: a deleted account, a deleted rule, an order that never went through
 * the router. Those are what a merchant hits while reconciling, and they are
 * precisely when a blank cell is least acceptable.
 *
 * @covers \PRWC\Admin\OrderRoutingSummary
 */
final class OrderRoutingSummaryTest extends TestCase {

	public function test_names_the_account_and_rule_that_decided(): void {
		$summary = new OrderRoutingSummary(
			'conn-1',
			'Stripe EU',
			'rule-1',
			'European orders',
			'pi_123',
			'abc123def456789'
		);

		$this->assertTrue( $summary->wasRouted() );
		$this->assertSame( 'Stripe EU', $summary->accountName() );
		$this->assertSame( 'European orders', $summary->ruleName() );
		$this->assertFalse( $summary->usedDefaultAccount() );
		$this->assertSame( 'pi_123', $summary->reference() );
		$this->assertFalse( $summary->referencesDeletedConfig() );
	}

	/**
	 * No rule matched is a normal outcome, not a fault, and has to read that
	 * way -- a merchant seeing "none" next to an order wonders what broke.
	 */
	public function test_an_order_that_fell_through_to_the_default_says_so(): void {
		$summary = new OrderRoutingSummary(
			'conn-1',
			'Stripe EU',
			'',
			null,
			'pi_123',
			'abc123'
		);

		$this->assertTrue( $summary->usedDefaultAccount() );
		$this->assertFalse( $summary->referencesDeletedConfig() );
	}

	/**
	 * The uuid survives in the text because it is the only remaining handle
	 * tying the order to a provider dashboard.
	 */
	public function test_a_deleted_account_is_named_by_its_identifier(): void {
		$summary = new OrderRoutingSummary(
			'conn-deleted-0123456789',
			null,
			'rule-1',
			'European orders',
			'pi_123',
			'abc123'
		);

		$this->assertNull( $summary->accountName() );
		$this->assertStringContainsString( 'conn-deleted', $summary->accountReference() );
		$this->assertTrue( $summary->referencesDeletedConfig() );
	}

	public function test_a_deleted_rule_is_distinguished_from_no_rule(): void {
		$deleted = new OrderRoutingSummary( 'conn-1', 'Stripe EU', 'rule-gone', null, '', '' );
		$none    = new OrderRoutingSummary( 'conn-1', 'Stripe EU', '', null, '', '' );

		$this->assertNull( $deleted->ruleName() );
		$this->assertFalse( $deleted->usedDefaultAccount() );
		$this->assertTrue( $none->usedDefaultAccount() );
		$this->assertTrue( $deleted->referencesDeletedConfig() );
		$this->assertFalse( $none->referencesDeletedConfig() );
	}

	/**
	 * Orders paid by another gateway, or predating the plugin, get no panel
	 * rather than a panel full of dashes.
	 */
	public function test_an_unrouted_order_reports_itself_as_such(): void {
		$summary = new OrderRoutingSummary( '', null, '', null, '', '' );

		$this->assertFalse( $summary->wasRouted() );
		$this->assertNull( $summary->accountName() );
		$this->assertFalse( $summary->referencesDeletedConfig() );
	}

	public function test_a_payment_with_no_reference_says_so_rather_than_showing_nothing(): void {
		$summary = new OrderRoutingSummary( 'conn-1', 'Stripe EU', '', null, '', '' );

		$this->assertSame( '', $summary->reference() );
		$this->assertSame( '', $summary->contextHash() );
	}

	public function test_long_identifiers_are_shortened_for_reading(): void {
		$summary = new OrderRoutingSummary(
			'conn-1',
			'Stripe EU',
			'',
			null,
			'pi_123',
			'0123456789abcdef0123456789abcdef'
		);

		$hash = $summary->contextHash();

		$this->assertStringStartsWith( '0123456789ab', $hash );
		$this->assertStringEndsWith( '…', $hash );
		$this->assertLessThan( 20, strlen( $hash ) );
	}
}
