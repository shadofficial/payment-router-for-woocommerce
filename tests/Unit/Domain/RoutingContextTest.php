<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit\Domain;

use PHPUnit\Framework\TestCase;
use PRWC\Domain\ContextOrigin;
use PRWC\Domain\CountryCode;
use PRWC\Domain\CurrencyCode;
use PRWC\Domain\InvalidValueException;
use PRWC\Domain\Money;
use PRWC\Domain\RoutingContext;

/**
 * @covers \PRWC\Domain\RoutingContext
 * @covers \PRWC\Domain\ContextOrigin
 */
final class RoutingContextTest extends TestCase {

	public function test_exposes_what_it_was_built_with(): void {
		$context = $this->context( [ 'categories' => [ 7, 3, 7 ] ] );

		$this->assertSame( 'USD', $context->currency()->toString() );
		$this->assertSame( 5000, $context->total()->minorAmount() );
		$this->assertSame( 'US', $context->billingCountry()?->toString() );
		$this->assertSame( ContextOrigin::Cart, $context->origin() );

		// Deduplicated and sorted, so two carts with the same contents hash
		// identically regardless of the order items were added in.
		$this->assertSame( [ 3, 7 ], $context->productCategoryIds() );
	}

	/**
	 * A total in a different currency than the context claims is a programming
	 * error upstream, and would make every amount condition meaningless.
	 */
	public function test_total_must_match_the_stated_currency(): void {
		$this->expectException( InvalidValueException::class );
		$this->expectExceptionMessageMatches( '/different currencies/' );

		RoutingContext::create(
			ContextOrigin::Cart,
			CurrencyCode::fromString( 'USD' ),
			Money::ofMinor( 5000, CurrencyCode::fromString( 'EUR' ) )
		);
	}

	public function test_hash_is_stable_for_identical_facts(): void {
		$this->assertSame( $this->context()->hash(), $this->context()->hash() );
	}

	/**
	 * @dataProvider significantChanges
	 *
	 * @param array<string, mixed> $overrides Fields to change.
	 */
	public function test_hash_changes_when_the_facts_change( array $overrides ): void {
		$this->assertNotSame( $this->context()->hash(), $this->context( $overrides )->hash() );
	}

	/**
	 * @return array<string, array{array<string, mixed>}>
	 */
	public static function significantChanges(): array {
		return [
			'total'      => [ [ 'total' => 5001 ] ],
			'currency'   => [ [ 'currency' => 'EUR' ] ],
			'country'    => [ [ 'billing' => 'CA' ] ],
			'categories' => [ [ 'categories' => [ 9 ] ] ],
			'item count' => [ [ 'items' => 3 ] ],
		];
	}

	/**
	 * The same basket hashes the same whether it arrives as a cart or as the
	 * order it became -- otherwise the Phase 5 guard would read every single
	 * payment as tampering.
	 */
	public function test_origin_is_excluded_from_the_hash(): void {
		$this->assertSame(
			$this->context( [ 'origin' => ContextOrigin::Cart ] )->hash(),
			$this->context( [ 'origin' => ContextOrigin::Order ] )->hash()
		);
	}

	public function test_extra_data_is_insertion_order_independent(): void {
		$one = $this->context()->withExtra( 'acme_tier', 'gold' )->withExtra( 'acme_region', 'emea' );
		$two = $this->context()->withExtra( 'acme_region', 'emea' )->withExtra( 'acme_tier', 'gold' );

		$this->assertSame( $one->hash(), $two->hash() );
	}

	public function test_extra_data_participates_in_the_hash(): void {
		$this->assertNotSame(
			$this->context()->hash(),
			$this->context()->withExtra( 'acme_tier', 'gold' )->hash()
		);
	}

	public function test_extra_values_are_readable(): void {
		$context = $this->context()->withExtra( 'acme_tier', 'gold' );

		$this->assertSame( 'gold', $context->extraValue( 'acme_tier' ) );
		$this->assertSame( 'none', $context->extraValue( 'acme_missing', 'none' ) );
		$this->assertSame( [ 'acme_tier' => 'gold' ], $context->extra() );
	}

	public function test_with_extra_does_not_mutate_the_original(): void {
		$original = $this->context();
		$original->withExtra( 'acme_tier', 'gold' );

		$this->assertSame( [], $original->extra() );
	}

	public function test_empty_extra_key_is_rejected(): void {
		$this->expectException( InvalidValueException::class );

		$this->context()->withExtra( '  ', 'value' );
	}

	public function test_unknown_country_is_null_rather_than_guessed(): void {
		$context = RoutingContext::create(
			ContextOrigin::Cart,
			CurrencyCode::fromString( 'USD' ),
			Money::ofMinor( 100, CurrencyCode::fromString( 'USD' ) )
		);

		$this->assertNull( $context->billingCountry() );
		$this->assertNull( $context->shippingCountry() );
	}

	/**
	 * @param array<string, mixed> $overrides Fields to change.
	 */
	private function context( array $overrides = [] ): RoutingContext {
		$currency = CurrencyCode::fromString( $overrides['currency'] ?? 'USD' );

		return RoutingContext::create(
			$overrides['origin'] ?? ContextOrigin::Cart,
			$currency,
			Money::ofMinor( $overrides['total'] ?? 5000, $currency ),
			CountryCode::fromString( $overrides['billing'] ?? 'US' ),
			null,
			$overrides['categories'] ?? [ 7 ],
			$overrides['items'] ?? 2
		);
	}
}
