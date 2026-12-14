<?php
declare( strict_types=1 );

namespace PRWC\Routing;

use PRWC\Domain\Connection;
use PRWC\Domain\Reason;
use PRWC\Domain\RoutingContext;
use PRWC\Domain\RoutingDecision;
use PRWC\Domain\RoutingTrace;
use PRWC\Domain\Rule;
use PRWC\Domain\TraceEntry;
use PRWC\Domain\TraceOutcome;

/**
 * Chooses the connection a payment should go to.
 *
 * @internal
 *
 * A pure function of its arguments: same rules, same connections, same
 * context, same decision, every time, with no I/O and no clock. That is what
 * lets the Phase 3 simulator promise a merchant that what it shows is what
 * checkout will do.
 *
 * Order of resolution:
 *
 *   1. Enabled rules, by ascending position, first match wins.
 *   2. A matching rule whose connection cannot serve the cart is skipped, and
 *      evaluation continues -- a misconfigured rule must not shadow the
 *      correct one below it.
 *   3. Failing all rules, the default connection, if one is usable.
 *   4. Failing that, no route: checkout hides the payment method.
 */
final class RoutingEngine {

	public function __construct(
		private readonly RuleEvaluator $evaluator
	) {}

	/**
	 * @param list<Rule>       $rules       Rules in any order; sorted here.
	 * @param list<Connection> $connections Every configured connection.
	 */
	public function decide( RoutingContext $context, array $rules, array $connections ): RoutingDecision {
		$hash    = $context->hash();
		$byUuid  = $this->indexByUuid( $connections );
		$trace   = RoutingTrace::empty();
		$blocked = false;

		foreach ( $this->sorted( $rules ) as $rule ) {
			$result = $this->evaluator->evaluate( $rule, $context );

			if ( ! $result->isMatch() ) {
				$trace = $trace->with( TraceEntry::forRule( $rule, $result->outcome(), $result->detail() ) );
				continue;
			}

			$connection = $byUuid[ $rule->connectionUuid() ] ?? null;

			if ( null === $connection ) {
				$blocked = true;
				$trace   = $trace->with(
					TraceEntry::forRule(
						$rule,
						TraceOutcome::ConnectionUnusable,
						sprintf( 'connection "%s" does not exist', $rule->connectionUuid() )
					)
				);
				continue;
			}

			if ( ! $connection->canServe( $context ) ) {
				$blocked = true;
				$trace   = $trace->with(
					TraceEntry::forRule(
						$rule,
						TraceOutcome::ConnectionUnusable,
						sprintf( 'connection "%s" cannot serve this cart', $connection->label() )
					)
				);
				continue;
			}

			$trace = $trace->with( TraceEntry::forRule( $rule, TraceOutcome::Matched, $result->detail() ) );

			return RoutingDecision::routedByRule( $connection->uuid(), $rule->uuid(), $trace, $hash );
		}

		return $this->fallBack( $context, $connections, $trace, $hash, $blocked );
	}

	/**
	 * @param list<Connection> $connections Every configured connection.
	 * @param bool             $blocked     Whether a rule matched but could not be used.
	 */
	private function fallBack(
		RoutingContext $context,
		array $connections,
		RoutingTrace $trace,
		string $hash,
		bool $blocked
	): RoutingDecision {
		$default = $this->defaultConnection( $connections );

		if ( null === $default ) {
			$trace = $trace->with(
				TraceEntry::forDefault( TraceOutcome::NotMatched, 'no default connection is configured' )
			);

			return RoutingDecision::unrouted(
				$blocked ? Reason::NoEligibleConnection : Reason::NoRuleMatched,
				$trace,
				$hash
			);
		}

		if ( ! $default->canServe( $context ) ) {
			$trace = $trace->with(
				TraceEntry::forDefault(
					TraceOutcome::ConnectionUnusable,
					sprintf( 'default connection "%s" cannot serve this cart', $default->label() )
				)
			);

			return RoutingDecision::unrouted( Reason::NoEligibleConnection, $trace, $hash );
		}

		$trace = $trace->with(
			TraceEntry::forDefault( TraceOutcome::Matched, sprintf( 'used "%s"', $default->label() ) )
		);

		return RoutingDecision::routedByDefault( $default->uuid(), $trace, $hash );
	}

	/**
	 * @param list<Connection> $connections Every configured connection.
	 */
	private function defaultConnection( array $connections ): ?Connection {
		foreach ( $connections as $connection ) {
			if ( $connection->isDefault() ) {
				return $connection;
			}
		}

		return null;
	}

	/**
	 * Ascending position, with the uuid as tiebreak.
	 *
	 * The tiebreak is not cosmetic: two rules sharing a position would
	 * otherwise resolve by whatever order the database happened to return, so
	 * the same store could route the same cart two different ways.
	 *
	 * @param list<Rule> $rules Rules in any order.
	 *
	 * @return list<Rule>
	 */
	private function sorted( array $rules ): array {
		$sorted = $rules;

		usort(
			$sorted,
			static function ( Rule $left, Rule $right ): int {
				return [ $left->position(), $left->uuid() ] <=> [ $right->position(), $right->uuid() ];
			}
		);

		return $sorted;
	}

	/**
	 * @param list<Connection> $connections Every configured connection.
	 *
	 * @return array<string, Connection>
	 */
	private function indexByUuid( array $connections ): array {
		$indexed = [];

		foreach ( $connections as $connection ) {
			$indexed[ $connection->uuid() ] = $connection;
		}

		return $indexed;
	}
}
