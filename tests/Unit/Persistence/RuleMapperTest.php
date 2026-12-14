<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit\Persistence;

use PHPUnit\Framework\TestCase;
use PRWC\Domain\ConditionAssignment;
use PRWC\Domain\MatchType;
use PRWC\Domain\Rule;
use PRWC\Persistence\PersistenceException;
use PRWC\Persistence\RuleMapper;

/**
 * @covers \PRWC\Persistence\RuleMapper
 */
final class RuleMapperTest extends TestCase {

	private RuleMapper $mapper;

	protected function setUp(): void {
		parent::setUp();
		$this->mapper = new RuleMapper();
	}

	public function test_maps_a_row_and_its_conditions(): void {
		$rule = $this->mapper->toDomain(
			$this->row(),
			[
				$this->conditionRow( 'currency', '{"currencies":["USD"]}' ),
				$this->conditionRow( 'country', '{"countries":["US"]}' ),
			]
		);

		$this->assertSame( 'r1', $rule->uuid() );
		$this->assertSame( 'High value US', $rule->label() );
		$this->assertSame( 10, $rule->position() );
		$this->assertSame( 'c1', $rule->connectionUuid() );
		$this->assertTrue( $rule->isEnabled() );
		$this->assertCount( 2, $rule->conditions() );
		$this->assertSame( 'currency', $rule->conditions()[0]->conditionId() );
		$this->assertSame( [ 'currencies' => [ 'USD' ] ], $rule->conditions()[0]->value() );
	}

	/**
	 * Conditions arrive in sort_order and must stay in it, because ANY-matching
	 * reports which condition held and merchants read that order in the trace.
	 */
	public function test_condition_order_is_preserved(): void {
		$rule = $this->mapper->toDomain(
			$this->row(),
			[
				$this->conditionRow( 'first', 'null' ),
				$this->conditionRow( 'second', 'null' ),
				$this->conditionRow( 'third', 'null' ),
			]
		);

		$this->assertSame(
			[ 'first', 'second', 'third' ],
			array_map(
				static fn ( ConditionAssignment $c ): string => $c->conditionId(),
				$rule->conditions()
			)
		);
	}

	/**
	 * The important one. Dropping an unreadable condition would SHRINK the
	 * rule, and a three-condition rule that becomes a two-condition rule
	 * matches more carts -- a fail-open. Kept with a null value, the condition
	 * rejects it and the rule does not match.
	 *
	 * @dataProvider undecodableValues
	 */
	public function test_an_undecodable_condition_value_is_kept_as_null( mixed $stored ): void {
		$rule = $this->mapper->toDomain(
			$this->row(),
			[
				$this->conditionRow( 'currency', '{"currencies":["USD"]}' ),
				$this->conditionRow( 'broken', $stored ),
			]
		);

		$this->assertCount( 2, $rule->conditions() );
		$this->assertSame( 'broken', $rule->conditions()[1]->conditionId() );
		$this->assertNull( $rule->conditions()[1]->value() );
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public static function undecodableValues(): array {
		return [
			'truncated json' => [ '{"currencies":' ],
			'not json'       => [ 'USD' ],
			'empty'          => [ '' ],
			'null column'    => [ null ],
		];
	}

	/**
	 * A rule referencing a condition whose add-on is deactivated must survive
	 * a round trip rather than being silently dropped on load.
	 */
	public function test_an_unknown_condition_id_is_preserved(): void {
		$rule = $this->mapper->toDomain(
			$this->row(),
			[ $this->conditionRow( 'acme_customer_tier', '{"tier":"gold"}' ) ]
		);

		$this->assertSame( 'acme_customer_tier', $rule->conditions()[0]->conditionId() );
	}

	/**
	 * Defaulting a corrupt match type to ANY would make the rule match MORE
	 * carts, so the fallback is the stricter of the two.
	 *
	 * @dataProvider matchTypes
	 */
	public function test_match_type_falls_back_to_all( mixed $stored, MatchType $expected ): void {
		$rule = $this->mapper->toDomain( $this->row( [ 'match_type' => $stored ] ), [] );

		$this->assertSame( $expected, $rule->matchType() );
	}

	/**
	 * @return array<string, array{mixed, MatchType}>
	 */
	public static function matchTypes(): array {
		return [
			'all'          => [ 'all', MatchType::All ],
			'any'          => [ 'any', MatchType::Any ],
			'unrecognised' => [ 'sometimes', MatchType::All ],
			'null'         => [ null, MatchType::All ],
			'wrong type'   => [ 7, MatchType::All ],
		];
	}

	/**
	 * @dataProvider missingColumns
	 */
	public function test_required_columns_are_required( string $column ): void {
		$row = $this->row();
		unset( $row[ $column ] );

		$this->expectException( PersistenceException::class );

		$this->mapper->toDomain( $row, [] );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function missingColumns(): array {
		return [
			'uuid'            => [ 'uuid' ],
			'connection_uuid' => [ 'connection_uuid' ],
		];
	}

	public function test_a_condition_row_without_an_id_is_refused(): void {
		$this->expectException( PersistenceException::class );
		$this->expectExceptionMessageMatches( '/condition_id is missing/' );

		$this->mapper->toDomain( $this->row(), [ [ 'value' => 'null' ] ] );
	}

	public function test_maps_a_rule_back_to_a_row(): void {
		$row = $this->mapper->toRow( $this->rule(), '2026-11-26 10:00:00' );

		$this->assertSame( 'r1', $row['uuid'] );
		$this->assertSame( 10, $row['position'] );
		$this->assertSame( 1, $row['enabled'] );
		$this->assertSame( 'all', $row['match_type'] );
		$this->assertSame( '2026-11-26 10:00:00', $row['updated_at'] );
	}

	public function test_condition_rows_are_numbered_for_stable_ordering(): void {
		$rows = $this->mapper->conditionRows( $this->rule() );

		$this->assertCount( 2, $rows );
		$this->assertSame( 'r1', $rows[0]['rule_uuid'] );
		$this->assertSame( 'currency', $rows[0]['condition_id'] );
		$this->assertSame( '{"currencies":["USD"]}', $rows[0]['value'] );
		$this->assertSame( 0, $rows[0]['sort_order'] );
		$this->assertSame( 1, $rows[1]['sort_order'] );
	}

	public function test_round_trips(): void {
		$original = $this->rule();

		$recovered = $this->mapper->toDomain(
			$this->mapper->toRow( $original, '2026-11-26 10:00:00' ),
			$this->mapper->conditionRows( $original )
		);

		$this->assertSame( $original->uuid(), $recovered->uuid() );
		$this->assertSame( $original->matchType(), $recovered->matchType() );
		$this->assertSame(
			$original->conditions()[0]->value(),
			$recovered->conditions()[0]->value()
		);
	}

	private function rule(): Rule {
		return Rule::create(
			'r1',
			'High value US',
			10,
			'c1',
			MatchType::All,
			[
				ConditionAssignment::create( 'currency', [ 'currencies' => [ 'USD' ] ] ),
				ConditionAssignment::create( 'country', [ 'countries' => [ 'US' ] ] ),
			]
		);
	}

	/**
	 * @param array<string, mixed> $overrides Columns to change.
	 *
	 * @return array<string, mixed>
	 */
	private function row( array $overrides = [] ): array {
		return array_merge(
			[
				'uuid'            => 'r1',
				'label'           => 'High value US',
				'position'        => '10',
				'enabled'         => '1',
				'connection_uuid' => 'c1',
				'match_type'      => 'all',
			],
			$overrides
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function conditionRow( string $conditionId, mixed $value ): array {
		return [
			'rule_uuid'    => 'r1',
			'condition_id' => $conditionId,
			'value'        => $value,
		];
	}
}
