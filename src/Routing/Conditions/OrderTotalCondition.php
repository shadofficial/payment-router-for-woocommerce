<?php
declare( strict_types=1 );

namespace PRWC\Routing\Conditions;

use PRWC\Domain\CurrencyCode;
use PRWC\Domain\InvalidValueException;
use PRWC\Domain\Money;
use PRWC\Domain\RoutingContext;
use PRWC\Contracts\ConditionInterface;

/**
 * Matches on the cart total.
 *
 * @internal
 *
 * The stored threshold carries its own currency, and a cart in a different
 * currency does not match. Comparing 100 USD against a 100 EUR threshold would
 * require a conversion rate, and a routing engine that invents one will route
 * differently depending on when it ran. A store that routes on amount in more
 * than one currency writes one rule per currency.
 */
final class OrderTotalCondition implements ConditionInterface {

	public const ID = 'order_total';

	private const OPERATORS = [ 'gt', 'gte', 'lt', 'lte', 'between' ];

	public function id(): string {
		return self::ID;
	}

	public function label(): string {
		return 'Order total';
	}

	/**
	 * @return array<string, mixed>
	 */
	public function valueSchema(): array {
		return [
			'type'   => 'object',
			'fields' => [
				'operator'   => [
					'type'     => 'string',
					'enum'     => self::OPERATORS,
					'default'  => 'gte',
					'required' => true,
					'label'    => 'Comparison',
				],
				'currency'   => [
					'type'     => 'string',
					'format'   => 'currency-code',
					'required' => true,
					'label'    => 'Currency',
				],
				'amount'     => [
					'type'     => 'string',
					'format'   => 'decimal',
					'required' => true,
					'label'    => 'Amount',
				],
				'amount_max' => [
					'type'      => 'string',
					'format'    => 'decimal',
					'label'     => 'Upper amount',
					'required'  => false,
					'appliesTo' => [ 'operator' => 'between' ],
				],
			],
		];
	}

	public function evaluate( mixed $value, RoutingContext $context ): bool {
		$bag      = ValueBag::from( $value );
		$currency = $bag->string( 'currency' );
		$amount   = $bag->decimalString( 'amount' );

		if ( null === $currency || null === $amount ) {
			return false;
		}

		try {
			$code = CurrencyCode::fromString( $currency );

			if ( ! $code->equals( $context->currency() ) ) {
				return false;
			}

			$threshold = Money::fromDecimalString( $amount, $code );
			$operator  = $bag->enum( 'operator', self::OPERATORS, 'gte' );

			if ( 'between' === $operator ) {
				return $this->isBetween( $context->total(), $threshold, $bag->decimalString( 'amount_max' ), $code );
			}

			return $this->compare( $context->total(), $threshold, $operator );
		} catch ( InvalidValueException $error ) {
			// A stored amount the currency cannot represent, or a malformed
			// code. Unfixable at evaluation time, so it does not match.
			unset( $error );

			return false;
		}
	}

	/**
	 * @param string $operator One of self::OPERATORS, excluding "between".
	 */
	private function compare( Money $total, Money $threshold, string $operator ): bool {
		return match ( $operator ) {
			'gt'    => $total->isGreaterThan( $threshold ),
			'lt'    => $total->isLessThan( $threshold ),
			'lte'   => $total->isLessThanOrEqualTo( $threshold ),
			default => $total->isGreaterThanOrEqualTo( $threshold ),
		};
	}

	/**
	 * Inclusive on both ends, which is what a merchant typing "50 to 100" means.
	 *
	 * @param string|null $maximum Upper bound as stored.
	 *
	 * @throws InvalidValueException When the upper bound cannot be parsed.
	 */
	private function isBetween( Money $total, Money $lower, ?string $maximum, CurrencyCode $code ): bool {
		if ( null === $maximum ) {
			return false;
		}

		$upper = Money::fromDecimalString( $maximum, $code );

		// A reversed range is a configuration mistake. Silently swapping the
		// bounds would hide it; matching nothing surfaces it in the trace.
		if ( $upper->isLessThan( $lower ) ) {
			return false;
		}

		return $total->isGreaterThanOrEqualTo( $lower ) && $total->isLessThanOrEqualTo( $upper );
	}
}
