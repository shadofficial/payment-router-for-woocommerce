<?php
declare( strict_types=1 );

namespace PRWC\Tests\Integration;

use PRWC\Contracts\ProviderRegistryInterface;
use PRWC\Domain\Connection;
use PRWC\Domain\PaymentStatus;
use PRWC\Payments\FakeProvider;
use PRWC\Persistence\ConnectionRepository;
use PRWC\Persistence\CredentialStore;
use PRWC\Platform\WordPress\Checkout\PaymentCoordinator;
use PRWC\Platform\WordPress\Checkout\ProvisionalDecisionStore;
use PRWC\Platform\WordPress\Routing\RoutingService;
use PRWC\Support\Logging\LoggerInterface;

/**
 * The second half of two-phase routing.
 *
 * A decision is made against a cart, which keeps moving, and the payment
 * happens later against an order. This guard is what notices when those two
 * describe different baskets. Getting it wrong means charging an amount the
 * customer was never shown, against an account chosen for a different cart --
 * so each branch is exercised here rather than reasoned about.
 *
 * @covers \PRWC\Platform\WordPress\Checkout\PaymentCoordinator
 */
final class ContextHashGuardTest extends IntegrationTestCase {

	/**
	 * The ordinary case: the order still describes the cart that was quoted.
	 */
	public function test_a_matching_hash_allows_the_payment(): void {
		$this->givenDefaultAccount();
		$order = $this->makeOrder( '125.00' );

		// Measure what the order hashes to, as the cart response would have.
		$routing  = $this->container()->typed( RoutingService::class );
		$decision = $routing->decideForOrder( $order );

		self::assertNotNull( $decision );

		$result = $this->coordinatorWith( new StubDecisionStore( $decision->contextHash() ) )
			->pay( $order );

		$this->assertSame( PaymentStatus::Succeeded, $result->status() );
	}

	/**
	 * The case this whole mechanism exists for: the cart changed underneath
	 * the customer, so the payment is aborted rather than taken.
	 */
	public function test_a_stale_hash_aborts_the_payment(): void {
		$this->givenDefaultAccount();
		$order = $this->makeOrder( '125.00' );

		$result = $this->coordinatorWith(
			new StubDecisionStore( 'a-hash-from-a-different-basket' )
		)->pay( $order );

		$this->assertSame( PaymentStatus::Failed, $result->status() );
		$this->assertStringContainsString( 'cart changed', $result->message() );
	}

	/**
	 * Documented behaviour, and the one that would be easy to get wrong in the
	 * paranoid direction: with nothing recorded there is nothing to compare,
	 * and refusing every such payment would break legitimate checkouts --
	 * an order placed in a session that has since been cleared, for instance --
	 * to defend against a change that cannot be detected anyway. The
	 * order-side decision is still authoritative.
	 */
	public function test_an_absent_hash_does_not_block_the_payment(): void {
		$this->givenDefaultAccount();

		$result = $this->coordinatorWith( new StubDecisionStore( null ) )
			->pay( $this->makeOrder( '125.00' ) );

		$this->assertSame( PaymentStatus::Succeeded, $result->status() );
	}

	/**
	 * A changed total must not slip past: the total is part of the hash.
	 */
	public function test_changing_the_total_invalidates_the_hash(): void {
		$this->givenDefaultAccount();
		$order = $this->makeOrder( '125.00' );

		$routing  = $this->container()->typed( RoutingService::class );
		$decision = $routing->decideForOrder( $order );

		self::assertNotNull( $decision );
		$quoted = $decision->contextHash();

		// The customer adds something after the quote was made.
		$order->set_total( '175.00' );
		$order->save();

		$result = $this->coordinatorWith( new StubDecisionStore( $quoted ) )->pay( $order );

		$this->assertSame( PaymentStatus::Failed, $result->status() );
		$this->assertStringContainsString( 'cart changed', $result->message() );
	}

	private function coordinatorWith( ProvisionalDecisionStore $store ): PaymentCoordinator {
		$container = $this->container();

		return new PaymentCoordinator(
			$container->typed( RoutingService::class ),
			$container->typed( ConnectionRepository::class ),
			$container->typed( CredentialStore::class ),
			$container->typed( ProviderRegistryInterface::class ),
			$store,
			$container->typed( LoggerInterface::class )
		);
	}

	private function givenDefaultAccount(): string {
		$uuid = 'prwc-test-' . uniqid();

		$this->container()->typed( ConnectionRepository::class )->save(
			Connection::create( $uuid, FakeProvider::ID, 'Guard test account', true, true )
		);
		$this->trackConnection( $uuid );

		return $uuid;
	}
}
