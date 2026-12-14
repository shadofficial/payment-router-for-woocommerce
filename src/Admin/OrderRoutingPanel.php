<?php
declare( strict_types=1 );

namespace PRWC\Admin;

use WC_Order;
use PRWC\Persistence\ConnectionRepository;
use PRWC\Persistence\RuleRepository;
use PRWC\Platform\WordPress\Checkout\PaymentCoordinator;
use WP_Post;

/**
 * Where an order's money went, on the order screen.
 *
 * @internal
 *
 * The plugin already recorded all of this -- PaymentCoordinator writes the
 * account, the rule and the cart fingerprint to order meta before it calls a
 * provider -- but until now the only way to read it was a database query or
 * the log file. The question it answers, "why did this order settle in that
 * account?", is asked while looking at the order, so the answer belongs on
 * the order.
 *
 * Reads meta and never writes it. Nothing here can change where a payment
 * went; this is a record of a decision already made.
 *
 * Both order screens are supported. wc_get_page_screen_id() resolves to the
 * HPOS screen or the legacy post type depending on which the store runs, and
 * the list column is registered against both sets of hooks, because a store
 * can be switched between them at any time.
 */
final class OrderRoutingPanel {

	private const COLUMN = 'prwc_routed_to';

	public function __construct(
		private readonly ConnectionRepository $connections,
		private readonly RuleRepository $rules
	) {}

	public function register(): void {
		add_action( 'add_meta_boxes', [ $this, 'addMetaBox' ] );

		// HPOS (WooCommerce 7.3+).
		add_filter( 'woocommerce_shop_order_list_table_columns', [ $this, 'addColumn' ] );
		add_action(
			'woocommerce_shop_order_list_table_custom_column',
			[ $this, 'renderHposColumn' ],
			10,
			2
		);

		// Legacy posts table, for stores that have not migrated.
		add_filter( 'manage_edit-shop_order_columns', [ $this, 'addColumn' ] );
		add_action( 'manage_shop_order_posts_custom_column', [ $this, 'renderLegacyColumn' ], 10, 2 );
	}

	public function addMetaBox(): void {
		$screen = function_exists( 'wc_get_page_screen_id' )
			? wc_get_page_screen_id( 'shop-order' )
			: 'shop_order';

		if ( '' === $screen ) {
			return;
		}

		add_meta_box(
			'prwc-order-routing',
			__( 'Payment routing', 'payment-router-for-woocommerce' ),
			[ $this, 'renderMetaBox' ],
			$screen,
			'side',
			'default'
		);
	}

	/**
	 * @param WP_Post|WC_Order $post Order, or the post representing it.
	 */
	public function renderMetaBox( $post ): void {
		$order = $post instanceof WC_Order ? $post : wc_get_order( $post );

		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$summary = $this->summarise( $order );

		if ( ! $summary->wasRouted() ) {
			printf(
				'<p>%s</p>',
				esc_html__(
					'This order was not routed by the payment router.',
					'payment-router-for-woocommerce'
				)
			);

			return;
		}

		$rows = [
			__( 'Account', 'payment-router-for-woocommerce' )    => $this->accountText( $summary ),
			__( 'Decided by', 'payment-router-for-woocommerce' ) => $this->ruleText( $summary ),
		];

		$mode = (string) $order->get_meta( PaymentCoordinator::META_MODE );

		if ( '' !== $mode ) {
			$rows[ __( 'Mode', 'payment-router-for-woocommerce' ) ] = 'live' === $mode
				? __( 'Live', 'payment-router-for-woocommerce' )
				: __( 'Test', 'payment-router-for-woocommerce' );
		}

		// Card, fee and receipt, when the provider gave them. Absent for an
		// order that never reached a charge, and for a provider that reports
		// none -- so each row appears only when it has something to say
		// rather than as a column of dashes.
		$card = $this->cardText( $order );

		if ( '' !== $card ) {
			$rows[ __( 'Card', 'payment-router-for-woocommerce' ) ] = $card;
		}

		foreach (
			[
				'_prwc_fee' => __( 'Provider fee', 'payment-router-for-woocommerce' ),
				'_prwc_net' => __( 'Net to account', 'payment-router-for-woocommerce' ),
			] as $meta => $title
		) {
			$value = (string) $order->get_meta( $meta );

			if ( '' !== $value ) {
				$rows[ $title ] = $value;
			}
		}

		$rows[ __( 'Provider reference', 'payment-router-for-woocommerce' ) ] = '' === $summary->reference()
			? __( 'None recorded', 'payment-router-for-woocommerce' )
			: $summary->reference();

		$charge = (string) $order->get_meta( '_prwc_charge_id' );

		if ( '' !== $charge ) {
			$rows[ __( 'Charge', 'payment-router-for-woocommerce' ) ] = $charge;
		}

		$rows[ __( 'Cart fingerprint', 'payment-router-for-woocommerce' ) ] = '' === $summary->contextHash()
			? '—'
			: $summary->contextHash();

		echo '<ul style="margin:0">';

		foreach ( $rows as $label => $value ) {
			printf(
				'<li style="margin:0 0 8px"><strong>%1$s</strong><br><span>%2$s</span></li>',
				esc_html( (string) $label ),
				esc_html( $value )
			);
		}

		echo '</ul>';

		$receipt = (string) $order->get_meta( '_prwc_receipt_url' );

		if ( '' !== $receipt ) {
			printf(
				'<p style="margin:0 0 8px"><a href="%1$s" target="_blank" rel="noreferrer">%2$s</a></p>',
				esc_url( $receipt ),
				esc_html__( 'View provider receipt', 'payment-router-for-woocommerce' )
			);
		}

		if ( $summary->referencesDeletedConfig() ) {
			printf(
				'<p style="margin:0;color:#8a5700">%s</p>',
				esc_html__(
					'Some of this refers to configuration that has since been deleted, so the names above are reconstructed from identifiers.',
					'payment-router-for-woocommerce'
				)
			);
		}
	}

	/**
	 * The card used, as "Visa ending 4242".
	 *
	 * Both halves are needed to be useful: a brand alone does not identify
	 * which of a customer's cards was charged, and four digits alone do not
	 * say where to look for it.
	 */
	private function cardText( WC_Order $order ): string {
		$brand = (string) $order->get_meta( '_prwc_card_brand' );
		$last4 = (string) $order->get_meta( '_prwc_card_last4' );

		if ( '' === $brand && '' === $last4 ) {
			return '';
		}

		if ( '' === $last4 ) {
			return ucfirst( $brand );
		}

		if ( '' === $brand ) {
			return sprintf(
				/* translators: %s: last four digits. */
				__( 'Ending %s', 'payment-router-for-woocommerce' ),
				$last4
			);
		}

		return sprintf(
			/* translators: 1: card brand, 2: last four digits. */
			__( '%1$s ending %2$s', 'payment-router-for-woocommerce' ),
			ucfirst( $brand ),
			$last4
		);
	}

	/**
	 * The account, named if it still exists and identified if it does not.
	 */
	private function accountText( OrderRoutingSummary $summary ): string {
		$name = $summary->accountName();

		if ( null !== $name ) {
			return $name;
		}

		return sprintf(
			/* translators: %s: account identifier. */
			__( 'Deleted account (%s)', 'payment-router-for-woocommerce' ),
			$summary->accountReference()
		);
	}

	/**
	 * What decided the routing.
	 *
	 * "No rule matched" is phrased positively because it is a normal outcome;
	 * a bare "none" next to an order reads as a fault.
	 */
	private function ruleText( OrderRoutingSummary $summary ): string {
		if ( $summary->usedDefaultAccount() ) {
			return __(
				'No rule matched — used the default account',
				'payment-router-for-woocommerce'
			);
		}

		$name = $summary->ruleName();

		if ( null !== $name ) {
			return $name;
		}

		return sprintf(
			/* translators: %s: rule identifier. */
			__( 'Deleted rule (%s)', 'payment-router-for-woocommerce' ),
			$summary->ruleReference()
		);
	}

	/**
	 * @param mixed $columns Existing columns, keyed by id.
	 *
	 * @return array<string, string>
	 */
	public function addColumn( $columns ): array {
		if ( ! is_array( $columns ) ) {
			return [];
		}

		$out = [];

		// Inserted before the total, which is where the eye already is when
		// the question is about money. Appending would put it after the
		// actions column, where nobody looks.
		foreach ( $columns as $key => $label ) {
			if ( 'order_total' === $key ) {
				$out[ self::COLUMN ] = __( 'Routed to', 'payment-router-for-woocommerce' );
			}

			$out[ $key ] = $label;
		}

		if ( ! isset( $out[ self::COLUMN ] ) ) {
			$out[ self::COLUMN ] = __( 'Routed to', 'payment-router-for-woocommerce' );
		}

		return $out;
	}

	/**
	 * @param string           $column Column being rendered.
	 * @param WC_Order|mixed   $order  Order for this row.
	 */
	public function renderHposColumn( $column, $order ): void {
		if ( self::COLUMN !== $column || ! $order instanceof WC_Order ) {
			return;
		}

		$this->renderCell( $order );
	}

	/**
	 * @param string $column  Column being rendered.
	 * @param mixed  $postId  Post id for this row.
	 */
	public function renderLegacyColumn( $column, $postId ): void {
		if ( self::COLUMN !== $column ) {
			return;
		}

		$order = wc_get_order( $postId );

		if ( $order instanceof WC_Order ) {
			$this->renderCell( $order );
		}
	}

	private function renderCell( WC_Order $order ): void {
		$summary = $this->summarise( $order );

		if ( ! $summary->wasRouted() ) {
			echo '<span aria-hidden="true">&ndash;</span>';

			return;
		}

		echo esc_html( $this->accountText( $summary ) );
	}

	/**
	 * Resolve the identifiers on an order into names.
	 *
	 * Both repositories memoise for the request, so rendering a screen of
	 * orders does not mean a query per row.
	 */
	private function summarise( WC_Order $order ): OrderRoutingSummary {
		$connectionUuid = (string) $order->get_meta( PaymentCoordinator::META_CONNECTION );
		$ruleUuid       = (string) $order->get_meta( PaymentCoordinator::META_RULE );

		$connection = '' === $connectionUuid
			? null
			: $this->connections->findByUuid( $connectionUuid );

		$rule = '' === $ruleUuid ? null : $this->rules->findByUuid( $ruleUuid );

		return new OrderRoutingSummary(
			$connectionUuid,
			null === $connection ? null : $connection->label(),
			$ruleUuid,
			null === $rule ? null : $rule->label(),
			(string) $order->get_meta( PaymentCoordinator::META_REFERENCE ),
			(string) $order->get_meta( PaymentCoordinator::META_HASH )
		);
	}
}
