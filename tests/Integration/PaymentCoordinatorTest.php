<?php
declare( strict_types=1 );

namespace PRWC\Tests\Integration;

use PRWC\Domain\ConditionAssignment;
use PRWC\Domain\Connection;
use PRWC\Domain\CurrencyCode;
use PRWC\Domain\MatchType;
use PRWC\Domain\PaymentStatus;
use PRWC\Domain\Rule;
use PRWC\Payments\FakeProvider;
use PRWC\Persistence\ConnectionRepository;
use PRWC\Persistence\CredentialStore;
use PRWC\Persistence\RuleRepository;
use PRWC\Platform\WordPress\Checkout\PaymentCoordinator;

/**
 * Exercises the code that decides whose account money lands in.
 *
 * Every other suite in this project is pure PHP. This one is not, because
 * PaymentCoordinator is defined entirely by its interaction with WooCommerce
 * and the database: it reads a real order, re-resolves routing against it,
 * fetches real encrypted credentials, and calls a real provider. Testing that
 * against mocks would test the mocks.
 *
 * @covers \PRWC\Platform\WordPress\Checkout\PaymentCoordinator
 * @covers \PRWC\Platform\WordPress\Routing\RoutingService
 * @covers \PRWC\Platform\WordPress\Routing\ContextFactory
 */
final class PaymentCoordinatorTest extends IntegrationTestCase {

	private PaymentCoordinator $coordinator;

	private ConnectionRepository $connections;

	private RuleRepository $rules;

	private CredentialStore $credentials;

	protected function setUp(): void {
		parent::setUp();

		$this->coordinator = $this->container()->typed( PaymentCoordinator::class );
		$this->connections = $this->container()->typed( ConnectionRepository::class );
		$this->rules       = $this->container()->typed( RuleRepository::class );
		$this->credentials = $this->container()->typed( CredentialStore::class );
	}

	public function test_a_routed_order_is_paid(): void {
		$this->givenDefaultAccount();

		$result = $this->coordinator->pay( $this->makeOrder( '125.00' ) );

		$this->assertSame( PaymentStatus::Succeeded, $result->status() );
		$this->assertStringStartsWith( 'fake_', $result->reference() );
	}

	/**
	 * The whole point of the plugin: the rule, not the default, decides.
	 */
	public function test_a_matching_rule_beats_the_default(): void {
		$default = $this->givenDefaultAccount( 'Default account' );
		$euro    = $this->givenAccount( 'Euro account' );

		$this->givenRule( $euro, 'currency', [ 'currencies' => [ 'EUR' ] ] );

		$order  = $this->makeOrder( '50.00', 'EUR', 'DE' );
		$result = $this->coordinator->pay( $order );

		$this->assertTrue( $result->isSuccessful() );

		$order = wc_get_order( $order->get_id() );
		self::assertNotFalse( $order );

		$this->assertSame(
			$euro,
			$order->get_meta( PaymentCoordinator::META_CONNECTION ),
			'The payment should have been routed by the rule, not the default.'
		);
		$this->assertNotSame( $default, $order->get_meta( PaymentCoordinator::META_CONNECTION ) );
	}

	/**
	 * Where a payment went has to survive the request, or a support question
	 * six weeks later has no answer.
	 */
	public function test_routing_is_recorded_on_the_order(): void {
		$uuid  = $this->givenDefaultAccount();
		$order = $this->makeOrder( '75.00' );

		$this->coordinator->pay( $order );

		$stored = wc_get_order( $order->get_id() );
		self::assertNotFalse( $stored );

		$this->assertSame( $uuid, $stored->get_meta( PaymentCoordinator::META_CONNECTION ) );
		$this->assertNotSame( '', $stored->get_meta( PaymentCoordinator::META_HASH ) );
		$this->assertStringStartsWith( 'fake_', $stored->get_meta( PaymentCoordinator::META_REFERENCE ) );
	}

	/**
	 * Fail closed: with nothing to route to, no payment is attempted.
	 */
	public function test_an_unroutable_order_is_refused(): void {
		$result = $this->coordinator->pay( $this->makeOrder( '10.00' ) );

		$this->assertSame( PaymentStatus::Failed, $result->status() );
		$this->assertNotSame( '', $result->message() );
	}

	/**
	 * A connection whose provider add-on is inactive must not be paid to.
	 */
	public function test_an_unknown_provider_is_refused(): void {
		$this->givenDefaultAccount( 'Ghost account', 'provider-that-does-not-exist' );

		$result = $this->coordinator->pay( $this->makeOrder( '10.00' ) );

		$this->assertSame( PaymentStatus::Failed, $result->status() );
	}

	public function test_a_disabled_account_is_refused(): void {
		$uuid = 'prwc-test-' . uniqid();

		$this->connections->save(
			Connection::create( $uuid, FakeProvider::ID, 'Disabled account', false, true )
		);
		$this->trackConnection( $uuid );

		$result = $this->coordinator->pay( $this->makeOrder( '10.00' ) );

		$this->assertSame( PaymentStatus::Failed, $result->status() );
	}

	/**
	 * The provider cannot settle this currency, so the attempt is refused
	 * before it is made rather than declined after.
	 */
	public function test_an_unsupported_currency_is_refused(): void {
		$this->givenDefaultAccount();

		// CAD is deliberately outside FakeProvider's supported list.
		$result = $this->coordinator->pay( $this->makeOrder( '10.00', 'CAD', 'CA' ) );

		$this->assertSame( PaymentStatus::Failed, $result->status() );
	}

	/**
	 * A decline is an outcome, not an exception, and the order still records
	 * where the attempt was routed.
	 */
	public function test_a_declined_payment_is_a_failed_result(): void {
		$uuid  = $this->givenDefaultAccount();
		$order = $this->makeOrder( '10.99' );

		$result = $this->coordinator->pay( $order );

		$this->assertSame( PaymentStatus::Failed, $result->status() );

		$stored = wc_get_order( $order->get_id() );
		self::assertNotFalse( $stored );
		$this->assertSame( $uuid, $stored->get_meta( PaymentCoordinator::META_CONNECTION ) );
	}

	/**
	 * "Not yet" must not be reported as either success or failure: the
	 * customer is mid-authentication.
	 */
	public function test_a_pending_payment_stays_pending(): void {
		$this->givenDefaultAccount();

		$result = $this->coordinator->pay( $this->makeOrder( '10.01' ) );

		$this->assertSame( PaymentStatus::Pending, $result->status() );
		$this->assertFalse( $result->isSuccessful() );
	}

	/**
	 * Retrying the same attempt must not become two charges.
	 */
	public function test_the_same_order_yields_the_same_reference(): void {
		$this->givenDefaultAccount();
		$order = $this->makeOrder( '42.00' );

		$first  = $this->coordinator->pay( $order );
		$second = $this->coordinator->pay( $order );

		$this->assertSame( $first->reference(), $second->reference() );
	}

	/**
	 * Credentials reach the provider decrypted, having been stored encrypted.
	 * This is the only test that proves the round trip through real storage.
	 */
	public function test_credentials_round_trip_through_encrypted_storage(): void {
		$uuid = $this->givenDefaultAccount();

		$this->credentials->storeSecrets( $uuid, [ 'secret_key' => 'sk_test_integration' ] );

		$this->assertTrue( $this->credentials->hasSecrets( $uuid ) );
		$this->assertSame(
			[ 'secret_key' => 'sk_test_integration' ],
			$this->credentials->secretsFor( $uuid )
		);

		// And the ciphertext in the column is not the plaintext.
		global $wpdb;
		$stored = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT secrets FROM %i WHERE uuid = %s',
				$wpdb->prefix . 'prwc_connections',
				$uuid
			)
		);

		$this->assertIsString( $stored );
		$this->assertStringNotContainsString( 'sk_test_integration', $stored );
		$this->assertStringStartsWith( 'prwc1.', $stored );
	}

	private function givenDefaultAccount(
		string $label = 'Test account',
		string $providerId = FakeProvider::ID
	): string {
		return $this->givenAccount( $label, $providerId, true );
	}

	private function givenAccount(
		string $label = 'Test account',
		string $providerId = FakeProvider::ID,
		bool $isDefault = false
	): string {
		$uuid = 'prwc-test-' . uniqid();

		$this->connections->save(
			Connection::create( $uuid, $providerId, $label, true, $isDefault )
		);
		$this->trackConnection( $uuid );

		return $uuid;
	}

	/**
	 * @param array<string, mixed> $value Condition configuration.
	 */
	private function givenRule( string $connectionUuid, string $conditionId, array $value ): string {
		$uuid = 'prwc-test-rule-' . uniqid();

		$this->rules->save(
			Rule::create(
				$uuid,
				'Test rule',
				0,
				$connectionUuid,
				MatchType::All,
				[ ConditionAssignment::create( $conditionId, $value ) ]
			)
		);
		$this->trackRule( $uuid );

		return $uuid;
	}
}
