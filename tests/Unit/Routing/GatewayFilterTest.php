<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit\Routing;

use PHPUnit\Framework\TestCase;
use PRWC\Domain\ConditionAssignment;
use PRWC\Domain\ContextOrigin;
use PRWC\Domain\CurrencyCode;
use PRWC\Domain\InvalidValueException;
use PRWC\Domain\MatchType;
use PRWC\Domain\Money;
use PRWC\Domain\RoutingContext;
use PRWC\Routing\ConditionRegistry;
use PRWC\Routing\Gateways\GatewayAction;
use PRWC\Routing\Gateways\GatewayFilter;
use PRWC\Routing\Gateways\GatewayRule;
use PRWC\Routing\Gateways\GatewayStep;
use PRWC\Routing\RuleEvaluator;

/**
 * Which payment methods a cart is offered.
 *
 * @covers \PRWC\Routing\Gateways\GatewayFilter
 * @covers \PRWC\Routing\Gateways\GatewayRule
 * @covers \PRWC\Routing\Gateways\GatewayFilterResult
 * @covers \PRWC\Routing\Gateways\GatewayStep
 */
final class GatewayFilterTest extends TestCase {

	private const ALL = [ 'stripe', 'bacs', 'cod', 'cheque' ];

	public function test_no_rules_leaves_every_method(): void {
		$this->assertSame( self::ALL, $this->apply( [] )->visible );
	}

	public function test_a_matching_hide_rule_removes_its_methods(): void {
		$result = $this->apply( [ $this->rule( 'r1', GatewayAction::Hide, [ 'cod' ] ) ] );

		$this->assertSame( [ 'stripe', 'bacs', 'cheque' ], $result->visible );
		$this->assertSame( [ 'cod' ], $result->steps[0]->removed );
	}

	public function test_a_matching_only_rule_keeps_just_its_methods(): void {
		$result = $this->apply( [ $this->rule( 'r1', GatewayAction::Only, [ 'bacs' ] ) ] );

		$this->assertSame( [ 'bacs' ], $result->visible );
		$this->assertSame( [ 'stripe', 'cod', 'cheque' ], $result->steps[0]->removed );
	}

	public function test_a_rule_that_does_not_match_changes_nothing(): void {
		$result = $this->apply( [ $this->rule( 'r1', GatewayAction::Hide, [ 'cod' ], 'stub_no' ) ] );

		$this->assertSame( self::ALL, $result->visible );
		$this->assertSame( 'not_matched', $result->steps[0]->outcome );
	}

	public function test_a_switched_off_rule_changes_nothing(): void {
		$result = $this->apply( [ $this->rule( 'r1', GatewayAction::Hide, [ 'cod' ], 'stub_yes', false ) ] );

		$this->assertSame( self::ALL, $result->visible );
		$this->assertSame( 'disabled', $result->steps[0]->outcome );
	}

	/**
	 * A broken condition must not hide anything: fail closed means "this rule
	 * did not match", never a checkout with methods missing by accident.
	 */
	public function test_an_unevaluatable_rule_changes_nothing(): void {
		$result = $this->apply( [ $this->rule( 'r1', GatewayAction::Hide, [ 'cod' ], 'stub_boom' ) ] );

		$this->assertSame( self::ALL, $result->visible );
		$this->assertSame( 'unevaluatable', $result->steps[0]->outcome );
	}

	/**
	 * Unlike account rules, every match applies: "no COD over $100" and "no
	 * cheques abroad" are meant to hold together.
	 */
	public function test_every_matching_rule_applies_in_order(): void {
		$result = $this->apply(
			[
				$this->rule( 'r1', GatewayAction::Hide, [ 'cod' ] ),
				$this->rule( 'r2', GatewayAction::Hide, [ 'cheque' ] ),
			]
		);

		$this->assertSame( [ 'stripe', 'bacs' ], $result->visible );
	}

	/**
	 * Leaving the customer nothing to pay with loses the sale silently, so
	 * that rule is skipped and reported instead.
	 */
	public function test_a_rule_that_would_leave_nothing_is_skipped(): void {
		$result = $this->apply(
			[
				$this->rule( 'r1', GatewayAction::Only, [ 'bacs' ] ),
				$this->rule( 'r2', GatewayAction::Hide, [ 'bacs' ] ),
			]
		);

		$this->assertSame( [ 'bacs' ], $result->visible );
		$this->assertSame( GatewayStep::SKIPPED, $result->steps[1]->outcome );
		$this->assertCount( 1, $result->skipped() );
		$this->assertSame( 'r2', $result->skipped()[0]->ruleUuid );
	}

	public function test_only_rule_for_a_method_that_is_not_offered_is_skipped(): void {
		$result = $this->apply( [ $this->rule( 'r1', GatewayAction::Only, [ 'paypal' ] ) ] );

		$this->assertSame( self::ALL, $result->visible );
		$this->assertSame( GatewayStep::SKIPPED, $result->steps[0]->outcome );
	}

	public function test_a_rule_needs_at_least_one_method(): void {
		$this->expectException( InvalidValueException::class );

		$this->rule( 'r1', GatewayAction::Hide, [] );
	}

	public function test_a_rule_rejects_a_malformed_method_id(): void {
		$this->expectException( InvalidValueException::class );

		$this->rule( 'r1', GatewayAction::Hide, [ 'cod"><script>' ] );
	}

	public function test_duplicate_method_ids_are_stored_once(): void {
		$this->assertSame( [ 'cod' ], $this->rule( 'r1', GatewayAction::Hide, [ 'cod', 'cod' ] )->gatewayIds() );
	}

	/**
	 * @param list<GatewayRule> $rules The rules.
	 */
	private function apply( array $rules ): \PRWC\Routing\Gateways\GatewayFilterResult {
		$registry = new ConditionRegistry();
		$registry->register( StubCondition::matching( 'stub_yes' ) );
		$registry->register( StubCondition::notMatching( 'stub_no' ) );
		$registry->register( StubCondition::throwing( 'stub_boom' ) );

		$usd     = CurrencyCode::fromString( 'USD' );
		$context = RoutingContext::create( ContextOrigin::Cart, $usd, Money::ofMinor( 1000, $usd ) );

		return ( new GatewayFilter( new RuleEvaluator( $registry ) ) )->apply( $rules, $context, self::ALL );
	}

	/**
	 * @param list<string> $ids Payment method ids.
	 */
	private function rule( string $uuid, GatewayAction $action, array $ids, string $condition = 'stub_yes', bool $enabled = true ): GatewayRule {
		return GatewayRule::create(
			$uuid,
			'Rule ' . $uuid,
			$enabled,
			MatchType::All,
			[ ConditionAssignment::create( $condition, null ) ],
			$action,
			$ids
		);
	}
}
