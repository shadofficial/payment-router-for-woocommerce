<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit\Platform;

use PHPUnit\Framework\TestCase;
use PRWC\Platform\WordPress\Checkout\GatewaySettings;

/**
 * The gateway settings that reach the storefront.
 *
 * Each one is handed to the payment form or decides whether a third-party
 * script loads, so anything other than a known value has to fall back to the
 * safe default rather than pass through.
 *
 * @covers \PRWC\Platform\WordPress\Checkout\GatewaySettings
 */
final class GatewaySettingsTest extends TestCase {

	public function test_layout_defaults_to_tabs(): void {
		$this->assertSame( GatewaySettings::LAYOUT_TABS, ( new GatewaySettings( [] ) )->layout() );
	}

	public function test_layout_accepts_the_list(): void {
		$settings = new GatewaySettings( [ 'payment_layout' => 'accordion' ] );

		$this->assertSame( GatewaySettings::LAYOUT_ACCORDION, $settings->layout() );
	}

	public function test_an_unknown_layout_falls_back_to_tabs(): void {
		$settings = new GatewaySettings( [ 'payment_layout' => '"><script>' ] );

		$this->assertSame( GatewaySettings::LAYOUT_TABS, $settings->layout() );
	}

	public function test_pay_later_messages_are_off_until_turned_on(): void {
		$settings = new GatewaySettings( [] );

		$this->assertFalse( $settings->showsPayLater( GatewaySettings::PAY_LATER_PRODUCT ) );
		$this->assertFalse( $settings->showsPayLater( GatewaySettings::PAY_LATER_CART ) );
	}

	public function test_pay_later_messages_follow_each_location(): void {
		$settings = new GatewaySettings(
			[
				'pay_later_product' => 'yes',
				'pay_later_cart'    => 'no',
			]
		);

		$this->assertTrue( $settings->showsPayLater( GatewaySettings::PAY_LATER_PRODUCT ) );
		$this->assertFalse( $settings->showsPayLater( GatewaySettings::PAY_LATER_CART ) );
	}

	public function test_an_unknown_location_shows_nothing(): void {
		$settings = new GatewaySettings( [ 'pay_later_checkout' => 'yes' ] );

		$this->assertFalse( $settings->showsPayLater( 'checkout' ) );
	}

	public function test_enabled_unless_turned_off(): void {
		$this->assertTrue( ( new GatewaySettings( [] ) )->enabled() );
		$this->assertFalse( ( new GatewaySettings( [ 'enabled' => 'no' ] ) )->enabled() );
	}
}
