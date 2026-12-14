<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit\Rest;

use PHPUnit\Framework\TestCase;
use PRWC\Domain\MatchType;
use PRWC\Rest\ConnectionPresenter;
use PRWC\Rest\ConnectionRequest;
use PRWC\Rest\InvalidRequestException;
use PRWC\Rest\RuleRequest;

/**
 * @covers \PRWC\Rest\ConnectionPresenter
 * @covers \PRWC\Rest\ConnectionRequest
 * @covers \PRWC\Rest\RuleRequest
 */
final class RequestMappersTest extends TestCase {

	private ConnectionRequest $connections;

	private RuleRequest $rules;

	protected function setUp(): void {
		parent::setUp();
		$this->connections = new ConnectionRequest();
		$this->rules       = new RuleRequest();
	}

	public function test_builds_a_connection(): void {
		$connection = $this->connections->toDomain(
			[
				'provider_id'          => 'stripe',
				'label'                => 'Euro account',
				'enabled'              => true,
				'is_default'           => false,
				'supported_currencies' => [ 'EUR' ],
				'supported_countries'  => [ 'DE', 'FR' ],
			],
			'c1'
		);

		$this->assertSame( 'c1', $connection->uuid() );
		$this->assertSame( 'stripe', $connection->providerId() );
		$this->assertSame( 'EUR', $connection->supportedCurrencies()[0]->toString() );
		$this->assertCount( 2, $connection->supportedCountries() );
	}

	public function test_a_connection_needs_a_provider(): void {
		$this->expectException( InvalidRequestException::class );

		$this->connections->toDomain( [ 'label' => 'No provider' ], 'c1' );
	}

	/**
	 * "false" as a string is a common client bug, and accepting it would
	 * silently enable a connection someone just disabled.
	 *
	 * @dataProvider nonBooleans
	 */
	public function test_flags_must_be_real_booleans( mixed $value ): void {
		$this->expectException( InvalidRequestException::class );

		$this->connections->toDomain(
			[
				'provider_id' => 'stripe',
				'enabled'     => $value,
			],
			'c1'
		);
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public static function nonBooleans(): array {
		return [
			'string false' => [ 'false' ],
			'string true'  => [ 'true' ],
			'zero'         => [ 0 ],
			'one'          => [ 1 ],
			'null'         => [ null ],
		];
	}

	public function test_a_connection_rejects_bad_currency_codes(): void {
		$this->expectException( InvalidRequestException::class );

		$this->connections->toDomain(
			[
				'provider_id'          => 'stripe',
				'supported_currencies' => [ 'DOLLARS' ],
			],
			'c1'
		);
	}

	/**
	 * Credentials travel on their own route, so there is no payload shape in
	 * which a secret and a label arrive together.
	 */
	public function test_a_connection_payload_cannot_carry_credentials(): void {
		$connection = $this->connections->toDomain(
			[
				'provider_id' => 'stripe',
				'secrets'     => [ 'api_key' => 'sk_live_should_be_ignored' ],
			],
			'c1'
		);

		// Rendered exactly as the API would render it: the secret appears
		// nowhere, because a Connection has no field that could hold it.
		$rendered = json_encode( ( new ConnectionPresenter() )->present( $connection, false ) );

		$this->assertSame( 'stripe', $connection->providerId() );
		$this->assertIsString( $rendered );
		$this->assertStringNotContainsString( 'sk_live', $rendered );
		$this->assertStringNotContainsString( 'secrets', $rendered );
	}

	public function test_builds_a_rule_with_conditions(): void {
		$rule = $this->rules->toDomain(
			[
				'label'           => 'High value EU',
				'position'        => 5,
				'connection_uuid' => 'c1',
				'match_type'      => 'any',
				'conditions'      => [
					[
						'condition_id' => 'currency',
						'value'        => [ 'currencies' => [ 'EUR' ] ],
					],
				],
			],
			'r1'
		);

		$this->assertSame( 'r1', $rule->uuid() );
		$this->assertSame( 5, $rule->position() );
		$this->assertSame( MatchType::Any, $rule->matchType() );
		$this->assertSame( 'currency', $rule->conditions()[0]->conditionId() );
	}

	public function test_a_rule_needs_a_connection(): void {
		$this->expectException( InvalidRequestException::class );

		$this->rules->toDomain( [ 'label' => 'Orphan' ], 'r1' );
	}

	/**
	 * Unlike a mapper reading an old row, a REST write is a live client sending
	 * something wrong now. Defaulting silently would store a rule that does not
	 * do what the request said.
	 */
	public function test_an_unknown_match_type_is_refused_rather_than_defaulted(): void {
		$this->expectException( InvalidRequestException::class );

		$this->rules->toDomain(
			[
				'connection_uuid' => 'c1',
				'match_type'      => 'sometimes',
			],
			'r1'
		);
	}

	/**
	 * A condition's value shape belongs to the condition, which may come from
	 * an add-on this code has never seen -- so it passes through unvalidated
	 * and is judged at evaluation time instead.
	 */
	public function test_condition_values_pass_through_unvalidated(): void {
		$rule = $this->rules->toDomain(
			[
				'connection_uuid' => 'c1',
				'conditions'      => [
					[
						'condition_id' => 'acme_unknown',
						'value'        => [ 'anything' => [ 'nested' => true ] ],
					],
				],
			],
			'r1'
		);

		$this->assertSame( 'acme_unknown', $rule->conditions()[0]->conditionId() );
		$this->assertSame( [ 'anything' => [ 'nested' => true ] ], $rule->conditions()[0]->value() );
	}

	public function test_a_condition_without_an_id_is_refused(): void {
		$this->expectException( InvalidRequestException::class );

		$this->rules->toDomain(
			[
				'connection_uuid' => 'c1',
				'conditions'      => [ [ 'value' => 'orphaned' ] ],
			],
			'r1'
		);
	}
}
