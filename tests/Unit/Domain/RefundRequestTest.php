<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit\Domain;

use PHPUnit\Framework\TestCase;
use PRWC\Domain\CurrencyCode;
use PRWC\Domain\InvalidValueException;
use PRWC\Domain\Money;
use PRWC\Domain\RefundRequest;

/**
 * @covers \PRWC\Domain\RefundRequest
 */
final class RefundRequestTest extends TestCase {

	/**
	 * The guard that replaced a fallback.
	 *
	 * create() used to derive a key from the payment reference and the amount
	 * when none was given. Two partial refunds of the same amount against one
	 * order then produced the same key, so the provider replayed the first
	 * and silently swallowed the second: one refund paid, two recorded.
	 *
	 * Nothing this class can see distinguishes a retry from a second
	 * deliberate refund, so it refuses to invent one.
	 */
	public function test_refuses_to_be_built_without_an_idempotency_key(): void {
		$this->expectException( InvalidValueException::class );

		RefundRequest::create( 'conn-1', 'pi_123', $this->money( '10.00' ), 1, '' );
	}

	public function test_refuses_a_whitespace_only_idempotency_key(): void {
		$this->expectException( InvalidValueException::class );

		RefundRequest::create( 'conn-1', 'pi_123', $this->money( '10.00' ), 1, '   ' );
	}

	public function test_keeps_the_key_it_was_given(): void {
		$request = RefundRequest::create(
			'conn-1',
			'pi_123',
			$this->money( '10.00' ),
			1,
			'key-abc',
			'duplicate'
		);

		$this->assertSame( 'key-abc', $request->idempotencyKey() );
		$this->assertSame( 'duplicate', $request->reason() );
		$this->assertSame( 'pi_123', $request->paymentReference() );
	}

	/**
	 * Two refunds of the same amount must be able to differ, which is the
	 * whole reason the key is the caller's to supply.
	 */
	public function test_two_refunds_of_the_same_amount_can_carry_different_keys(): void {
		$first  = RefundRequest::create( 'conn-1', 'pi_123', $this->money( '10.00' ), 1, 'refund:91' );
		$second = RefundRequest::create( 'conn-1', 'pi_123', $this->money( '10.00' ), 1, 'refund:92' );

		$this->assertNotSame( $first->idempotencyKey(), $second->idempotencyKey() );
	}

	public function test_refuses_a_refund_of_nothing(): void {
		$this->expectException( InvalidValueException::class );

		RefundRequest::create( 'conn-1', 'pi_123', $this->money( '0.00' ), 1, 'key-abc' );
	}

	private function money( string $amount ): Money {
		return Money::fromDecimalString( $amount, CurrencyCode::fromString( 'USD' ) );
	}
}
