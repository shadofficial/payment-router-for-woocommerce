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

namespace PRWC\Rest;

use PRWC\Domain\ContextOrigin;
use PRWC\Domain\CountryCode;
use PRWC\Domain\CurrencyCode;
use PRWC\Domain\InvalidValueException;
use PRWC\Domain\Money;
use PRWC\Domain\RoutingContext;

/**
 * Builds a RoutingContext from a simulator request body.
 *
 * @internal
 *
 * Pure, so the mapping is testable without WordPress, and strict, because the
 * simulator's only value is that it agrees with checkout. A payload this class
 * quietly repaired -- defaulting an absent currency, rounding an over-precise
 * total -- would produce a decision the real cart would not reproduce, which is
 * worse than no simulator at all.
 *
 * The origin is always Cart. An order-shaped simulation would need a real
 * order, and inventing one would let the simulator claim an authority it does
 * not have.
 */
final class SimulationRequest {

	/**
	 * @param array<string, mixed> $payload Decoded request body.
	 *
	 * @throws InvalidRequestException When the payload does not describe a cart.
	 */
	public function toContext( array $payload ): RoutingContext {
		$currency = $this->currency( $payload );

		try {
			return RoutingContext::create(
				ContextOrigin::Cart,
				$currency,
				$this->total( $payload, $currency ),
				$this->country( $payload, 'billing_country' ),
				$this->country( $payload, 'shipping_country' ),
				$this->categoryIds( $payload ),
				$this->itemCount( $payload ),
				$this->extra( $payload )
			);
		} catch ( InvalidValueException $error ) {
			// The domain message is deliberately dropped rather than forwarded:
			// it embeds the offending value, and an error response that
			// reflects input back is a shape worth not having even in JSON.
			// Every field has its own specific error above; this is a backstop
			// for combinations, such as a total whose currency disagrees with
			// the stated one.
			unset( $error );

			throw InvalidRequestException::badField(
				'payload',
				'internally consistent: the total must be in the stated currency'
			);
		}
	}

	/**
	 * @param array<string, mixed> $payload Decoded request body.
	 *
	 * @throws InvalidRequestException When absent or not a currency code.
	 */
	private function currency( array $payload ): CurrencyCode {
		$raw = $payload['currency'] ?? null;

		if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
			throw InvalidRequestException::missingField( 'currency' );
		}

		try {
			return CurrencyCode::fromString( $raw );
		} catch ( InvalidValueException $error ) {
			unset( $error );

			throw InvalidRequestException::badField( 'currency', 'a three-letter ISO 4217 code' );
		}
	}

	/**
	 * @param array<string, mixed> $payload Decoded request body.
	 *
	 * @throws InvalidRequestException When absent, or not representable in the currency.
	 */
	private function total( array $payload, CurrencyCode $currency ): Money {
		$raw = $payload['total'] ?? null;

		// Integers are accepted because JSON renders a round number as one.
		// Floats are not: 19.99 arriving as a float has already lost the
		// precision this plugin exists to preserve.
		if ( is_int( $raw ) ) {
			$raw = (string) $raw;
		}

		if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
			throw InvalidRequestException::missingField( 'total' );
		}

		try {
			return Money::fromDecimalString( $raw, $currency );
		} catch ( InvalidValueException $error ) {
			unset( $error );

			throw InvalidRequestException::badField(
				'total',
				sprintf( 'a decimal amount with at most %d decimal places', $currency->exponent() )
			);
		}
	}

	/**
	 * @param array<string, mixed> $payload Decoded request body.
	 * @param string               $field   Which country field to read.
	 *
	 * @throws InvalidRequestException When present but not a country code.
	 */
	private function country( array $payload, string $field ): ?CountryCode {
		$raw = $payload[ $field ] ?? null;

		// Absent and empty both mean "not known yet", which is a real state for
		// a cart and must stay distinguishable from a bad value.
		if ( null === $raw || '' === $raw ) {
			return null;
		}

		if ( ! is_string( $raw ) ) {
			throw InvalidRequestException::badField( $field, 'a two-letter ISO 3166-1 code' );
		}

		try {
			return CountryCode::fromString( $raw );
		} catch ( InvalidValueException $error ) {
			unset( $error );

			throw InvalidRequestException::badField( $field, 'a two-letter ISO 3166-1 code' );
		}
	}

	/**
	 * @param array<string, mixed> $payload Decoded request body.
	 *
	 * @return list<int>
	 *
	 * @throws InvalidRequestException When present but not a list of term ids.
	 */
	private function categoryIds( array $payload ): array {
		$raw = $payload['product_category_ids'] ?? [];

		if ( ! is_array( $raw ) ) {
			throw InvalidRequestException::badField( 'product_category_ids', 'an array of term ids' );
		}

		$ids = [];

		foreach ( $raw as $item ) {
			if ( ! is_int( $item ) && ! ( is_string( $item ) && 1 === preg_match( '/^\d+$/', $item ) ) ) {
				throw InvalidRequestException::badField( 'product_category_ids', 'an array of term ids' );
			}

			$ids[] = (int) $item;
		}

		return $ids;
	}

	/**
	 * @param array<string, mixed> $payload Decoded request body.
	 *
	 * @throws InvalidRequestException When present but not a non-negative integer.
	 */
	private function itemCount( array $payload ): int {
		$raw = $payload['item_count'] ?? 0;

		if ( is_string( $raw ) && 1 === preg_match( '/^\d+$/', $raw ) ) {
			$raw = (int) $raw;
		}

		if ( ! is_int( $raw ) || $raw < 0 ) {
			throw InvalidRequestException::badField( 'item_count', 'a non-negative integer' );
		}

		return $raw;
	}

	/**
	 * @param array<string, mixed> $payload Decoded request body.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidRequestException When present but not an object.
	 */
	private function extra( array $payload ): array {
		$raw = $payload['extra'] ?? [];

		if ( ! is_array( $raw ) ) {
			throw InvalidRequestException::badField( 'extra', 'an object of add-on supplied values' );
		}

		$extra = [];

		foreach ( $raw as $key => $value ) {
			if ( ! is_string( $key ) || '' === trim( $key ) ) {
				throw InvalidRequestException::badField( 'extra', 'an object with non-empty string keys' );
			}

			$extra[ $key ] = $value;
		}

		return $extra;
	}
}

// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
