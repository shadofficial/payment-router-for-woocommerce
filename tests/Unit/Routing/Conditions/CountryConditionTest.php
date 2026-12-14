<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit\Routing\Conditions;

use PHPUnit\Framework\TestCase;
use PRWC\Domain\ContextOrigin;
use PRWC\Domain\CountryCode;
use PRWC\Domain\CurrencyCode;
use PRWC\Domain\Money;
use PRWC\Domain\RoutingContext;
use PRWC\Routing\Conditions\CountryCondition;

/**
 * @covers \PRWC\Routing\Conditions\CountryCondition
 * @covers \PRWC\Routing\Conditions\ValueBag
 */
final class CountryConditionTest extends TestCase {

	private CountryCondition $condition;

	protected function setUp(): void {
		parent::setUp();
		$this->condition = new CountryCondition();
	}

	public function test_either_scope_matches_either_address(): void {
		$value = [
			'countries' => [ 'CA' ],
			'scope'     => 'either',
		];

		$this->assertTrue( $this->condition->evaluate( $value, $this->context( 'CA', null ) ) );
		$this->assertTrue( $this->condition->evaluate( $value, $this->context( null, 'CA' ) ) );
		$this->assertFalse( $this->condition->evaluate( $value, $this->context( 'US', 'US' ) ) );
	}

	public function test_billing_scope_ignores_the_shipping_address(): void {
		$value = [
			'countries' => [ 'CA' ],
			'scope'     => 'billing',
		];

		$this->assertTrue( $this->condition->evaluate( $value, $this->context( 'CA', 'US' ) ) );
		$this->assertFalse( $this->condition->evaluate( $value, $this->context( 'US', 'CA' ) ) );
	}

	public function test_shipping_scope_ignores_the_billing_address(): void {
		$value = [
			'countries' => [ 'CA' ],
			'scope'     => 'shipping',
		];

		$this->assertTrue( $this->condition->evaluate( $value, $this->context( 'US', 'CA' ) ) );
		$this->assertFalse( $this->condition->evaluate( $value, $this->context( 'CA', 'US' ) ) );
	}

	/**
	 * Early in checkout most carts have no country yet. Matching then would
	 * route a payment on a guess.
	 */
	public function test_an_unknown_country_does_not_match(): void {
		$this->assertFalse(
			$this->condition->evaluate( [ 'countries' => [ 'CA' ] ], $this->context( null, null ) )
		);
	}

	/**
	 * A stored scope nobody recognises falls back to the documented default
	 * rather than matching nothing, so a typo degrades predictably.
	 */
	public function test_an_unknown_scope_falls_back_to_either(): void {
		$this->assertTrue(
			$this->condition->evaluate(
				[
					'countries' => [ 'CA' ],
					'scope'     => 'nonsense',
				],
				$this->context( null, 'CA' )
			)
		);
	}

	public function test_an_empty_country_list_does_not_match(): void {
		$this->assertFalse(
			$this->condition->evaluate( [ 'countries' => [] ], $this->context( 'CA', 'CA' ) )
		);
	}

	public function test_describes_itself_for_the_rule_builder(): void {
		$schema = $this->condition->valueSchema();

		$this->assertSame( 'country', $this->condition->id() );
		$this->assertSame( [ 'billing', 'shipping', 'either' ], $schema['fields']['scope']['enum'] );
	}

	private function context( ?string $billing, ?string $shipping ): RoutingContext {
		$usd = CurrencyCode::fromString( 'USD' );

		return RoutingContext::create(
			ContextOrigin::Cart,
			$usd,
			Money::ofMinor( 1000, $usd ),
			null === $billing ? null : CountryCode::fromString( $billing ),
			null === $shipping ? null : CountryCode::fromString( $shipping )
		);
	}
}
