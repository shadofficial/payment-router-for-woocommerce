<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit\Routing\Conditions;

use PHPUnit\Framework\TestCase;
use PRWC\Domain\ContextOrigin;
use PRWC\Domain\CurrencyCode;
use PRWC\Domain\Money;
use PRWC\Domain\RoutingContext;
use PRWC\Routing\Conditions\ProductCategoryCondition;

/**
 * @covers \PRWC\Routing\Conditions\ProductCategoryCondition
 * @covers \PRWC\Routing\Conditions\ValueBag
 */
final class ProductCategoryConditionTest extends TestCase {

	private ProductCategoryCondition $condition;

	protected function setUp(): void {
		parent::setUp();
		$this->condition = new ProductCategoryCondition();
	}

	public function test_any_matches_on_one_overlap(): void {
		$value = [
			'ids'  => [ 7, 9 ],
			'mode' => 'any',
		];

		$this->assertTrue( $this->condition->evaluate( $value, $this->context( [ 9, 12 ] ) ) );
		$this->assertFalse( $this->condition->evaluate( $value, $this->context( [ 12 ] ) ) );
	}

	public function test_all_requires_every_listed_category(): void {
		$value = [
			'ids'  => [ 7, 9 ],
			'mode' => 'all',
		];

		$this->assertTrue( $this->condition->evaluate( $value, $this->context( [ 7, 9, 12 ] ) ) );
		$this->assertFalse( $this->condition->evaluate( $value, $this->context( [ 7 ] ) ) );
	}

	public function test_none_excludes(): void {
		$value = [
			'ids'  => [ 7 ],
			'mode' => 'none',
		];

		$this->assertTrue( $this->condition->evaluate( $value, $this->context( [ 12 ] ) ) );
		$this->assertFalse( $this->condition->evaluate( $value, $this->context( [ 7, 12 ] ) ) );
	}

	/**
	 * Documented behaviour: an empty cart genuinely contains none of the listed
	 * categories, so "none" matches it.
	 */
	public function test_none_matches_an_empty_cart(): void {
		$this->assertTrue(
			$this->condition->evaluate(
				[
					'ids'  => [ 7 ],
					'mode' => 'none',
				],
				$this->context( [] )
			)
		);
	}

	public function test_default_mode_is_any(): void {
		$this->assertTrue( $this->condition->evaluate( [ 'ids' => [ 9 ] ], $this->context( [ 9 ] ) ) );
	}

	/**
	 * Term ids arrive from JSON as strings often enough that rejecting them
	 * would break the rule builder.
	 */
	public function test_numeric_string_ids_are_accepted(): void {
		$this->assertTrue(
			$this->condition->evaluate( [ 'ids' => [ '9' ] ], $this->context( [ 9 ] ) )
		);
	}

	/**
	 * @dataProvider unusableValues
	 */
	public function test_unusable_values_do_not_match( mixed $value ): void {
		$this->assertFalse( $this->condition->evaluate( $value, $this->context( [ 7 ] ) ) );
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public static function unusableValues(): array {
		return [
			'null'            => [ null ],
			'empty'           => [ [] ],
			'empty ids'       => [ [ 'ids' => [] ] ],
			'zero id'         => [ [ 'ids' => [ 0 ] ] ],
			'negative id'     => [ [ 'ids' => [ -7 ] ] ],
			'non numeric ids' => [ [ 'ids' => [ 'shoes' ] ] ],
		];
	}

	public function test_describes_itself_for_the_rule_builder(): void {
		$schema = $this->condition->valueSchema();

		$this->assertSame( 'product_category', $this->condition->id() );
		$this->assertSame( [ 'any', 'all', 'none' ], $schema['fields']['mode']['enum'] );
	}

	/**
	 * @param list<int> $categories Category term ids in the cart.
	 */
	private function context( array $categories ): RoutingContext {
		$usd = CurrencyCode::fromString( 'USD' );

		return RoutingContext::create(
			ContextOrigin::Cart,
			$usd,
			Money::ofMinor( 1000, $usd ),
			null,
			null,
			$categories
		);
	}
}
