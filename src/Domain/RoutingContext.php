<?php
declare( strict_types=1 );
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- these
// messages are developer-facing and never reach a response body. The REST layer
// catches domain exceptions and rethrows with literal-only text, and storage
// failures return a generic string, so no value taken from a request is ever
// echoed back; see Rest\InvalidRequestException and the controllers'
// storageError(). What the messages do reach is the log, where esc_html()
// would turn every quote and arrow into an entity and make the record harder
// to read than the failure it describes.
// esc_html() is also unavailable here: this directory is framework-free, and
// bin/verify-architecture.php fails the build on any WordPress call.

namespace PRWC\Domain;

/**
 * Everything the engine is allowed to know about a cart or an order.
 *
 * PUBLIC API. Add-ons receive this, and may add their own data through
 * Hooks::FILTER_ROUTING_CONTEXT for their own conditions to read.
 *
 * Immutable, and deliberately narrow: the engine must be a pure function of
 * this object. If a decision could depend on something not represented here,
 * the simulator in Phase 3 would be able to disagree with live checkout, and a
 * merchant debugging a misrouted order would have nothing to go on.
 *
 * Optional values are genuinely optional. A cart has no billing country until
 * the customer types one, so conditions must cope with null rather than
 * assume a default -- guessing a country here would route real money.
 *
 * @api
 */
final class RoutingContext {

	/**
	 * @param list<int>            $productCategoryIds Category term ids present in the cart.
	 * @param array<string, mixed> $extra              Add-on supplied data, keyed by vendor prefix.
	 */
	private function __construct(
		private readonly ContextOrigin $origin,
		private readonly CurrencyCode $currency,
		private readonly Money $total,
		private readonly ?CountryCode $billingCountry,
		private readonly ?CountryCode $shippingCountry,
		private readonly array $productCategoryIds,
		private readonly int $itemCount,
		private readonly array $extra
	) {}

	/**
	 * @param list<int>            $productCategoryIds Category term ids present in the cart.
	 * @param array<string, mixed> $extra              Add-on supplied data, keyed by vendor prefix.
	 *
	 * @throws InvalidValueException When the total is not in the stated currency.
	 */
	public static function create(
		ContextOrigin $origin,
		CurrencyCode $currency,
		Money $total,
		?CountryCode $billingCountry = null,
		?CountryCode $shippingCountry = null,
		array $productCategoryIds = [],
		int $itemCount = 0,
		array $extra = []
	): self {
		if ( ! $total->currency()->equals( $currency ) ) {
			throw InvalidValueException::currencyMismatch(
				$currency->toString(),
				$total->currency()->toString()
			);
		}

		$categories = array_values( array_unique( $productCategoryIds ) );
		sort( $categories );

		return new self(
			$origin,
			$currency,
			$total,
			$billingCountry,
			$shippingCountry,
			$categories,
			$itemCount,
			$extra
		);
	}

	public function origin(): ContextOrigin {
		return $this->origin;
	}

	public function currency(): CurrencyCode {
		return $this->currency;
	}

	public function total(): Money {
		return $this->total;
	}

	public function billingCountry(): ?CountryCode {
		return $this->billingCountry;
	}

	public function shippingCountry(): ?CountryCode {
		return $this->shippingCountry;
	}

	/**
	 * @return list<int>
	 */
	public function productCategoryIds(): array {
		return $this->productCategoryIds;
	}

	public function itemCount(): int {
		return $this->itemCount;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function extra(): array {
		return $this->extra;
	}

	/**
	 * One add-on supplied value.
	 *
	 * @param string $key     Vendor-prefixed key.
	 * @param mixed  $fallback Returned when the key is absent.
	 *
	 * @return mixed
	 */
	public function extraValue( string $key, mixed $fallback = null ): mixed {
		return array_key_exists( $key, $this->extra ) ? $this->extra[ $key ] : $fallback;
	}

	/**
	 * A copy carrying one additional value.
	 *
	 * @param string $key   Vendor-prefixed key, to avoid collisions between add-ons.
	 * @param mixed  $value Any JSON-serialisable value, so that it survives hashing.
	 *
	 * @throws InvalidValueException When the key is empty.
	 */
	public function withExtra( string $key, mixed $value ): self {
		if ( '' === trim( $key ) ) {
			throw InvalidValueException::emptyValue( 'An extra key' );
		}

		$extra         = $this->extra;
		$extra[ $key ] = $value;

		return new self(
			$this->origin,
			$this->currency,
			$this->total,
			$this->billingCountry,
			$this->shippingCountry,
			$this->productCategoryIds,
			$this->itemCount,
			$extra
		);
	}

	/**
	 * Canonical array form. Key order is stable, so this is hashable.
	 *
	 * @return array<string, mixed>
	 */
	public function toArray(): array {
		return [
			'billing_country'    => null === $this->billingCountry ? null : $this->billingCountry->toString(),
			'currency'           => $this->currency->toString(),
			'extra'              => self::canonicalise( $this->extra ),
			'item_count'         => $this->itemCount,
			'origin'             => $this->origin->value,
			'product_categories' => $this->productCategoryIds,
			'shipping_country'   => null === $this->shippingCountry ? null : $this->shippingCountry->toString(),
			'total_minor'        => $this->total->minorAmount(),
		];
	}

	/**
	 * Fingerprint of the facts this decision was made from.
	 *
	 * Phase 5 compares the hash taken at Elements mount time with one taken
	 * during payment processing. A mismatch means the cart changed under the
	 * customer, and the payment is aborted rather than charged against a
	 * connection chosen for a different basket.
	 *
	 * The origin is excluded on purpose: the same basket must hash identically
	 * whether it arrived as a cart or as the order it became, or every single
	 * payment would look like tampering.
	 *
	 * @throws InvalidValueException When extra data cannot be serialised.
	 */
	public function hash(): string {
		$payload = $this->toArray();
		unset( $payload['origin'] );

		// Not wp_json_encode: this value is hashed, and the two differ on
		// depth limits and on invalid UTF-8, so swapping them would change
		// every hash. PRWC\Domain is also kept free of WordPress functions,
		// which bin/verify-architecture.php enforces.
		$encoded = json_encode( $payload ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode

		if ( false === $encoded ) {
			throw InvalidValueException::notA( 'Serialisable context data', json_last_error_msg() );
		}

		return hash( 'sha256', $encoded );
	}

	/**
	 * Sort nested arrays by key so that hashing is insertion-order independent.
	 *
	 * @param array<array-key, mixed> $value Arbitrary nested data.
	 *
	 * @return array<array-key, mixed>
	 */
	private static function canonicalise( array $value ): array {
		ksort( $value );

		foreach ( $value as $key => $item ) {
			if ( is_array( $item ) ) {
				$value[ $key ] = self::canonicalise( $item );
			}
		}

		return $value;
	}
}

// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
