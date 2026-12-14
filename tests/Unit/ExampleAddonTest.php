<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit;

use Acme\Pay\AcmeProvider;
use Acme\Pay\CustomerTierCondition;
use PHPUnit\Framework\TestCase;
use PRWC\Contracts\ConditionInterface;
use PRWC\Contracts\DescribesCredentials;
use PRWC\Contracts\PaymentProviderInterface;
use PRWC\Contracts\SupportsRefunds;
use PRWC\Domain\ContextOrigin;
use PRWC\Domain\CurrencyCode;
use PRWC\Domain\MatchType;
use PRWC\Domain\Money;
use PRWC\Domain\RoutingContext;
use PRWC\Domain\Rule;
use PRWC\Domain\ConditionAssignment;
use PRWC\Domain\TraceOutcome;
use PRWC\Routing\ConditionRegistry;
use PRWC\Routing\RuleEvaluator;

/**
 * The reference add-on, held to the contract it advertises.
 *
 * examples/acme-pay is documentation that compiles, and this is what keeps it
 * honest. A sample add-on that has quietly stopped matching the API is worse
 * than none: it is the first thing a third-party developer copies.
 *
 * Two things are asserted, and the first matters more:
 *
 *   1. The example imports nothing outside PRWC\Contracts and PRWC\Domain. If
 *      it ever needs to, the public API has a gap, and that is a design
 *      decision to make deliberately rather than discover after release.
 *   2. The example actually works when run through the real engine.
 *
 * @covers \PRWC\Routing\RuleEvaluator
 */
final class ExampleAddonTest extends TestCase {

	/**
	 * Autoloaded through composer.json's autoload-dev, not required by hand,
	 * so static analysis sees the example too -- otherwise the one directory
	 * whose whole job is to stay in step with the API would be the one
	 * directory nothing checked.
	 */
	private const EXAMPLE_DIR = '/examples/acme-pay';

	/**
	 * The boundary test.
	 *
	 * Everything an add-on may rely on lives in two namespaces. Anything else
	 * is marked @internal and can change in any release, so an example that
	 * reached for it would be teaching people to write add-ons that break.
	 */
	public function test_the_example_imports_only_public_api(): void {
		$root      = dirname( __DIR__, 2 ) . self::EXAMPLE_DIR;
		$offenders = [];

		foreach ( $this->phpFilesIn( $root ) as $file ) {
			$source = (string) file_get_contents( $file );

			preg_match_all( '/^use\s+(PRWC\\\\[^;\s]+)/m', $source, $matches );

			foreach ( $matches[1] as $imported ) {
				if ( 1 === preg_match( '/^PRWC\\\\(Contracts|Domain)\\\\/', $imported ) ) {
					continue;
				}

				$offenders[] = basename( $file ) . ' imports ' . $imported;
			}
		}

		$this->assertSame(
			[],
			$offenders,
			"The example add-on reached outside the public API:\n  - "
				. implode( "\n  - ", $offenders )
		);
	}

	public function test_the_example_provider_satisfies_the_contracts_it_claims(): void {
		$provider = new AcmeProvider();

		$this->assertInstanceOf( PaymentProviderInterface::class, $provider );
		$this->assertInstanceOf( DescribesCredentials::class, $provider );
		$this->assertInstanceOf( SupportsRefunds::class, $provider );

		// describe() is handed public configuration and must never surface a
		// secret; the example's own field list says which is which.
		$described = $provider->describe( [ 'merchant_id' => 'm_1' ] );

		$this->assertSame( 'm_1', $described['merchant_id'] ?? null );
		$this->assertArrayNotHasKey( 'api_key', $described );
	}

	/**
	 * The three-state return, exercised through the real evaluator.
	 *
	 * A guest cart has no tier. The rule must come back as *unevaluatable*,
	 * not as "did not match" -- those are different answers to a merchant
	 * asking why a rule never fires, and the distinction is the reason
	 * ConditionInterface::evaluate() returns ?bool rather than bool.
	 */
	public function test_an_unanswerable_condition_is_unevaluatable_not_unmatched(): void {
		$evaluator = $this->evaluatorWithExampleCondition();

		$result = $evaluator->evaluate(
			$this->ruleRequiringTier( 'gold' ),
			$this->context( [] )
		);

		$this->assertFalse( $result->isMatch() );
		$this->assertSame( TraceOutcome::Unevaluatable, $result->outcome() );
	}

	public function test_a_matching_tier_matches(): void {
		$result = $this->evaluatorWithExampleCondition()->evaluate(
			$this->ruleRequiringTier( 'gold' ),
			$this->context( [ 'customer_tier' => 'gold' ] )
		);

		$this->assertTrue( $result->isMatch() );
	}

	public function test_a_different_tier_is_a_definite_no_match(): void {
		$result = $this->evaluatorWithExampleCondition()->evaluate(
			$this->ruleRequiringTier( 'gold' ),
			$this->context( [ 'customer_tier' => 'bronze' ] )
		);

		$this->assertFalse( $result->isMatch() );
		$this->assertSame( TraceOutcome::NotMatched, $result->outcome() );
	}

	private function evaluatorWithExampleCondition(): RuleEvaluator {
		$registry = new ConditionRegistry();
		$registry->register( new CustomerTierCondition() );

		$this->assertInstanceOf(
			ConditionInterface::class,
			$registry->get( 'acme_customer_tier' )
		);

		return new RuleEvaluator( $registry );
	}

	private function ruleRequiringTier( string $tier ): Rule {
		return Rule::create(
			'rule-1',
			'Gold customers',
			0,
			'conn-1',
			MatchType::All,
			[ ConditionAssignment::create( 'acme_customer_tier', [ 'tiers' => [ $tier ] ] ) ]
		);
	}

	/**
	 * @param array<string, mixed> $extra Facts other plugins put on the context.
	 */
	private function context( array $extra ): RoutingContext {
		$currency = CurrencyCode::fromString( 'USD' );

		return RoutingContext::create(
			ContextOrigin::Cart,
			$currency,
			Money::fromDecimalString( '50.00', $currency ),
			null,
			null,
			[],
			1,
			$extra
		);
	}

	/**
	 * @return list<string>
	 */
	private function phpFilesIn( string $directory ): array {
		$found = [];

		/** @var iterable<\SplFileInfo> $iterator */
		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $directory, \FilesystemIterator::SKIP_DOTS )
		);

		foreach ( $iterator as $file ) {
			if ( 'php' === $file->getExtension() ) {
				$found[] = $file->getPathname();
			}
		}

		sort( $found );

		return $found;
	}
}
