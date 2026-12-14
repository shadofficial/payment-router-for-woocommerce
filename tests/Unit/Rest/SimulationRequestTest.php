<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit\Rest;

use PHPUnit\Framework\TestCase;
use PRWC\Domain\ContextOrigin;
use PRWC\Rest\InvalidRequestException;
use PRWC\Rest\SimulationRequest;

/**
 * @covers \PRWC\Rest\SimulationRequest
 * @covers \PRWC\Rest\InvalidRequestException
 */
final class SimulationRequestTest extends TestCase {

	private SimulationRequest $mapper;

	protected function setUp(): void {
		parent::setUp();
		$this->mapper = new SimulationRequest();
	}

	public function test_builds_a_context_from_a_payload(): void {
		$context = $this->mapper->toContext(
			[
				'currency'             => 'USD',
				'total'                => '125.00',
				'billing_country'      => 'US',
				'product_category_ids' => [ 12, 15 ],
				'item_count'           => 3,
			]
		);

		$this->assertSame( 'USD', $context->currency()->toString() );
		$this->assertSame( 12500, $context->total()->minorAmount() );
		$this->assertSame( 'US', $context->billingCountry()?->toString() );
		$this->assertSame( [ 12, 15 ], $context->productCategoryIds() );
		$this->assertSame( 3, $context->itemCount() );
	}

	/**
	 * An order-shaped simulation would need a real order; inventing one would
	 * let the simulator claim an authority it does not have.
	 */
	public function test_a_simulation_is_always_cart_origin(): void {
		$context = $this->mapper->toContext(
			[
				'currency' => 'USD',
				'total'    => '10.00',
				'origin'   => 'order',
			]
		);

		$this->assertSame( ContextOrigin::Cart, $context->origin() );
		$this->assertFalse( $context->origin()->isAuthoritative() );
	}

	public function test_an_unknown_country_stays_unknown(): void {
		$context = $this->mapper->toContext(
			[
				'currency' => 'USD',
				'total'    => '10.00',
			]
		);

		$this->assertNull( $context->billingCountry() );
		$this->assertNull( $context->shippingCountry() );
	}

	public function test_an_empty_country_means_not_known_yet(): void {
		$context = $this->mapper->toContext(
			[
				'currency'        => 'USD',
				'total'           => '10.00',
				'billing_country' => '',
			]
		);

		$this->assertNull( $context->billingCountry() );
	}

	/**
	 * JSON renders a round number as an integer, so a client sending 10 rather
	 * than "10.00" is behaving normally.
	 */
	public function test_an_integer_total_is_accepted(): void {
		$context = $this->mapper->toContext(
			[
				'currency' => 'USD',
				'total'    => 10,
			]
		);

		$this->assertSame( 1000, $context->total()->minorAmount() );
	}

	/**
	 * A float has already lost the precision this plugin exists to preserve by
	 * the time it arrives, so it is refused rather than silently accepted.
	 */
	public function test_a_float_total_is_refused(): void {
		$this->expectException( InvalidRequestException::class );

		$this->mapper->toContext(
			[
				'currency' => 'USD',
				'total'    => 19.99,
			]
		);
	}

	/**
	 * The simulator's only value is agreeing with checkout, so it repairs
	 * nothing.
	 *
	 * @dataProvider badPayloads
	 *
	 * @param array<string, mixed> $payload      Request body.
	 * @param string               $expectedCode Error code the caller should see.
	 */
	public function test_bad_payloads_are_refused( array $payload, string $expectedCode ): void {
		try {
			$this->mapper->toContext( $payload );
			$this->fail( 'Expected an InvalidRequestException.' );
		} catch ( InvalidRequestException $error ) {
			$this->assertSame( $expectedCode, $error->errorCode() );
		}
	}

	/**
	 * @return array<string, array{array<string, mixed>, string}>
	 */
	public static function badPayloads(): array {
		return [
			'no currency'       => [ [ 'total' => '10.00' ], 'prwc_missing_currency' ],
			'bad currency'      => [
				[
					'currency' => 'DOLLARS',
					'total'    => '10.00',
				],
				'prwc_invalid_currency',
			],
			'no total'          => [ [ 'currency' => 'USD' ], 'prwc_missing_total' ],
			'words as total'    => [
				[
					'currency' => 'USD',
					'total'    => 'free',
				],
				'prwc_invalid_total',
			],
			'over precise'      => [
				[
					'currency' => 'USD',
					'total'    => '10.001',
				],
				'prwc_invalid_total',
			],
			'bad country'       => [
				[
					'currency'        => 'USD',
					'total'           => '10.00',
					'billing_country' => 'USA',
				],
				'prwc_invalid_billing_country',
			],
			'categories scalar' => [
				[
					'currency'             => 'USD',
					'total'                => '10.00',
					'product_category_ids' => 12,
				],
				'prwc_invalid_product_category_ids',
			],
			'categories words'  => [
				[
					'currency'             => 'USD',
					'total'                => '10.00',
					'product_category_ids' => [ 'shoes' ],
				],
				'prwc_invalid_product_category_ids',
			],
			'negative items'    => [
				[
					'currency'   => 'USD',
					'total'      => '10.00',
					'item_count' => -1,
				],
				'prwc_invalid_item_count',
			],
			'extra scalar'      => [
				[
					'currency' => 'USD',
					'total'    => '10.00',
					'extra'    => 'gold',
				],
				'prwc_invalid_extra',
			],
		];
	}

	/**
	 * A currency with no minor unit must not be forced through two decimals.
	 */
	public function test_zero_decimal_currencies(): void {
		$context = $this->mapper->toContext(
			[
				'currency' => 'JPY',
				'total'    => '1250',
			]
		);

		$this->assertSame( 1250, $context->total()->minorAmount() );
		$this->assertSame( '1250', $context->total()->toDecimalString() );
	}

	public function test_add_on_data_reaches_the_context(): void {
		$context = $this->mapper->toContext(
			[
				'currency' => 'USD',
				'total'    => '10.00',
				'extra'    => [ 'acme_tier' => 'gold' ],
			]
		);

		$this->assertSame( 'gold', $context->extraValue( 'acme_tier' ) );
	}
}
