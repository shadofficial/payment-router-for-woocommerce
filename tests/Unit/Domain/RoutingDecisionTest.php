<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit\Domain;

use PHPUnit\Framework\TestCase;
use PRWC\Domain\ContextOrigin;
use PRWC\Domain\CurrencyCode;
use PRWC\Domain\InvalidValueException;
use PRWC\Domain\Money;
use PRWC\Domain\Reason;
use PRWC\Domain\RoutingContext;
use PRWC\Domain\RoutingDecision;
use PRWC\Domain\RoutingTrace;

/**
 * @covers \PRWC\Domain\RoutingDecision
 * @covers \PRWC\Domain\RoutingTrace
 * @covers \PRWC\Domain\Reason
 */
final class RoutingDecisionTest extends TestCase {

	public function test_routed_by_rule(): void {
		$decision = RoutingDecision::routedByRule( 'c1', 'r1', RoutingTrace::empty(), 'hash' );

		$this->assertTrue( $decision->isRouted() );
		$this->assertSame( 'c1', $decision->connectionUuid() );
		$this->assertSame( 'r1', $decision->ruleUuid() );
		$this->assertSame( Reason::RuleMatched, $decision->reason() );
	}

	public function test_routed_by_default_has_no_rule(): void {
		$decision = RoutingDecision::routedByDefault( 'c1', RoutingTrace::empty(), 'hash' );

		$this->assertTrue( $decision->isRouted() );
		$this->assertSame( 'c1', $decision->connectionUuid() );
		$this->assertNull( $decision->ruleUuid() );
		$this->assertSame( Reason::DefaultConnection, $decision->reason() );
	}

	public function test_unrouted_has_no_connection(): void {
		$decision = RoutingDecision::unrouted( Reason::NoRuleMatched, RoutingTrace::empty(), 'hash' );

		$this->assertFalse( $decision->isRouted() );
		$this->assertNull( $decision->connectionUuid() );
		$this->assertNull( $decision->ruleUuid() );
	}

	/**
	 * Guards against a decision that claims success while pointing nowhere,
	 * which would reach the provider as a charge against no account.
	 */
	public function test_unrouted_rejects_a_routing_reason(): void {
		$this->expectException( InvalidValueException::class );

		RoutingDecision::unrouted( Reason::RuleMatched, RoutingTrace::empty(), 'hash' );
	}

	public function test_context_matching(): void {
		$context  = $this->context( 1000 );
		$decision = RoutingDecision::routedByRule( 'c1', 'r1', RoutingTrace::empty(), $context->hash() );

		$this->assertTrue( $decision->matchesContext( $context ) );
		$this->assertFalse( $decision->matchesContext( $this->context( 2000 ) ) );
	}

	public function test_serialises_for_logs_and_api(): void {
		$decision = RoutingDecision::routedByRule( 'c1', 'r1', RoutingTrace::empty(), 'hash' );

		$this->assertSame(
			[
				'connection_uuid' => 'c1',
				'context_hash'    => 'hash',
				'reason'          => 'rule_matched',
				'routed'          => true,
				'rule_uuid'       => 'r1',
				'trace'           => [],
			],
			$decision->toArray()
		);
	}

	public function test_an_empty_trace_counts_nothing(): void {
		$this->assertSame( 0, RoutingTrace::empty()->count() );
		$this->assertSame( [], RoutingTrace::empty()->entries() );
	}

	private function context( int $minor ): RoutingContext {
		$usd = CurrencyCode::fromString( 'USD' );

		return RoutingContext::create( ContextOrigin::Cart, $usd, Money::ofMinor( $minor, $usd ) );
	}
}
