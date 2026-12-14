<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit\Routing;

use PHPUnit\Framework\TestCase;
use PRWC\Domain\InvalidValueException;
use PRWC\Routing\ConditionRegistry;

/**
 * @covers \PRWC\Routing\ConditionRegistry
 */
final class ConditionRegistryTest extends TestCase {

	public function test_registers_and_resolves(): void {
		$registry  = new ConditionRegistry();
		$condition = StubCondition::matching( 'acme_tier' );

		$registry->register( $condition );

		$this->assertTrue( $registry->has( 'acme_tier' ) );
		$this->assertSame( $condition, $registry->get( 'acme_tier' ) );
		$this->assertSame( [ 'acme_tier' => $condition ], $registry->all() );
	}

	public function test_unknown_id_resolves_to_null(): void {
		$this->assertNull( ( new ConditionRegistry() )->get( 'nope' ) );
		$this->assertFalse( ( new ConditionRegistry() )->has( 'nope' ) );
	}

	/**
	 * Two conditions claiming one id would make every rule using it depend on
	 * plugin load order, and the resulting misrouting would be intermittent.
	 */
	public function test_duplicate_ids_are_refused(): void {
		$registry = new ConditionRegistry();
		$registry->register( StubCondition::matching( 'acme_tier' ) );

		$this->expectException( InvalidValueException::class );
		$this->expectExceptionMessageMatches( '/already registered/' );

		$registry->register( StubCondition::notMatching( 'acme_tier' ) );
	}

	public function test_schemas_are_exposed_for_the_rule_builder(): void {
		$registry = new ConditionRegistry();
		$registry->register( StubCondition::matching( 'acme_tier' ) );

		$this->assertSame(
			[
				'acme_tier' => [
					'label'  => 'Stub',
					'schema' => [
						'type'   => 'object',
						'fields' => [],
					],
				],
			],
			$registry->schemas()
		);
	}
}
