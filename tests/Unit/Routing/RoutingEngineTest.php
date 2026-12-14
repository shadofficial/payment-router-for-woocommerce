<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit\Routing;

use PHPUnit\Framework\TestCase;
use PRWC\Domain\ConditionAssignment;
use PRWC\Domain\Connection;
use PRWC\Domain\ContextOrigin;
use PRWC\Domain\CountryCode;
use PRWC\Domain\CurrencyCode;
use PRWC\Domain\MatchType;
use PRWC\Domain\Money;
use PRWC\Domain\Reason;
use PRWC\Domain\RoutingContext;
use PRWC\Domain\RoutingDecision;
use PRWC\Domain\Rule;
use PRWC\Domain\TraceOutcome;
use PRWC\Routing\ConditionRegistry;
use PRWC\Routing\RoutingEngine;
use PRWC\Routing\RuleEvaluator;

/**
 * @covers \PRWC\Routing\RoutingEngine
 * @covers \PRWC\Domain\TraceEntry
 */
final class RoutingEngineTest extends TestCase {

	public function test_the_first_matching_rule_wins(): void {
		$decision = $this->decide(
			[
				$this->rule( 'r2', 10, 'c2', 'stub_yes' ),
				$this->rule( 'r1', 5, 'c1', 'stub_yes' ),
			],
			[ $this->connection( 'c1' ), $this->connection( 'c2' ) ]
		);

		$this->assertSame( 'c1', $decision->connectionUuid() );
		$this->assertSame( 'r1', $decision->ruleUuid() );
		$this->assertSame( Reason::RuleMatched, $decision->reason() );
	}

	/**
	 * Two rules sharing a position would otherwise resolve by whatever order
	 * the database returned, so the same store could route the same cart two
	 * different ways on two requests.
	 */
	public function test_equal_positions_break_the_tie_deterministically(): void {
		$connections = [ $this->connection( 'c1' ), $this->connection( 'c2' ) ];

		$oneOrder = $this->decide(
			[ $this->rule( 'bbb', 0, 'c2', 'stub_yes' ), $this->rule( 'aaa', 0, 'c1', 'stub_yes' ) ],
			$connections
		);

		$otherOrder = $this->decide(
			[ $this->rule( 'aaa', 0, 'c1', 'stub_yes' ), $this->rule( 'bbb', 0, 'c2', 'stub_yes' ) ],
			$connections
		);

		$this->assertSame( 'aaa', $oneOrder->ruleUuid() );
		$this->assertSame( $oneOrder->ruleUuid(), $otherOrder->ruleUuid() );
	}

	public function test_disabled_rules_are_skipped(): void {
		$decision = $this->decide(
			[
				$this->rule( 'r1', 0, 'c1', 'stub_yes', false ),
				$this->rule( 'r2', 1, 'c2', 'stub_yes' ),
			],
			[ $this->connection( 'c1' ), $this->connection( 'c2' ) ]
		);

		$this->assertSame( 'r2', $decision->ruleUuid() );
	}

	/**
	 * A rule pointing at a deleted connection must not shadow the correct rule
	 * below it -- otherwise deleting one connection silently breaks routing for
	 * carts that a later rule would have handled.
	 */
	public function test_a_rule_pointing_at_a_missing_connection_is_skipped(): void {
		$decision = $this->decide(
			[
				$this->rule( 'r1', 0, 'gone', 'stub_yes' ),
				$this->rule( 'r2', 1, 'c2', 'stub_yes' ),
			],
			[ $this->connection( 'c2' ) ]
		);

		$this->assertSame( 'c2', $decision->connectionUuid() );
		$this->assertSame( 'r2', $decision->ruleUuid() );
	}

	public function test_a_rule_pointing_at_an_unusable_connection_is_skipped(): void {
		$euroOnly = Connection::create(
			'c1',
			'stripe',
			'Euro only',
			true,
			false,
			[ CurrencyCode::fromString( 'EUR' ) ]
		);

		$decision = $this->decide(
			[
				$this->rule( 'r1', 0, 'c1', 'stub_yes' ),
				$this->rule( 'r2', 1, 'c2', 'stub_yes' ),
			],
			[ $euroOnly, $this->connection( 'c2' ) ]
		);

		$this->assertSame( 'c2', $decision->connectionUuid() );
	}

	public function test_falls_back_to_the_default_connection(): void {
		$decision = $this->decide(
			[ $this->rule( 'r1', 0, 'c1', 'stub_no' ) ],
			[ $this->connection( 'c1' ), $this->connection( 'c2', true ) ]
		);

		$this->assertTrue( $decision->isRouted() );
		$this->assertSame( 'c2', $decision->connectionUuid() );
		$this->assertNull( $decision->ruleUuid() );
		$this->assertSame( Reason::DefaultConnection, $decision->reason() );
	}

	public function test_no_match_and_no_default_routes_nowhere(): void {
		$decision = $this->decide(
			[ $this->rule( 'r1', 0, 'c1', 'stub_no' ) ],
			[ $this->connection( 'c1' ) ]
		);

		$this->assertFalse( $decision->isRouted() );
		$this->assertNull( $decision->connectionUuid() );
		$this->assertSame( Reason::NoRuleMatched, $decision->reason() );
	}

	public function test_no_rules_at_all_routes_nowhere(): void {
		$decision = $this->decide( [], [ $this->connection( 'c1' ) ] );

		$this->assertSame( Reason::NoRuleMatched, $decision->reason() );
	}

	/**
	 * Distinguishes "your rules do not cover this cart" from "your rules cover
	 * it but the account cannot take it" -- different problems, different fixes.
	 */
	public function test_a_matched_but_unusable_connection_reports_ineligibility(): void {
		$decision = $this->decide(
			[ $this->rule( 'r1', 0, 'gone', 'stub_yes' ) ],
			[ $this->connection( 'c1' ) ]
		);

		$this->assertSame( Reason::NoEligibleConnection, $decision->reason() );
	}

	public function test_an_unusable_default_reports_ineligibility(): void {
		$euroDefault = Connection::create(
			'c1',
			'stripe',
			'Euro default',
			true,
			true,
			[ CurrencyCode::fromString( 'EUR' ) ]
		);

		$decision = $this->decide( [], [ $euroDefault ] );

		$this->assertFalse( $decision->isRouted() );
		$this->assertSame( Reason::NoEligibleConnection, $decision->reason() );
	}

	public function test_a_disabled_default_is_not_used(): void {
		$decision = $this->decide(
			[],
			[ Connection::create( 'c1', 'stripe', 'Off', false, true ) ]
		);

		$this->assertFalse( $decision->isRouted() );
	}

	/**
	 * "Why did this order go to the wrong account?" is the entire support
	 * burden of a routing plugin, and it is unanswerable from a bare decision.
	 */
	public function test_the_trace_records_every_rule_considered(): void {
		$decision = $this->decide(
			[
				$this->rule( 'r1', 0, 'c1', 'stub_no' ),
				$this->rule( 'r2', 1, 'c1', 'stub_boom' ),
				$this->rule( 'r3', 2, 'c1', 'stub_yes' ),
			],
			[ $this->connection( 'c1' ) ]
		);

		$outcomes = array_map(
			static fn ( array $entry ): string => (string) $entry['outcome'],
			$decision->trace()->toArray()
		);

		$this->assertSame(
			[
				TraceOutcome::NotMatched->value,
				TraceOutcome::Unevaluatable->value,
				TraceOutcome::Matched->value,
			],
			$outcomes
		);
	}

	public function test_the_trace_explains_why_a_connection_was_unusable(): void {
		$decision = $this->decide(
			[ $this->rule( 'r1', 0, 'gone', 'stub_yes' ) ],
			[ $this->connection( 'c1' ) ]
		);

		$entries = $decision->trace()->entries();

		$this->assertSame( TraceOutcome::ConnectionUnusable, $entries[0]->outcome() );
		$this->assertStringContainsString( 'does not exist', $entries[0]->detail() );
	}

	public function test_the_decision_carries_the_context_hash(): void {
		$context  = $this->context();
		$engine   = $this->engine();
		$decision = $engine->decide( $context, [], [ $this->connection( 'c1', true ) ] );

		$this->assertSame( $context->hash(), $decision->contextHash() );
		$this->assertTrue( $decision->matchesContext( $context ) );
	}

	/**
	 * The Phase 3 simulator can only promise "this is what checkout will do" if
	 * the engine is a pure function of its arguments.
	 */
	public function test_identical_input_produces_identical_output(): void {
		$rules       = [ $this->rule( 'r1', 0, 'c1', 'stub_yes' ) ];
		$connections = [ $this->connection( 'c1' ) ];

		$this->assertSame(
			$this->decide( $rules, $connections )->toArray(),
			$this->decide( $rules, $connections )->toArray()
		);
	}

	/**
	 * @param list<Rule>       $rules       Rules to evaluate.
	 * @param list<Connection> $connections Available connections.
	 */
	private function decide( array $rules, array $connections ): RoutingDecision {
		return $this->engine()->decide( $this->context(), $rules, $connections );
	}

	private function engine(): RoutingEngine {
		$registry = new ConditionRegistry();
		$registry->register( StubCondition::matching( 'stub_yes' ) );
		$registry->register( StubCondition::notMatching( 'stub_no' ) );
		$registry->register( StubCondition::throwing( 'stub_boom' ) );

		return new RoutingEngine( new RuleEvaluator( $registry ) );
	}

	private function rule(
		string $uuid,
		int $position,
		string $connectionUuid,
		string $conditionId,
		bool $enabled = true
	): Rule {
		return Rule::create(
			$uuid,
			'Rule ' . $uuid,
			$position,
			$connectionUuid,
			MatchType::All,
			[ ConditionAssignment::create( $conditionId, null ) ],
			$enabled
		);
	}

	private function connection( string $uuid, bool $isDefault = false ): Connection {
		return Connection::create( $uuid, 'stripe', 'Account ' . $uuid, true, $isDefault );
	}

	private function context(): RoutingContext {
		$usd = CurrencyCode::fromString( 'USD' );

		return RoutingContext::create(
			ContextOrigin::Cart,
			$usd,
			Money::ofMinor( 5000, $usd ),
			CountryCode::fromString( 'US' )
		);
	}
}
