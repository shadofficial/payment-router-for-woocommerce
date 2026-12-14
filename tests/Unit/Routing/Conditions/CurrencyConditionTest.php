<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit\Routing\Conditions;

use PHPUnit\Framework\TestCase;
use PRWC\Domain\ContextOrigin;
use PRWC\Domain\CurrencyCode;
use PRWC\Domain\Money;
use PRWC\Domain\RoutingContext;
use PRWC\Routing\Conditions\CurrencyCondition;

/**
 * @covers \PRWC\Routing\Conditions\CurrencyCondition
 * @covers \PRWC\Routing\Conditions\ValueBag
 */
final class CurrencyConditionTest extends TestCase {

	private CurrencyCondition $condition;

	protected function setUp(): void {
		parent::setUp();
		$this->condition = new CurrencyCondition();
	}

	public function test_matches_a_listed_currency(): void {
		$this->assertTrue(
			$this->condition->evaluate( [ 'currencies' => [ 'USD', 'EUR' ] ], $this->context( 'USD' ) )
		);
	}

	public function test_does_not_match_an_unlisted_currency(): void {
		$this->assertFalse(
			$this->condition->evaluate( [ 'currencies' => [ 'EUR' ] ], $this->context( 'USD' ) )
		);
	}

	/**
	 * A rule written as "us" must still match a context reporting "USD".
	 */
	public function test_stored_codes_are_case_insensitive(): void {
		$this->assertTrue(
			$this->condition->evaluate( [ 'currencies' => [ 'usd' ] ], $this->context( 'USD' ) )
		);
	}

	/**
	 * An empty list is an unfinished rule, not "any currency". Treating it as a
	 * wildcard would make a half-saved rule capture every cart.
	 *
	 * @dataProvider uselessValues
	 */
	public function test_unusable_values_do_not_match( mixed $value ): void {
		$this->assertFalse( $this->condition->evaluate( $value, $this->context( 'USD' ) ) );
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public static function uselessValues(): array {
		return [
			'empty list'    => [ [ 'currencies' => [] ] ],
			'missing key'   => [ [] ],
			'null'          => [ null ],
			'string'        => [ 'USD' ],
			'wrong key'     => [ [ 'currency' => [ 'USD' ] ] ],
			'nested arrays' => [ [ 'currencies' => [ [ 'USD' ] ] ] ],
		];
	}

	public function test_describes_itself_for_the_rule_builder(): void {
		$schema = $this->condition->valueSchema();

		$this->assertSame( 'currency', $this->condition->id() );
		$this->assertSame( 'Currency', $this->condition->label() );
		$this->assertArrayHasKey( 'currencies', $schema['fields'] );
	}

	private function context( string $currency ): RoutingContext {
		$code = CurrencyCode::fromString( $currency );

		return RoutingContext::create( ContextOrigin::Cart, $code, Money::ofMinor( 1000, $code ) );
	}
}
