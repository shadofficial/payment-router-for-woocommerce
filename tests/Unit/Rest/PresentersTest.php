<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit\Rest;

use PHPUnit\Framework\TestCase;
use PRWC\Domain\ConditionAssignment;
use PRWC\Domain\Connection;
use PRWC\Domain\CurrencyCode;
use PRWC\Domain\MatchType;
use PRWC\Domain\Reason;
use PRWC\Domain\RoutingDecision;
use PRWC\Domain\RoutingTrace;
use PRWC\Domain\Rule;
use PRWC\Domain\TraceEntry;
use PRWC\Domain\TraceOutcome;
use PRWC\Rest\ConnectionPresenter;
use PRWC\Rest\DecisionPresenter;
use PRWC\Rest\RulePresenter;

/**
 * @covers \PRWC\Rest\ConnectionPresenter
 * @covers \PRWC\Rest\RulePresenter
 * @covers \PRWC\Rest\DecisionPresenter
 */
final class PresentersTest extends TestCase {

	public function test_a_connection_reports_credential_state_not_credentials(): void {
		$presented = ( new ConnectionPresenter() )->present(
			Connection::create( 'c1', 'stripe', 'Main', true, true, [ CurrencyCode::fromString( 'USD' ) ] ),
			true,
			[ 'publishable_key' => 'pk_live_safe_to_expose' ]
		);

		$this->assertTrue( $presented['has_credentials'] );
		$this->assertArrayNotHasKey( 'secrets', $presented );
		$this->assertSame( [ 'USD' ], $presented['supported_currencies'] );

		// The publishable key is public by design -- Elements needs it in the
		// browser -- so it travels in public_config and only there.
		$this->assertSame( 'pk_live_safe_to_expose', $presented['public_config']['publishable_key'] );
	}

	public function test_a_connection_without_credentials_says_so(): void {
		$presented = ( new ConnectionPresenter() )->present(
			Connection::create( 'c1', 'stripe', 'Main' ),
			false
		);

		$this->assertFalse( $presented['has_credentials'] );
		$this->assertSame( [], $presented['public_config'] );
	}

	public function test_presents_a_rule_with_its_conditions(): void {
		$presented = ( new RulePresenter() )->present(
			Rule::create(
				'r1',
				'High value',
				5,
				'c1',
				MatchType::Any,
				[ ConditionAssignment::create( 'currency', [ 'currencies' => [ 'USD' ] ] ) ]
			)
		);

		$this->assertSame( 'r1', $presented['uuid'] );
		$this->assertSame( 5, $presented['position'] );
		$this->assertSame( 'any', $presented['match_type'] );
		$this->assertSame( 'currency', $presented['conditions'][0]['condition_id'] );
		$this->assertSame( [ 'currencies' => [ 'USD' ] ], $presented['conditions'][0]['value'] );
	}

	/**
	 * The trace is the product. A simulator answering only "routes to Account
	 * B" cannot answer the question merchants actually ask, which is "why not
	 * Account A?".
	 */
	public function test_a_decision_carries_its_full_trace(): void {
		$trace = RoutingTrace::empty()
			->with(
				TraceEntry::forRule(
					Rule::create( 'r1', 'EU rule', 0, 'c2' ),
					TraceOutcome::NotMatched,
					'condition "country" did not hold'
				)
			)
			->with( TraceEntry::forDefault( TraceOutcome::Matched, 'used "Main"' ) );

		$presented = ( new DecisionPresenter() )->present(
			RoutingDecision::routedByDefault( 'c1', $trace, 'abc123' )
		);

		$this->assertTrue( $presented['routed'] );
		$this->assertSame( 'c1', $presented['connection_uuid'] );
		$this->assertNull( $presented['rule_uuid'] );
		$this->assertSame( Reason::DefaultConnection->value, $presented['reason'] );
		$this->assertSame( 'abc123', $presented['context_hash'] );
		$this->assertCount( 2, $presented['trace'] );
		$this->assertSame( 'EU rule', $presented['trace'][0]['rule_label'] );
		$this->assertSame( 'not_matched', $presented['trace'][0]['outcome'] );
		$this->assertNull( $presented['trace'][1]['rule_uuid'] );
	}

	public function test_an_unrouted_decision_presents_cleanly(): void {
		$presented = ( new DecisionPresenter() )->present(
			RoutingDecision::unrouted( Reason::NoRuleMatched, RoutingTrace::empty(), 'abc123' )
		);

		$this->assertFalse( $presented['routed'] );
		$this->assertNull( $presented['connection_uuid'] );
		$this->assertSame( 'no_rule_matched', $presented['reason'] );
	}
}
