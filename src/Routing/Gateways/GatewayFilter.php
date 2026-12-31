<?php
declare( strict_types=1 );

namespace PRWC\Routing\Gateways;

use PRWC\Domain\RoutingContext;
use PRWC\Domain\TraceOutcome;
use PRWC\Routing\RuleEvaluator;

/**
 * Works out which payment methods a cart is offered.
 *
 * @internal
 *
 * Every matching rule applies, top to bottom. A rule that would leave the
 * customer with nothing to pay with is skipped rather than applied: a store
 * whose checkout offers no way to pay loses the sale and tells nobody why,
 * which is a worse outcome than one method the merchant meant to hide. The
 * skip is reported, so the merchant can see it in the simulator and the log.
 */
final class GatewayFilter {

	public function __construct(
		private readonly RuleEvaluator $evaluator
	) {}

	/**
	 * @param list<GatewayRule> $rules     Rules, in order.
	 * @param list<string>      $available Payment method ids on offer before any rule.
	 */
	public function apply( array $rules, RoutingContext $context, array $available ): GatewayFilterResult {
		$visible = array_values( $available );
		$steps   = [];

		foreach ( $rules as $rule ) {
			if ( ! $rule->isEnabled() ) {
				$steps[] = GatewayStep::of( $rule, TraceOutcome::Disabled->value, [], 'rule is switched off' );

				continue;
			}

			$result = $this->evaluator->evaluateConditions( $rule->matchType(), $rule->conditions(), $context );

			if ( ! $result->isMatch() ) {
				$steps[] = GatewayStep::of( $rule, $result->outcome()->value, [], $result->detail() );

				continue;
			}

			$next = GatewayAction::Hide === $rule->action()
				? array_values( array_diff( $visible, $rule->gatewayIds() ) )
				: array_values( array_intersect( $visible, $rule->gatewayIds() ) );

			if ( [] === $next && [] !== $visible ) {
				$steps[] = GatewayStep::of(
					$rule,
					GatewayStep::SKIPPED,
					[],
					'would have left no payment method, so it was not applied'
				);

				continue;
			}

			$steps[] = GatewayStep::of(
				$rule,
				TraceOutcome::Matched->value,
				array_values( array_diff( $visible, $next ) ),
				$result->detail()
			);

			$visible = $next;
		}

		return new GatewayFilterResult( $visible, $steps );
	}
}
