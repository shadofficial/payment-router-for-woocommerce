<?php
declare( strict_types=1 );

namespace PRWC\Platform\WordPress\Checkout;

use WC_Order;
use WC_Payment_Gateway;
use PRWC\Admin\AdminPage;
use PRWC\Contracts\LinksToTransactions;
use PRWC\Contracts\ProviderRegistryInterface;
use PRWC\Domain\PaymentStatus;
use PRWC\Persistence\ConnectionRepository;
use WP_Error;
use PRWC\Plugin;

/**
 * One gateway for every provider.
 *
 * @internal
 *
 * WooCommerce's model is one gateway per payment method; this plugin's whole
 * premise is that the account -- and therefore the provider -- is chosen per
 * cart. So there is a single gateway, and the routing decides what happens
 * behind it. A gateway per connection would put the merchant's account
 * structure in the customer's payment list, which is both confusing and a
 * disclosure.
 *
 * Deliberately not configurable from WooCommerce's own settings screen: its
 * configuration lives on the plugin's admin page, and two screens that both
 * claim to configure routing would disagree.
 */
final class RouterGateway extends WC_Payment_Gateway {

	public const GATEWAY_ID = 'prwc_router';

	public function __construct() {
		$this->id           = self::GATEWAY_ID;
		$this->method_title = __( 'Payment Router', 'payment-router-for-woocommerce' );
		// WooCommerce's Payments list shows this under the title, cut at 130
		// characters, so it says what the method does rather than where it
		// is configured. The settings screen links to that.
		$this->method_description = __(
			'Sends each payment to the right payment account, chosen by your rules on currency, country, order total or product.',
			'payment-router-for-woocommerce'
		);

		// Shown beside the title in WooCommerce → Settings → Payments, which
		// reads this property as an image URL and otherwise draws a grey
		// placeholder. get_icon() below keeps it off the checkout.
		$this->icon = Plugin::instance()?->url( 'assets/images/payment-router.svg' ) ?? '';

		// 'refunds' lets WooCommerce offer the refund controls on the order
		// screen; process_refund() below is what they call.
		//
		// The order-pay bridge: WooCommerce routes an unpaid order's payment
		// through the same gateway, so an order created by an admin, or one
		// abandoned and resumed from the customer's account, settles to the
		// account its own rules select rather than falling outside routing.
		$this->supports = [ 'products', 'refunds' ];

		$this->has_fields = true;

		$this->init_form_fields();
		$this->init_settings();

		// Read, not assigned. `enabled` used to be hardcoded to 'yes', which
		// meant the toggle WooCommerce shows on its Payments screen did
		// nothing: a merchant could switch this off and find it still taking
		// payments. The title and description are the merchant's words for
		// the customer, so they come from settings too.
		$this->enabled     = $this->get_option( 'enabled' );
		$this->title       = $this->get_option( 'title' );
		$this->description = $this->get_option( 'description' );

		// WooCommerce saves a gateway's settings screen by firing this
		// action and nothing else: it never calls process_admin_options()
		// itself. Without the listener, Save reloaded the page with the old
		// values and stored nothing.
		add_action(
			'woocommerce_update_options_payment_gateways_' . $this->id,
			[ $this, 'saveSettings' ]
		);
	}

	/**
	 * The icon shown to the customer at checkout: none.
	 *
	 * WooCommerce's default prints $this->icon beside the method's title on
	 * the classic checkout. That icon is this plugin's mark, which identifies
	 * the method to a merchant and means nothing to a shopper paying by card.
	 * The filter still runs, so a store can add card logos of its own.
	 *
	 * @return string
	 */
	public function get_icon() {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter, applied as WC_Payment_Gateway::get_icon() applies it.
		return apply_filters( 'woocommerce_gateway_icon', '', $this->id );
	}

	/**
	 * Save the settings screen. Hooked by the constructor.
	 *
	 * A wrapper because an action discards its callback's return value, and
	 * process_admin_options() returns one. WooCommerce reports any field that
	 * fails validation on the screen itself, through WC_Admin_Settings.
	 */
	public function saveSettings(): void {
		$this->process_admin_options();
	}

	/**
	 * The settings WooCommerce expects every gateway to have.
	 *
	 * This used to be empty, on the reasoning that routing is configured on
	 * the plugin's own screen. That was right about routing and wrong about
	 * everything else: WooCommerce → Settings → Payments is where merchants
	 * go to turn a method on, rename it, and see what the customer will see,
	 * and a gateway that answers none of those there is a gateway that looks
	 * broken in the one place every merchant checks first.
	 *
	 * Routing still lives on its own screen, and is linked to rather than
	 * duplicated. Two screens that both claim to configure routing would
	 * eventually disagree.
	 */
	public function init_form_fields(): void {
		$this->form_fields = [
			'enabled'           => [
				'title'   => __( 'Enable/Disable', 'payment-router-for-woocommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Enable routed payments', 'payment-router-for-woocommerce' ),
				// Enabled by default, unusually for a gateway, because this
				// plugin exists for nothing else -- installing it is the
				// opt-in. It is safe because the method hides itself when no
				// account can serve the cart, so "enabled" never means
				// "offered when it cannot work".
				'default' => 'yes',
			],
			'title'             => [
				'title'       => __( 'Title', 'payment-router-for-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'What the customer sees at checkout.', 'payment-router-for-woocommerce' ),
				'default'     => __( 'Card', 'payment-router-for-woocommerce' ),
				'desc_tip'    => true,
			],
			'description'       => [
				'title'       => __( 'Description', 'payment-router-for-woocommerce' ),
				'type'        => 'textarea',
				'description' => __( 'Shown under the title at checkout. Leave empty for none.', 'payment-router-for-woocommerce' ),
				'default'     => '',
				'desc_tip'    => true,
			],
			'appearance'        => [
				'title' => __( 'Payment form', 'payment-router-for-woocommerce' ),
				'type'  => 'title',
			],
			'payment_layout'    => [
				'title'       => __( 'Layout', 'payment-router-for-woocommerce' ),
				'type'        => 'select',
				'description' => __( 'How the payment methods are arranged when an account offers more than one.', 'payment-router-for-woocommerce' ),
				'default'     => GatewaySettings::LAYOUT_TABS,
				'options'     => [
					GatewaySettings::LAYOUT_TABS      => __( 'Tabs', 'payment-router-for-woocommerce' ),
					GatewaySettings::LAYOUT_ACCORDION => __( 'List', 'payment-router-for-woocommerce' ),
				],
				'desc_tip'    => true,
			],
			'pay_later'         => [
				'title'       => __( 'Pay-later messages', 'payment-router-for-woocommerce' ),
				'type'        => 'title',
				'description' => __( 'Tell customers they can pay in instalments, for example with Klarna, Afterpay or Affirm. A message is shown only when the account the order would go to offers one of these for that price, currency and country.', 'payment-router-for-woocommerce' ),
			],
			'pay_later_product' => [
				'title'   => __( 'Product pages', 'payment-router-for-woocommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Show under the price', 'payment-router-for-woocommerce' ),
				'default' => 'no',
			],
			'pay_later_cart'    => [
				'title'   => __( 'Cart page', 'payment-router-for-woocommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Show above the checkout button', 'payment-router-for-woocommerce' ),
				'default' => 'no',
			],
			'routing'           => [
				'title'       => __( 'Routing', 'payment-router-for-woocommerce' ),
				'type'        => 'title',
				'description' => sprintf(
					/* translators: %s: link to the Payment Router screen. */
					__( 'Accounts, rules and credentials are configured on the %s screen.', 'payment-router-for-woocommerce' ),
					sprintf(
						'<a href="%1$s">%2$s</a>',
						esc_url( admin_url( 'admin.php?page=' . AdminPage::MENU_SLUG ) ),
						esc_html__( 'Payment Router', 'payment-router-for-woocommerce' )
					)
				),
			],
		];
	}

	/**
	 * Take the payment.
	 *
	 * Thin by intent. Everything that decides anything lives in
	 * PaymentCoordinator, which re-resolves routing against this order,
	 * checks it still matches the cart that was quoted, and only then calls a
	 * provider.
	 *
	 * @param int $order_id Order being paid for.
	 *
	 * @return array<string, mixed>
	 */
	public function process_payment( $order_id ): array {
		$order = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order ) {
			return $this->fail( __( 'That order could not be found.', 'payment-router-for-woocommerce' ) );
		}

		$plugin = Plugin::instance();

		if ( null === $plugin ) {
			return $this->fail( __( 'The payment router is not available.', 'payment-router-for-woocommerce' ) );
		}

		$result = $plugin->container()
			->typed( PaymentCoordinator::class )
			->pay( $order );

		if ( PaymentStatus::Failed === $result->status() ) {
			return $this->fail( $result->message() );
		}

		if ( PaymentStatus::Pending === $result->status() ) {
			// The customer still has something to do. The client secret goes
			// back for the browser to finish with; it is scoped to this one
			// intent and is not a credential for the merchant's account.
			$context = $result->context();

			// Everything in this array reaches the block checkout as
			// `payment_details`, because StoreApi\Legacy merges the whole
			// gateway result into it. Note that PaymentResult::set_payment_details()
			// casts every value with (string) -- so `true` would arrive as
			// "1" and an array would not survive at all. The values below are
			// strings already, so what the client reads is what is written
			// here rather than whatever PHP's cast produced.
			//
			// 'success' rather than 'pending' is deliberate: the block
			// checkout waits for onCheckoutSuccess to resolve before
			// redirecting, and that is where authentication is completed. The
			// order is not marked paid until the provider confirms it, via
			// /checkout/confirm or a webhook.
			return [
				'result'               => 'success',
				'redirect'             => $this->get_return_url( $order ),
				'prwc_requires_action' => '1',
				'prwc_client_secret'   => is_string( $context['client_secret'] ?? null )
					? $context['client_secret']
					: '',
				// What the client needs to ask for confirmation afterwards.
				// The key is the shopper's proof that the order is theirs; it
				// is already in the redirect URL on the next line.
				'prwc_order_id'        => (string) $order->get_id(),
				'prwc_order_key'       => (string) $order->get_order_key(),
			];
		}

		// Succeeded. payment_complete() moves the order out of pending and
		// reduces stock exactly once, even if this runs twice.
		$order->payment_complete( $result->reference() );

		// The note every established gateway leaves. Order notes are where a
		// merchant reconstructs what happened to an order months later, and
		// a payment that appears there only as a status change tells them
		// nothing about which account took it.
		$order->add_order_note(
			sprintf(
				/* translators: %s: provider's payment reference. */
				__( 'Payment approved. Provider reference: %s', 'payment-router-for-woocommerce' ),
				$result->reference()
			)
		);

		if ( function_exists( 'WC' ) && isset( WC()->cart ) ) {
			WC()->cart->empty_cart();
		}

		return [
			'result'   => 'success',
			'redirect' => $this->get_return_url( $order ),
		];
	}

	/**
	 * Where WooCommerce should link the transaction id.
	 *
	 * WooCommerce turns the id on the order screen into a link when a
	 * gateway returns one -- the convention every established gateway
	 * follows, and the reason a merchant can get from an order to the
	 * payment in one click rather than copying an id into a search box.
	 *
	 * The default implementation uses a fixed $view_transaction_url with a
	 * placeholder, which cannot work here: the URL depends on which provider
	 * took the payment and whether it was in test or live mode, both of
	 * which are per order. So the provider is asked, and a provider with no
	 * dashboard simply does not implement the capability.
	 *
	 * @param WC_Order $order Order being viewed.
	 *
	 * @return string URL, or '' for no link.
	 */
	public function get_transaction_url( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return '';
		}

		$reference = (string) $order->get_transaction_id();

		if ( '' === $reference ) {
			return '';
		}

		$plugin = Plugin::instance();

		if ( null === $plugin ) {
			return '';
		}

		$container  = $plugin->container();
		$connection = $container->typed( ConnectionRepository::class )
			->findByUuid( (string) $order->get_meta( PaymentCoordinator::META_CONNECTION ) );

		if ( null === $connection ) {
			return '';
		}

		$provider = $container->typed( ProviderRegistryInterface::class )
			->get( $connection->providerId() );

		if ( ! $provider instanceof LinksToTransactions ) {
			return '';
		}

		return $provider->transactionUrl(
			$reference,
			(string) $order->get_meta( PaymentCoordinator::META_MODE )
		);
	}

	/**
	 * Refund through the account that was charged.
	 *
	 * Routing is deliberately not consulted: RefundCoordinator reads the
	 * connection recorded on the order. Returning WP_Error rather than false
	 * puts the reason in front of the merchant instead of a bare "refund
	 * failed".
	 *
	 * @param int        $order_id Order to refund.
	 * @param float|null $amount   Amount, or null for the full order total.
	 * @param string     $reason   Merchant-supplied note.
	 *
	 * @return bool|WP_Error
	 */
	public function process_refund( $order_id, $amount = null, $reason = '' ) {
		$order = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order ) {
			return new WP_Error( 'prwc_no_order', __( 'That order could not be found.', 'payment-router-for-woocommerce' ) );
		}

		$plugin = Plugin::instance();

		if ( null === $plugin ) {
			return new WP_Error( 'prwc_unavailable', __( 'The payment router is not available.', 'payment-router-for-woocommerce' ) );
		}

		// WooCommerce hands the amount as a float. It is formatted back to a
		// decimal string at the store's own precision before it reaches Money,
		// which parses exactly -- the float never becomes an amount.
		$decimal = null === $amount
			? (string) $order->get_total()
			: wc_format_decimal( $amount, wc_get_price_decimals() );

		$result = $plugin->container()
			->typed( RefundCoordinator::class )
			->refund( $order, (string) $decimal, (string) $reason );

		if ( ! $result->isSuccessful() ) {
			return new WP_Error(
				'prwc_refund_failed',
				'' === $result->message()
					? __( 'The refund could not be completed.', 'payment-router-for-woocommerce' )
					: $result->message()
			);
		}

		$order->add_order_note(
			sprintf(
				/* translators: %s: provider's refund reference. */
				__( 'Refunded through the payment router. Provider reference: %s', 'payment-router-for-woocommerce' ),
				$result->reference()
			)
		);

		return true;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function fail( string $message ): array {
		wc_add_notice(
			'' === $message
				? __( 'The payment could not be completed.', 'payment-router-for-woocommerce' )
				: $message,
			'error'
		);

		// 'messages' is what the classic checkout reads. The block checkout
		// does NOT: StoreApi\Legacy checks for 'message', singular, and
		// otherwise falls back to converting notices into the API error. So
		// the wc_add_notice() above is what actually surfaces this text at a
		// block checkout, and removing it as duplication would replace every
		// payment error with a generic one.
		return [
			'result'   => 'failure',
			'messages' => $message,
		];
	}
}
