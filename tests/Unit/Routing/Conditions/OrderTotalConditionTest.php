<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit\Routing\Conditions;

use PHPUnit\Framework\TestCase;
use PRWC\Domain\ContextOrigin;
use PRWC\Domain\CurrencyCode;
use PRWC\Domain\Money;
use PRWC\Domain\RoutingContext;
use PRWC\Routing\Conditions\OrderTotalCondition;

/**
 * @covers \PRWC\Routing\Conditions\OrderTotalCondition
 * @covers \PRWC\Routing\Conditions\ValueBag
 */
final class OrderTotalConditionTest extends TestCase {

	private OrderTotalCondition $condition;

	protected function setUp(): void {
		parent::setUp();
		$this->condition = new OrderTotalCondition();
	}

	/**
	 * @dataProvider comparisons
	 */
	public function test_operators( string $operator, string $amount, int $totalMinor, bool $expected ): void {
		$value = [
			'operator' => $operator,
			'currency' => 'USD',
			'amount'   => $amount,
		];

		$this->assertSame( $expected, $this->condition->evaluate( $value, $this->context( $totalMinor ) ) );
	}

	/**
	 * @return array<string, array{string, string, int, bool}>
	 */
	public static function comparisons(): array {
		return [
			'gte above'      => [ 'gte', '100.00', 15000, true ],
			'gte exact'      => [ 'gte', '100.00', 10000, true ],
			'gte below'      => [ 'gte', '100.00', 9999, false ],
			'gt exact'       => [ 'gt', '100.00', 10000, false ],
			'gt above'       => [ 'gt', '100.00', 10001, true ],
			'lte exact'      => [ 'lte', '100.00', 10000, true ],
			'lte above'      => [ 'lte', '100.00', 10001, false ],
			'lt below'       => [ 'lt', '100.00', 9999, true ],
			'lt exact'       => [ 'lt', '100.00', 10000, false ],
			'unknown is gte' => [ 'sideways', '100.00', 15000, true ],
		];
	}

	/**
	 * @dataProvider ranges
	 */
	public function test_between_is_inclusive( int $totalMinor, bool $expected ): void {
		$value = [
			'operator'   => 'between',
			'currency'   => 'USD',
			'amount'     => '50.00',
			'amount_max' => '100.00',
		];

		$this->assertSame( $expected, $this->condition->evaluate( $value, $this->context( $totalMinor ) ) );
	}

	/**
	 * @return array<string, array{int, bool}>
	 */
	public static function ranges(): array {
		return [
			'below'       => [ 4999, false ],
			'lower bound' => [ 5000, true ],
			'middle'      => [ 7500, true ],
			'upper bound' => [ 10000, true ],
			'above'       => [ 10001, false ],
		];
	}

	public function test_between_without_an_upper_bound_does_not_match(): void {
		$value = [
			'operator' => 'between',
			'currency' => 'USD',
			'amount'   => '50.00',
		];

		$this->assertFalse( $this->condition->evaluate( $value, $this->context( 7500 ) ) );
	}

	/**
	 * Silently swapping a reversed range would hide the mistake; matching
	 * nothing surfaces it in the trace.
	 */
	public function test_a_reversed_range_does_not_match(): void {
		$value = [
			'operator'   => 'between',
			'currency'   => 'USD',
			'amount'     => '100.00',
			'amount_max' => '50.00',
		];

		$this->assertFalse( $this->condition->evaluate( $value, $this->context( 7500 ) ) );
	}

	/**
	 * Converting would need a rate, and a rate makes the engine
	 * non-deterministic. A store routing on amount in two currencies writes
	 * one rule per currency.
	 */
	public function test_a_different_currency_never_matches(): void {
		$value = [
			'operator' => 'gte',
			'currency' => 'EUR',
			'amount'   => '1.00',
		];

		$this->assertFalse( $this->condition->evaluate( $value, $this->context( 100000 ) ) );
	}

	/**
	 * @dataProvider unusableValues
	 */
	public function test_unusable_values_do_not_match( mixed $value ): void {
		$this->assertFalse( $this->condition->evaluate( $value, $this->context( 10000 ) ) );
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public static function unusableValues(): array {
		return [
			'null'               => [ null ],
			'empty'              => [ [] ],
			'no amount'          => [
				[
					'operator' => 'gte',
					'currency' => 'USD',
				],
			],
			'no currency'        => [
				[
					'operator' => 'gte',
					'amount'   => '10.00',
				],
			],
			'bad currency'       => [
				[
					'operator' => 'gte',
					'currency' => 'DOLLARS',
					'amount'   => '10.00',
				],
			],
			'bad amount'         => [
				[
					'operator' => 'gte',
					'currency' => 'USD',
					'amount'   => 'ten',
				],
			],
			'too precise amount' => [
				[
					'operator' => 'gte',
					'currency' => 'USD',
					'amount'   => '10.001',
				],
			],
		];
	}

	/**
	 * Amounts arrive from JSON, where a round number is an int rather than a
	 * string, and a rule saved from the builder must still work.
	 */
	public function test_an_integer_amount_is_accepted(): void {
		$value = [
			'operator' => 'gte',
			'currency' => 'USD',
			'amount'   => 100,
		];

		$this->assertTrue( $this->condition->evaluate( $value, $this->context( 10000 ) ) );
	}

	public function test_describes_itself_for_the_rule_builder(): void {
		$schema = $this->condition->valueSchema();

		$this->assertSame( 'order_total', $this->condition->id() );
		$this->assertSame( [ 'gt', 'gte', 'lt', 'lte', 'between' ], $schema['fields']['operator']['enum'] );
	}

	private function context( int $minor ): RoutingContext {
		$usd = CurrencyCode::fromString( 'USD' );

		return RoutingContext::create( ContextOrigin::Cart, $usd, Money::ofMinor( $minor, $usd ) );
	}
}
