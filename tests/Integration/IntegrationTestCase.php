<?php
declare( strict_types=1 );

namespace PRWC\Tests\Integration;

use PHPUnit\Framework\TestCase;
use WC_Order;
use PRWC\Plugin;
use PRWC\Support\Container;

/**
 * Shared setup for tests that touch a real WordPress.
 *
 * Tracks everything it creates and removes it afterwards, in reverse order.
 * These tests run against a development database that belongs to someone, and
 * a suite that leaves orders behind is a suite people stop running.
 */
abstract class IntegrationTestCase extends TestCase {

	/**
	 * @var list<int>
	 */
	private array $orderIds = [];

	/**
	 * @var list<string>
	 */
	private array $connectionUuids = [];

	/**
	 * @var list<string>
	 */
	private array $ruleUuids = [];

	/**
	 * Refuse to run against a store that already routes payments.
	 *
	 * These tests create their own accounts and rules and clean them up, but
	 * they never clear what was already there -- and they cannot, because
	 * deleting a merchant's routing configuration to run a test suite would
	 * be far worse than not running it.
	 *
	 * Left unguarded, pre-existing configuration does two bad things. It
	 * fails tests that assume an empty engine: makeOrder() builds a USD/US
	 * order, which any ordinary rule is likely to match, so an assertion
	 * that nothing routes reports a defect that is really someone else's
	 * data. And far worse, PaymentCoordinator::pay() then reaches a real
	 * provider with the merchant's stored credentials -- a test suite that
	 * charges cards is not a test suite.
	 *
	 * So: skip, loudly, rather than mutate a live store or report nonsense.
	 */
	protected function setUp(): void {
		parent::setUp();

		$connections = $this->container()->typed( \PRWC\Persistence\ConnectionRepository::class );
		$rules       = $this->container()->typed( \PRWC\Persistence\RuleRepository::class );

		$existing = count( $connections->all() ) + count( $rules->all() );

		if ( $existing > 0 ) {
			self::markTestSkipped(
				'This store already has routing configured. These tests need an '
				. 'empty engine: with real rules in place an order they create can '
				. 'match one and reach a real provider. Run them against a clean '
				. 'store, or remove the accounts and rules first.'
			);
		}
	}

	protected function container(): Container {
		$plugin = Plugin::instance();

		if ( null === $plugin ) {
			self::fail( 'The plugin is not booted.' );
		}

		return $plugin->container();
	}

	/**
	 * Register something for removal in tearDown.
	 */
	protected function trackOrder( int $orderId ): void {
		$this->orderIds[] = $orderId;
	}

	protected function trackConnection( string $uuid ): void {
		$this->connectionUuids[] = $uuid;
	}

	protected function trackRule( string $uuid ): void {
		$this->ruleUuids[] = $uuid;
	}

	/**
	 * A minimal paid-for order.
	 *
	 * @param string $total    Order total as a decimal string.
	 * @param string $currency ISO 4217 code.
	 * @param string $country  Billing country, or '' to leave unknown.
	 */
	protected function makeOrder( string $total, string $currency = 'USD', string $country = 'US' ): WC_Order {
		$order = new WC_Order();
		$order->set_currency( $currency );

		if ( '' !== $country ) {
			$order->set_billing_country( $country );
		}

		// set_total() rather than building line items: the engine reads the
		// total, and a line item would pull product fixtures into a test about
		// routing.
		$order->set_total( $total );
		$order->save();

		$this->trackOrder( $order->get_id() );

		return $order;
	}

	protected function tearDown(): void {
		$connections = $this->container()->typed( \PRWC\Persistence\ConnectionRepository::class );
		$rules       = $this->container()->typed( \PRWC\Persistence\RuleRepository::class );

		foreach ( $this->ruleUuids as $uuid ) {
			$rules->delete( $uuid );
		}

		foreach ( $this->connectionUuids as $uuid ) {
			$connections->delete( $uuid );
		}

		foreach ( $this->orderIds as $orderId ) {
			$order = wc_get_order( $orderId );

			if ( $order instanceof WC_Order ) {
				// force_delete: a trashed order would still be in the database
				// when the next run counted rows.
				$order->delete( true );
			}
		}

		$this->orderIds        = [];
		$this->connectionUuids = [];
		$this->ruleUuids       = [];

		// Both repositories memoise per request, and a test process is one
		// very long request.
		$connections->forgetMemo();
		$rules->forgetMemo();

		parent::tearDown();
	}
}
