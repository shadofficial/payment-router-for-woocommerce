<?php
declare( strict_types=1 );

namespace PRWC\Routing\Conditions;

use PRWC\Domain\CountryCode;
use PRWC\Domain\RoutingContext;
use PRWC\Contracts\ConditionInterface;

/**
 * Matches on the customer's country.
 *
 * @internal
 *
 * One condition rather than separate billing and shipping ones, because the
 * interesting question is almost always "where is this customer" and a store
 * that asks it twice gets two rules that can contradict each other.
 *
 * A cart whose country is not known yet does not match. Early in checkout that
 * is most carts, which is exactly why the payment method stays hidden until
 * there is enough information to route honestly.
 */
final class CountryCondition implements ConditionInterface {

	public const ID = 'country';

	private const SCOPES = [ 'billing', 'shipping', 'either' ];

	public function id(): string {
		return self::ID;
	}

	public function label(): string {
		return 'Country';
	}

	/**
	 * @return array<string, mixed>
	 */
	public function valueSchema(): array {
		return [
			'type'   => 'object',
			'fields' => [
				'countries' => [
					'type'     => 'array',
					'items'    => [
						'type'   => 'string',
						'format' => 'country-code',
					],
					'required' => true,
					'label'    => 'Countries',
				],
				'scope'     => [
					'type'    => 'string',
					'enum'    => self::SCOPES,
					'default' => 'either',
					'label'   => 'Address to test',
				],
			],
		];
	}

	public function evaluate( mixed $value, RoutingContext $context ): bool {
		$bag       = ValueBag::from( $value );
		$countries = $bag->upperStrings( 'countries' );

		if ( [] === $countries ) {
			return false;
		}

		$scope = $bag->enum( 'scope', self::SCOPES, 'either' );

		foreach ( $this->candidates( $context, $scope ) as $country ) {
			if ( in_array( $country->toString(), $countries, true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param string $scope One of self::SCOPES.
	 *
	 * @return list<CountryCode>
	 */
	private function candidates( RoutingContext $context, string $scope ): array {
		$billing  = $context->billingCountry();
		$shipping = $context->shippingCountry();

		$candidates = match ( $scope ) {
			'billing'  => [ $billing ],
			'shipping' => [ $shipping ],
			default    => [ $billing, $shipping ],
		};

		return array_values( array_filter( $candidates, static fn ( ?CountryCode $c ): bool => null !== $c ) );
	}
}
