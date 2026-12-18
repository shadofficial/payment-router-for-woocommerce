<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit\Support\Webhooks;

use PHPUnit\Framework\TestCase;
use PRWC\Support\Webhooks\WebhookOwnership;

/**
 * The rule that stops one connection acting on another's orders.
 *
 * A verified signature says who sent a delivery, not what they may touch.
 * Every case here where this wrongly returns true is a party with one
 * connection's webhook secret being able to mark another connection's order
 * paid.
 *
 * @covers \PRWC\Support\Webhooks\WebhookOwnership
 */
final class WebhookOwnershipTest extends TestCase {

	public function test_permits_a_connection_to_act_on_its_own_order(): void {
		$this->assertTrue( WebhookOwnership::permits( 'conn-a', 'conn-a' ) );
	}

	public function test_refuses_an_order_belonging_to_another_connection(): void {
		// The whole point. Both connections are legitimate; neither may act
		// for the other.
		$this->assertFalse( WebhookOwnership::permits( 'conn-a', 'conn-b' ) );
	}

	public function test_refuses_an_order_this_plugin_never_routed(): void {
		// No recorded owner: paid by another gateway, or created before this
		// plugin was installed. Nothing about a webhook makes it ours.
		$this->assertFalse( WebhookOwnership::permits( 'conn-a', '' ) );
	}

	public function test_refuses_when_the_delivery_names_no_connection(): void {
		$this->assertFalse( WebhookOwnership::permits( '', 'conn-a' ) );
	}

	public function test_two_empty_values_are_not_a_match(): void {
		// The failure this guards against: an unrouted order and a delivery
		// with no connection would compare equal under a naive ===, and the
		// check would silently permit everything it was written to stop.
		$this->assertFalse( WebhookOwnership::permits( '', '' ) );
	}

	/**
	 * @dataProvider nearMisses
	 *
	 * @param string $deliveredTo The connection that signed.
	 * @param string $orderOwner  The connection on the order.
	 */
	public function test_refuses_values_that_merely_look_alike( string $deliveredTo, string $orderOwner ): void {
		$this->assertFalse( WebhookOwnership::permits( $deliveredTo, $orderOwner ) );
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function nearMisses(): array {
		return [
			'a prefix'            => [ 'conn-a', 'conn-ab' ],
			'a suffix'            => [ 'conn-ab', 'conn-a' ],
			'differing case'      => [ 'CONN-A', 'conn-a' ],
			'trailing whitespace' => [ 'conn-a ', 'conn-a' ],
			'leading whitespace'  => [ ' conn-a', 'conn-a' ],
			'a null byte'         => [ "conn-a\0", 'conn-a' ],
		];
	}

	public function test_is_exact_for_realistic_uuids(): void {
		$uuid = '2f22aedd-40cb-4a41-8895-d12d997036a6';
		$near = '2f22aedd-40cb-4a41-8895-d12d997036a7';

		$this->assertTrue( WebhookOwnership::permits( $uuid, $uuid ) );
		$this->assertFalse( WebhookOwnership::permits( $uuid, $near ) );
	}
}
