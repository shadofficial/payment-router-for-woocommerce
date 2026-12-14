<?php
declare( strict_types=1 );

namespace PRWC\Routing\Conditions;

use PRWC\Domain\RoutingContext;
use PRWC\Contracts\ConditionInterface;

/**
 * Matches on the product categories in the cart.
 *
 * @internal
 *
 * Term ids rather than slugs: a merchant renaming a category must not silently
 * detach every rule that referenced it, and ids are what the category picker
 * in the rule builder will hand back.
 */
final class ProductCategoryCondition implements ConditionInterface {

	public const ID = 'product_category';

	private const MODES = [ 'any', 'all', 'none' ];

	public function id(): string {
		return self::ID;
	}

	public function label(): string {
		return 'Product category';
	}

	/**
	 * @return array<string, mixed>
	 */
	public function valueSchema(): array {
		return [
			'type'   => 'object',
			'fields' => [
				'ids'  => [
					'type'     => 'array',
					'items'    => [
						'type'   => 'integer',
						'format' => 'product-category-id',
					],
					'required' => true,
					'label'    => 'Categories',
				],
				'mode' => [
					'type'    => 'string',
					'enum'    => self::MODES,
					'default' => 'any',
					'label'   => 'Match',
				],
			],
		];
	}

	public function evaluate( mixed $value, RoutingContext $context ): bool {
		$bag = ValueBag::from( $value );
		$ids = $bag->positiveInts( 'ids' );

		if ( [] === $ids ) {
			return false;
		}

		$present = $context->productCategoryIds();
		$matched = array_values( array_intersect( $ids, $present ) );

		return match ( $bag->enum( 'mode', self::MODES, 'any' ) ) {
			'all'   => count( $matched ) === count( $ids ),
			// An empty cart contains none of the listed categories, which is
			// literally true, so "none" matches it. Pair with another condition
			// if that is not wanted.
			'none'  => [] === $matched,
			default => [] !== $matched,
		};
	}
}
