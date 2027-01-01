<?php
declare( strict_types=1 );

namespace PRWC\Platform\WordPress\Storefront;

use WC_Product;
use PRWC\Contracts\ProviderRegistryInterface;
use PRWC\Domain\RoutingContext;
use PRWC\Persistence\ConnectionRepository;
use PRWC\Persistence\CredentialStore;
use PRWC\Platform\WordPress\Checkout\GatewaySettings;
use PRWC\Platform\WordPress\Routing\ContextFactory;
use PRWC\Platform\WordPress\Routing\RoutingService;

/**
 * Pay-later messages ("Pay in 4 interest-free payments with Klarna") on
 * product and cart pages.
 *
 * @internal
 *
 * The message has to come from the account the order would actually go to:
 * each Stripe account has its own payment methods, and promising Klarna on a
 * product whose orders route to an account without it would be a promise the
 * checkout cannot keep. So the account is chosen exactly as checkout would
 * choose it, and the message is drawn with that account's publishable key.
 * Stripe then shows only methods that account has turned on and that suit the
 * price, currency and the customer's country, and nothing at all otherwise.
 *
 * The decision here is a preview. Nothing is paid on it, and checkout decides
 * again from the real order.
 *
 * Only the publishable key, an amount, a currency and a country code reach the
 * page. No secret, and nothing that identifies the customer.
 */
final class PayLaterMessages {

	private const HANDLE = 'prwc-pay-later';

	/**
	 * The only provider whose messaging script ships with this plugin.
	 */
	private const PROVIDER = 'stripe';

	/**
	 * The one element render() builds, for wp_kses().
	 */
	private const ALLOWED_HTML = [
		'div' => [
			'class'              => true,
			'data-prwc-source'   => true,
			'data-prwc-key'      => true,
			'data-prwc-amount'   => true,
			'data-prwc-currency' => true,
			'data-prwc-exponent' => true,
			'data-prwc-country'  => true,
		],
	];

	private bool $productShown = false;

	public function __construct(
		private readonly ContextFactory $contexts,
		private readonly RoutingService $routing,
		private readonly ConnectionRepository $connections,
		private readonly CredentialStore $credentials,
		private readonly ProviderRegistryInterface $providers,
		private readonly string $pluginFile,
		private readonly string $version
	) {}

	public function register(): void {
		$settings = GatewaySettings::load();

		// A message for a payment method the checkout will not offer.
		if ( ! $settings->enabled() ) {
			return;
		}

		if ( $settings->showsPayLater( GatewaySettings::PAY_LATER_PRODUCT ) ) {
			// Classic product template: under the price, which is at 10.
			add_action( 'woocommerce_single_product_summary', [ $this, 'renderProduct' ], 11 );
			// Block product template: after the main product's price block.
			add_filter( 'render_block_woocommerce/product-price', [ $this, 'afterPriceBlock' ], 10, 2 );
		}

		if ( $settings->showsPayLater( GatewaySettings::PAY_LATER_CART ) ) {
			add_action( 'woocommerce_proceed_to_checkout', [ $this, 'renderCart' ], 5 );
			add_filter( 'render_block_woocommerce/proceed-to-checkout-block', [ $this, 'beforeCheckoutBlock' ] );
		}
	}

	public function renderProduct(): void {
		global $product;

		if ( $this->productShown || ! $product instanceof WC_Product ) {
			return;
		}

		$this->productShown = true;

		echo wp_kses( $this->render( $this->contexts->fromProduct( $product ), 'product' ), self::ALLOWED_HTML );
	}

	/**
	 * @param mixed $content The block's HTML.
	 * @param mixed $block   The parsed block.
	 */
	public function afterPriceBlock( $content, $block ): string {
		$content = is_string( $content ) ? $content : '';

		// Only the product the page is about. The same block draws every
		// price in a related-products grid, where a message under each one
		// would be noise.
		$main = is_array( $block ) && ! empty( $block['attrs']['isDescendentOfSingleProductTemplate'] );

		if ( ! $main || $this->productShown || ! function_exists( 'is_product' ) || ! is_product() ) {
			return $content;
		}

		$product = wc_get_product( get_queried_object_id() );

		if ( ! $product instanceof WC_Product ) {
			return $content;
		}

		$this->productShown = true;

		return $content . $this->render( $this->contexts->fromProduct( $product ), 'product' );
	}

	public function renderCart(): void {
		echo wp_kses( $this->render( $this->contexts->fromCart(), 'cart' ), self::ALLOWED_HTML );
	}

	/**
	 * The block cart changes without reloading, so the container carries no
	 * account or amount: the script reads both from the cart as it updates,
	 * where the routing decision already rides.
	 *
	 * @param mixed $content The block's HTML.
	 */
	public function beforeCheckoutBlock( $content ): string {
		$content = is_string( $content ) ? $content : '';

		if ( ! $this->enqueue() ) {
			return $content;
		}

		return sprintf(
			'<div class="prwc-pay-later" data-prwc-source="cart-block" data-prwc-country="%s"></div>',
			esc_attr( $this->storeCountry() )
		) . $content;
	}

	/**
	 * The container for one message, or nothing when no message can be shown.
	 */
	private function render( ?RoutingContext $context, string $source ): string {
		if ( null === $context ) {
			return '';
		}

		$key = $this->publishableKeyFor( $context );

		if ( null === $key || ! $this->enqueue() ) {
			return '';
		}

		$currency = $context->currency();
		$country  = $context->billingCountry() ?? $context->shippingCountry();

		return sprintf(
			'<div class="prwc-pay-later" data-prwc-source="%1$s" data-prwc-key="%2$s" data-prwc-amount="%3$d" data-prwc-currency="%4$s" data-prwc-exponent="%5$d" data-prwc-country="%6$s"></div>',
			esc_attr( $source ),
			esc_attr( $key ),
			$context->total()->minorAmount(),
			esc_attr( $currency->toString() ),
			$currency->exponent(),
			esc_attr( null === $country ? $this->storeCountry() : $country->toString() )
		);
	}

	/**
	 * The store's own country, for when the customer's is not known yet.
	 *
	 * Without a country Stripe guesses one from the visitor's IP address, and
	 * a guess it does not support is an error rather than no message. Most
	 * shoppers buy from the country the store sells in, so it is the better
	 * guess, and Stripe still shows nothing where no offer applies.
	 */
	private function storeCountry(): string {
		$country = function_exists( 'WC' ) ? WC()->countries->get_base_country() : '';

		return is_string( $country ) && 1 === preg_match( '/^[A-Z]{2}$/', $country ) ? $country : '';
	}

	/**
	 * The publishable key of the account this order would go to, when that
	 * account can show a message.
	 */
	private function publishableKeyFor( RoutingContext $context ): ?string {
		$decision = $this->routing->decide( $context );

		if ( ! $decision->isRouted() ) {
			return null;
		}

		$uuid       = (string) $decision->connectionUuid();
		$connection = $this->connections->findByUuid( $uuid );
		$provider   = null === $connection ? null : $this->providers->get( $connection->providerId() );

		if ( null === $provider ) {
			return null;
		}

		$described = $provider->describe( $this->credentials->publicConfigFor( $uuid ) );

		$key = $described['publishable_key'] ?? '';

		if ( self::PROVIDER !== ( $described['provider'] ?? '' ) || ! is_string( $key ) ) {
			return null;
		}

		return 1 === preg_match( '/^pk_(test|live)_[A-Za-z0-9]{1,255}$/', $key ) ? $key : null;
	}

	/**
	 * Load the messaging script once. False when it was never built.
	 */
	private function enqueue(): bool {
		if ( wp_script_is( self::HANDLE, 'enqueued' ) ) {
			return true;
		}

		$base  = plugin_dir_path( $this->pluginFile ) . 'assets/messages/build/';
		$asset = $base . 'index.asset.php';

		if ( ! is_readable( $asset ) ) {
			return false;
		}

		$manifest = require $asset;
		$manifest = is_array( $manifest ) ? $manifest : [];

		wp_enqueue_script(
			self::HANDLE,
			plugin_dir_url( $this->pluginFile ) . 'assets/messages/build/index.js',
			is_array( $manifest['dependencies'] ?? null ) ? $manifest['dependencies'] : [],
			is_string( $manifest['version'] ?? null ) ? $manifest['version'] : $this->version,
			true
		);

		return true;
	}
}
