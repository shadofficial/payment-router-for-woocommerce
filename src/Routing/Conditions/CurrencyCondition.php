<?php
declare( strict_types=1 );

namespace PRWC\Routing\Conditions;

use PRWC\Domain\RoutingContext;
use PRWC\Contracts\ConditionInterface;

/**
 * Matches when the cart is in one of the listed currencies.
 *
 * @internal
 */
final class CurrencyCondition implements ConditionInterface {

	public const ID = 'currency';

	public function id(): string {
		return self::ID;
	}

	public function label(): string {
		return 'Currency';
	}

	/**
	 * @return array<string, mixed>
	 */
	public function valueSchema(): array {
		return [
			'type'   => 'object',
			'fields' => [
				'currencies' => [
					'type'     => 'array',
					'items'    => [
						'type'   => 'string',
						'format' => 'currency-code',
					],
					'required' => true,
					'label'    => 'Currencies',
				],
			],
		];
	}

	public function evaluate( mixed $value, RoutingContext $context ): bool {
		$currencies = ValueBag::from( $value )->upperStrings( 'currencies' );

		// An empty list is an unfinished rule, not a wildcard.
		if ( [] === $currencies ) {
			return false;
		}

		return in_array( $context->currency()->toString(), $currencies, true );
	}
}
