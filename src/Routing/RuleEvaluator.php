<?php
declare( strict_types=1 );

namespace PRWC\Routing;

use Throwable;
use PRWC\Contracts\ConditionRegistryInterface;
use PRWC\Domain\ConditionAssignment;
use PRWC\Domain\MatchType;
use PRWC\Domain\RoutingContext;
use PRWC\Domain\Rule;

/**
 * Decides whether one rule holds for one context.
 *
 * @internal
 *
 * Fail-closed throughout. Every uncertain outcome -- an unknown condition id, a
 * stored value the condition rejects, a condition that throws -- resolves to
 * "did not match" rather than to an exception or a match. The alternative is a
 * payment routed to an account chosen by accident.
 */
final class RuleEvaluator {

	public function __construct(
		private readonly ConditionRegistryInterface $registry
	) {}

	public function evaluate( Rule $rule, RoutingContext $context ): EvaluationResult {
		if ( ! $rule->isEnabled() ) {
			return EvaluationResult::disabled();
		}

		return $this->evaluateConditions( $rule->matchType(), $rule->conditions(), $context );
	}

	/**
	 * Whether a set of conditions holds, for anything built from them: an
	 * account rule, or a rule about which payment methods to offer.
	 *
	 * @param list<ConditionAssignment> $conditions Configured conditions.
	 */
	public function evaluateConditions( MatchType $matchType, array $conditions, RoutingContext $context ): EvaluationResult {
		// A rule with no conditions is almost certainly half-configured. Treating
		// it as "matches everything" would make it a catch-all that silently
		// captures all traffic the moment it is saved.
		if ( [] === $conditions ) {
			return EvaluationResult::notMatched( 'rule has no conditions' );
		}

		return MatchType::All === $matchType
			? $this->evaluateAll( $conditions, $context )
			: $this->evaluateAny( $conditions, $context );
	}

	/**
	 * @param list<ConditionAssignment> $conditions Configured conditions.
	 */
	private function evaluateAll( array $conditions, RoutingContext $context ): EvaluationResult {
		foreach ( $conditions as $assignment ) {
			$outcome = $this->evaluateOne( $assignment, $context );

			if ( null === $outcome ) {
				return EvaluationResult::unevaluatable(
					sprintf( 'condition "%s" could not be evaluated', $assignment->conditionId() )
				);
			}

			if ( false === $outcome ) {
				return EvaluationResult::notMatched(
					sprintf( 'condition "%s" did not hold', $assignment->conditionId() )
				);
			}
		}

		return EvaluationResult::matched();
	}

	/**
	 * @param list<ConditionAssignment> $conditions Configured conditions.
	 */
	private function evaluateAny( array $conditions, RoutingContext $context ): EvaluationResult {
		$unevaluatable = [];

		foreach ( $conditions as $assignment ) {
			$outcome = $this->evaluateOne( $assignment, $context );

			if ( true === $outcome ) {
				return EvaluationResult::matched(
					sprintf( 'condition "%s" held', $assignment->conditionId() )
				);
			}

			if ( null === $outcome ) {
				$unevaluatable[] = $assignment->conditionId();
			}
		}

		// Nothing matched. Say so precisely: "none of these held" and "some of
		// these are broken" call for different fixes.
		if ( [] !== $unevaluatable ) {
			return EvaluationResult::unevaluatable(
				sprintf( 'no condition held; could not evaluate: %s', implode( ', ', $unevaluatable ) )
			);
		}

		return EvaluationResult::notMatched( 'no condition held' );
	}

	/**
	 * @return bool|null True or false, or null when the condition could not run.
	 */
	private function evaluateOne( ConditionAssignment $assignment, RoutingContext $context ): ?bool {
		$condition = $this->registry->get( $assignment->conditionId() );

		if ( null === $condition ) {
			return null;
		}

		try {
			return $condition->evaluate( $assignment->value(), $context );
		} catch ( Throwable $error ) {
			// An add-on condition throwing must not take checkout down with it.
			// Swallowed deliberately, and surfaced as an Unevaluatable trace
			// entry rather than silently -- see RoutingEngine's trace.
			unset( $error );

			return null;
		}
	}
}
