<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit\Payments;

use PHPUnit\Framework\TestCase;
use PRWC\Domain\CurrencyCode;
use PRWC\Domain\InvalidValueException;
use PRWC\Domain\Money;
use PRWC\Domain\PaymentRequest;
use PRWC\Domain\PaymentResult;
use PRWC\Domain\PaymentStatus;
use PRWC\Payments\FakeProvider;
use PRWC\Payments\ProviderRegistry;

/**
 * @covers \PRWC\Payments\ProviderRegistry
 * @covers \PRWC\Payments\FakeProvider
 * @covers \PRWC\Domain\PaymentRequest
 * @covers \PRWC\Domain\PaymentResult
 */
final class ProviderTest extends TestCase {

	public function test_registry_registers_and_resolves(): void {
		$registry = new ProviderRegistry();
		$provider = new FakeProvider();

		$registry->register( $provider );

		$this->assertTrue( $registry->has( 'fake' ) );
		$this->assertSame( $provider, $registry->get( 'fake' ) );
		$this->assertNull( $registry->get( 'stripe' ) );
	}

	/**
	 * Two providers claiming one id would make every connection using it
	 * depend on plugin load order.
	 */
	public function test_registry_refuses_duplicate_ids(): void {
		$registry = new ProviderRegistry();
		$registry->register( new FakeProvider() );

		$this->expectException( InvalidValueException::class );
		$this->expectExceptionMessageMatches( '/already registered/' );

		$registry->register( new FakeProvider() );
	}

	public function test_the_fake_provider_declares_what_it_supports(): void {
		$provider = new FakeProvider();

		$this->assertTrue( $provider->supports( 'USD' ) );
		$this->assertTrue( $provider->supports( 'jpy' ) );
		$this->assertFalse( $provider->supports( 'CAD' ) );
	}

	/**
	 * describe() is handed public configuration and its output lands in a cart
	 * response, so it must never carry a secret.
	 */
	public function test_describe_echoes_only_key_names(): void {
		$described = ( new FakeProvider() )->describe(
			[ 'publishable_key' => 'pk_test_safe' ]
		);

		$encoded = json_encode( $described );

		$this->assertIsString( $encoded );
		$this->assertStringNotContainsString( 'pk_test_safe', $encoded );
		$this->assertSame( [ 'publishable_key' ], $described['public_keys'] );
	}

	/**
	 * @dataProvider amounts
	 */
	public function test_the_fake_provider_is_deterministic( int $minor, PaymentStatus $expected ): void {
		$result = ( new FakeProvider() )->pay( $this->request( $minor ), [] );

		$this->assertSame( $expected, $result->status() );
	}

	/**
	 * @return array<string, array{int, PaymentStatus}>
	 */
	public static function amounts(): array {
		return [
			'ordinary amount' => [ 12500, PaymentStatus::Succeeded ],
			'declines on .99' => [ 1099, PaymentStatus::Failed ],
			'pending on .01'  => [ 1001, PaymentStatus::Pending ],
			'round number'    => [ 1000, PaymentStatus::Succeeded ],
		];
	}

	/**
	 * A declined card is an outcome, not an exception -- throwing would make a
	 * routine decline look like a broken integration.
	 */
	public function test_a_decline_is_a_result_not_an_exception(): void {
		$result = ( new FakeProvider() )->pay( $this->request( 1099 ), [] );

		$this->assertFalse( $result->isSuccessful() );
		$this->assertNotSame( '', $result->message() );
		$this->assertNotSame( '', $result->reference() );
	}

	/**
	 * "Not yet" is a real state: 3-D Secure and redirects end a request
	 * without the money having moved or failed.
	 */
	public function test_pending_is_neither_success_nor_failure(): void {
		$result = ( new FakeProvider() )->pay( $this->request( 1001 ), [] );

		$this->assertTrue( $result->isPending() );
		$this->assertFalse( $result->isSuccessful() );
	}

	/**
	 * A retry of the same attempt must reuse the key, or a double-click
	 * becomes two charges.
	 */
	public function test_the_reference_follows_the_idempotency_key(): void {
		$provider = new FakeProvider();
		$request  = $this->request( 5000 );

		$this->assertSame(
			$provider->pay( $request, [] )->reference(),
			$provider->pay( $request, [] )->reference()
		);
	}

	/**
	 * @dataProvider invalidRequests
	 */
	public function test_payment_requests_are_validated(
		string $connectionUuid,
		int $orderId,
		string $idempotencyKey
	): void {
		$this->expectException( InvalidValueException::class );

		PaymentRequest::create(
			$connectionUuid,
			Money::ofMinor( 1000, CurrencyCode::fromString( 'USD' ) ),
			$orderId,
			'hash',
			$idempotencyKey
		);
	}

	/**
	 * @return array<string, array{string, int, string}>
	 */
	public static function invalidRequests(): array {
		return [
			'no connection'  => [ '  ', 1, 'key' ],
			'no order'       => [ 'c1', 0, 'key' ],
			'negative order' => [ 'c1', -1, 'key' ],
			'no key'         => [ 'c1', 1, '' ],
		];
	}

	/**
	 * A request object is logged and filtered, so it must not be a place a
	 * credential could be found.
	 */
	public function test_a_payment_request_carries_no_credentials(): void {
		$encoded = json_encode(
			[
				'connection' => $this->request( 1000 )->connectionUuid(),
				'metadata'   => $this->request( 1000 )->metadata(),
			]
		);

		$this->assertIsString( $encoded );
		$this->assertStringNotContainsString( 'secret', $encoded );
	}

	public function test_result_factories(): void {
		$this->assertTrue( PaymentResult::succeeded( 'ref' )->isSuccessful() );
		$this->assertTrue( PaymentResult::pending( 'ref' )->isPending() );
		$this->assertSame(
			'declined',
			PaymentResult::failed( 'declined' )->message()
		);
	}

	private function request( int $minor ): PaymentRequest {
		return PaymentRequest::create(
			'c1',
			Money::ofMinor( $minor, CurrencyCode::fromString( 'USD' ) ),
			42,
			'context-hash',
			'idem-key-for-order-42'
		);
	}
}
