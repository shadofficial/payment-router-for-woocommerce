<?php
declare( strict_types=1 );

namespace PRWC\Platform\WordPress\Routing;

use WC_Order;
use WC_Product;
use PRWC\Domain\ContextOrigin;
use PRWC\Domain\CountryCode;
use PRWC\Domain\CurrencyCode;
use PRWC\Domain\InvalidValueException;
use PRWC\Domain\Money;
use PRWC\Domain\RoutingContext;
use PRWC\Support\Logging\LoggerInterface;

/**
 * Turns a WooCommerce cart or order into a RoutingContext.
 *
 * @internal
 *
 * This is the only class that knows both WooCommerce's shape and the domain's.
 * Everything downstream sees a RoutingContext and nothing else, which is what
 * lets the engine be a pure function and the simulator be honest.
 *
 * Totals are read as strings, never floats. WooCommerce stores them as
 * strings; casting through a float on the way in would reintroduce exactly the
 * rounding error Money exists to prevent, and a routing rule that fires at
 * "over 100.00" would then depend on binary representation.
 */
final class ContextFactory {

	public function __construct(
		private readonly LoggerInterface $logger
	) {}

	/**
	 * Build from the live cart.
	 *
	 * @return RoutingContext|null Null when there is no usable cart, which is a
	 *                             normal state on a page with no session.
	 */
	public function fromCart(): ?RoutingContext {
		if ( ! function_exists( 'WC' ) ) {
			return null;
		}

		$wc = WC();

		if ( ! isset( $wc->cart ) || null === $wc->cart ) {
			return null;
		}

		try {
			$currency = CurrencyCode::fromString( (string) get_woocommerce_currency() );

			// 'edit' context returns the raw stored value rather than one
			// formatted for display, which would carry a currency symbol and
			// thousands separators.
			$total = Money::fromDecimalString( (string) $wc->cart->get_total( 'edit' ), $currency );
		} catch ( InvalidValueException $error ) {
			$this->logger->warning(
				'Could not read the cart total for routing.',
				[ 'error' => $error->getMessage() ]
			);

			return null;
		}

		$customer = isset( $wc->customer ) ? $wc->customer : null;

		return RoutingContext::create(
			ContextOrigin::Cart,
			$currency,
			$total,
			null === $customer ? null : $this->country( (string) $customer->get_billing_country() ),
			null === $customer ? null : $this->country( (string) $customer->get_shipping_country() ),
			$this->cartCategoryIds( $wc->cart->get_cart() ),
			(int) $wc->cart->get_cart_contents_count()
		);
	}

	/**
	 * Build for one product on its own page: the order it would be, bought
	 * alone.
	 *
	 * Only ever a guess, used to choose which account's pay-later message to
	 * show. The customer may add more to the cart, and the real decision is
	 * made again from the order before any money moves.
	 *
	 * @return RoutingContext|null Null when the price cannot be read.
	 */
	public function fromProduct( WC_Product $product ): ?RoutingContext {
		if ( ! function_exists( 'wc_get_price_to_display' ) || ! function_exists( 'get_woocommerce_currency' ) ) {
			return null;
		}

		try {
			$currency = CurrencyCode::fromString( (string) get_woocommerce_currency() );
			$total    = Money::fromDecimalString(
				wc_format_decimal( (string) wc_get_price_to_display( $product ), wc_get_price_decimals() ),
				$currency
			);
		} catch ( InvalidValueException $error ) {
			$this->logger->warning(
				'Could not read a product price for routing.',
				[
					'product_id' => $product->get_id(),
					'error'      => $error->getMessage(),
				]
			);

			return null;
		}

		$customer = function_exists( 'WC' ) && isset( WC()->customer ) ? WC()->customer : null;

		// Categories live on the parent of a variation.
		$productId = $product->get_parent_id() > 0 ? $product->get_parent_id() : $product->get_id();

		return RoutingContext::create(
			ContextOrigin::Cart,
			$currency,
			$total,
			null === $customer ? null : $this->country( (string) $customer->get_billing_country() ),
			null === $customer ? null : $this->country( (string) $customer->get_shipping_country() ),
			$this->categoriesFor( $productId ),
			1
		);
	}

	/**
	 * Build from a finished order.
	 *
	 * This is the authoritative side of the two-phase routing: the order is
	 * what the customer is actually paying for, and its totals no longer move
	 * underneath the decision.
	 *
	 * @return RoutingContext|null Null when the order cannot be read as one.
	 */
	public function fromOrder( WC_Order $order ): ?RoutingContext {
		try {
			$currency = CurrencyCode::fromString( (string) $order->get_currency() );
			$total    = Money::fromDecimalString( (string) $order->get_total(), $currency );
		} catch ( InvalidValueException $error ) {
			$this->logger->error(
				'Could not read an order total for routing.',
				[
					'order_id' => $order->get_id(),
					'error'    => $error->getMessage(),
				]
			);

			return null;
		}

		return RoutingContext::create(
			ContextOrigin::Order,
			$currency,
			$total,
			$this->country( (string) $order->get_billing_country() ),
			$this->country( (string) $order->get_shipping_country() ),
			$this->orderCategoryIds( $order ),
			$this->orderItemCount( $order )
		);
	}

	/**
	 * A country code, or null when it is not known or not usable.
	 *
	 * An unparsable country is treated as "not known" rather than as an error:
	 * early in checkout most carts genuinely have none, and the conditions
	 * already fail closed on null.
	 */
	private function country( string $raw ): ?CountryCode {
		if ( '' === trim( $raw ) ) {
			return null;
		}

		try {
			return CountryCode::fromString( $raw );
		} catch ( InvalidValueException $error ) {
			unset( $error );

			return null;
		}
	}

	/**
	 * @param array<array-key, mixed> $items Cart contents.
	 *
	 * @return list<int>
	 */
	private function cartCategoryIds( array $items ): array {
		$ids = [];

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			// Parent id for variations: categories live on the parent product,
			// so a variation would otherwise contribute none.
			$productId = (int) ( $item['product_id'] ?? 0 );

			if ( $productId > 0 ) {
				$ids = [ ...$ids, ...$this->categoriesFor( $productId ) ];
			}
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * @return list<int>
	 */
	private function orderCategoryIds( WC_Order $order ): array {
		$ids = [];

		foreach ( $order->get_items() as $item ) {
			if ( ! method_exists( $item, 'get_product_id' ) ) {
				continue;
			}

			$productId = (int) $item->get_product_id();

			if ( $productId > 0 ) {
				$ids = [ ...$ids, ...$this->categoriesFor( $productId ) ];
			}
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * @return list<int>
	 */
	private function categoriesFor( int $productId ): array {
		if ( ! function_exists( 'wc_get_product_term_ids' ) ) {
			return [];
		}

		$terms = wc_get_product_term_ids( $productId, 'product_cat' );

		return is_array( $terms ) ? array_values( array_map( 'intval', $terms ) ) : [];
	}

	private function orderItemCount( WC_Order $order ): int {
		$count = 0;

		foreach ( $order->get_items() as $item ) {
			$count += method_exists( $item, 'get_quantity' ) ? (int) $item->get_quantity() : 1;
		}

		return $count;
	}
}
