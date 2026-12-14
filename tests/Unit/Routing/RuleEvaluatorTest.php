<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit\Routing;

use PHPUnit\Framework\TestCase;
use PRWC\Domain\ConditionAssignment;
use PRWC\Domain\ContextOrigin;
use PRWC\Domain\CurrencyCode;
use PRWC\Domain\MatchType;
use PRWC\Domain\Money;
use PRWC\Domain\RoutingContext;
use PRWC\Domain\Rule;
use PRWC\Domain\TraceOutcome;
use PRWC\Routing\ConditionRegistry;
use PRWC\Routing\EvaluationResult;
use PRWC\Routing\RuleEvaluator;

/**
 * @covers \PRWC\Routing\RuleEvaluator
 * @covers \PRWC\Routing\EvaluationResult
 */
final class RuleEvaluatorTest extends TestCase {

	public function test_all_requires_every_condition(): void {
		$this->assertTrue( $this->evaluate( MatchType::All, [ 'stub_yes', 'stub_yes' ] )->isMatch() );
		$this->assertFalse( $this->evaluate( MatchType::All, [ 'stub_yes', 'stub_no' ] )->isMatch() );
	}

	public function test_any_requires_one_condition(): void {
		$this->assertTrue( $this->evaluate( MatchType::Any, [ 'stub_no', 'stub_yes' ] )->isMatch() );
		$this->assertFalse( $this->evaluate( MatchType::Any, [ 'stub_no', 'stub_no' ] )->isMatch() );
	}

	/**
	 * A rule saved with no conditions is half-configured. Matching everything
	 * would make it a catch-all that captures all traffic the moment it saves.
	 */
	public function test_a_rule_with_no_conditions_matches_nothing(): void {
		$result = $this->evaluate( MatchType::All, [] );

		$this->assertFalse( $result->isMatch() );
		$this->assertSame( TraceOutcome::NotMatched, $result->outcome() );
		$this->assertSame( 'rule has no conditions', $result->detail() );
	}

	public function test_a_disabled_rule_is_not_evaluated(): void {
		$result = $this->evaluate( MatchType::All, [ 'stub_yes' ], false );

		$this->assertFalse( $result->isMatch() );
		$this->assertSame( TraceOutcome::Disabled, $result->outcome() );
	}

	/**
	 * A rule referencing a condition whose add-on has been deactivated must not
	 * fall through to "matches".
	 */
	public function test_an_unknown_condition_is_unevaluatable_not_a_match(): void {
		$result = $this->evaluate( MatchType::All, [ 'acme_gone' ] );

		$this->assertFalse( $result->isMatch() );
		$this->assertSame( TraceOutcome::Unevaluatable, $result->outcome() );
		$this->assertStringContainsString( 'acme_gone', $result->detail() );
	}

	/**
	 * A badly written add-on condition must not take checkout down with it.
	 */
	public function test_a_throwing_condition_is_contained(): void {
		$result = $this->evaluate( MatchType::All, [ 'stub_boom' ] );

		$this->assertFalse( $result->isMatch() );
		$this->assertSame( TraceOutcome::Unevaluatable, $result->outcome() );
	}

	/**
	 * Under ANY, one broken condition must not veto a sibling that genuinely
	 * matches -- that would turn one deactivated add-on into a store-wide outage.
	 */
	public function test_any_still_matches_when_a_sibling_is_broken(): void {
		$result = $this->evaluate( MatchType::Any, [ 'stub_boom', 'stub_yes' ] );

		$this->assertTrue( $result->isMatch() );
	}

	public function test_any_distinguishes_broken_from_merely_unmatched(): void {
		$result = $this->evaluate( MatchType::Any, [ 'stub_boom', 'stub_no' ] );

		$this->assertSame( TraceOutcome::Unevaluatable, $result->outcome() );
		$this->assertStringContainsString( 'could not evaluate', $result->detail() );
	}

	/**
	 * The stored value must actually reach the condition, or every rule would
	 * evaluate against an empty configuration.
	 */
	public function test_the_stored_value_reaches_the_condition(): void {
		$registry = new ConditionRegistry();
		$registry->register( StubCondition::echoing( 'stub_echo' ) );

		$evaluator = new RuleEvaluator( $registry );

		$matching = Rule::create(
			'r1',
			'Echo',
			0,
			'c1',
			MatchType::All,
			[ ConditionAssignment::create( 'stub_echo', 'yes' ) ]
		);

		$notMatching = Rule::create(
			'r2',
			'Echo',
			0,
			'c1',
			MatchType::All,
			[ ConditionAssignment::create( 'stub_echo', 'no' ) ]
		);

		$this->assertTrue( $evaluator->evaluate( $matching, $this->context() )->isMatch() );
		$this->assertFalse( $evaluator->evaluate( $notMatching, $this->context() )->isMatch() );
	}

	/**
	 * @param list<string> $conditionIds Conditions to attach to the rule.
	 */
	private function evaluate( MatchType $matchType, array $conditionIds, bool $enabled = true ): EvaluationResult {
		$registry = new ConditionRegistry();
		$registry->register( StubCondition::matching( 'stub_yes' ) );
		$registry->register( StubCondition::notMatching( 'stub_no' ) );
		$registry->register( StubCondition::throwing( 'stub_boom' ) );

		$rule = Rule::create(
			'r1',
			'Test rule',
			0,
			'c1',
			$matchType,
			array_map(
				static fn ( string $id ): ConditionAssignment => ConditionAssignment::create( $id, null ),
				$conditionIds
			),
			$enabled
		);

		return ( new RuleEvaluator( $registry ) )->evaluate( $rule, $this->context() );
	}

	private function context(): RoutingContext {
		$usd = CurrencyCode::fromString( 'USD' );

		return RoutingContext::create( ContextOrigin::Cart, $usd, Money::ofMinor( 1000, $usd ) );
	}
}
