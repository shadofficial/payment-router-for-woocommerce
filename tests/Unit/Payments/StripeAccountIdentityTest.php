<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit\Payments;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use PRWC\Payments\Stripe\StripeClient;
use PRWC\Payments\Stripe\StripeProvider;
use PRWC\Payments\Stripe\StripeWebhookVerifier;
use PRWC\Support\Clock\ClockInterface;
use PRWC\Support\Http\HttpClientInterface;
use PRWC\Support\Http\HttpException;
use PRWC\Support\Http\HttpResponse;

/**
 * Asking Stripe whose account a secret key opens.
 *
 * Saving credentials must never depend on the answer, so every way of not
 * getting one has to come back as null rather than an exception.
 *
 * @covers \PRWC\Payments\Stripe\StripeProvider
 * @covers \PRWC\Payments\Stripe\StripeClient
 */
final class StripeAccountIdentityTest extends TestCase {

	private const ACCOUNT = '{"id":"acct_1Nv0FGQ9RKHgCVdK","object":"account","country":"GB","default_currency":"gbp",'
		. '"email":"owner@example.com","settings":{"dashboard":{"display_name":"Acme Store"}},'
		. '"business_profile":{"name":"Acme Store Ltd","support_email":"help@example.com"}}';

	public function test_reads_the_account_the_key_opens(): void {
		$identity = $this->provider( $this->respondWith( self::ACCOUNT ) )
			->identifyAccount( [ 'secret_key' => 'sk_test_123' ] );

		$this->assertNotNull( $identity );
		$this->assertSame( 'acct_1Nv0FGQ9RKHgCVdK', $identity->accountId() );
		$this->assertSame( 'Acme Store', $identity->displayName() );
		$this->assertSame( 'GB', $identity->country() );
		$this->assertSame( 'GBP', $identity->defaultCurrency() );
	}

	public function test_keeps_no_contact_details(): void {
		$identity = $this->provider( $this->respondWith( self::ACCOUNT ) )
			->identifyAccount( [ 'secret_key' => 'sk_test_123' ] );

		$this->assertNotNull( $identity );
		$this->assertStringNotContainsString( '@', (string) json_encode( $identity->toArray() ) );
	}

	public function test_falls_back_to_the_business_name(): void {
		$identity = $this->provider( $this->respondWith( '{"id":"acct_1","business_profile":{"name":"Acme Store Ltd"}}' ) )
			->identifyAccount( [ 'secret_key' => 'sk_test_123' ] );

		$this->assertSame( 'Acme Store Ltd', $identity?->displayName() );
	}

	public function test_an_account_without_a_name_is_still_identified(): void {
		$identity = $this->provider( $this->respondWith( '{"id":"acct_1"}' ) )
			->identifyAccount( [ 'secret_key' => 'sk_test_123' ] );

		$this->assertNotNull( $identity );
		$this->assertSame( 'acct_1', $identity->accountId() );
		$this->assertSame( '', $identity->displayName() );
	}

	public function test_a_restricted_key_without_permission_is_null(): void {
		$body = '{"error":{"type":"invalid_request_error","message":"The provided key does not have the required permissions"}}';

		$this->assertNull(
			$this->provider( $this->respondWith( $body, 403 ) )->identifyAccount( [ 'secret_key' => 'rk_test_123' ] )
		);
	}

	public function test_an_unreachable_stripe_is_null(): void {
		$down = new class() implements HttpClientInterface {
			public function post( string $url, array $fields, array $headers = [] ): HttpResponse {
				throw new HttpException( 'network down' );
			}

			public function get( string $url, array $headers = [] ): HttpResponse {
				throw new HttpException( 'network down' );
			}
		};

		$this->assertNull( $this->provider( $down )->identifyAccount( [ 'secret_key' => 'sk_test_123' ] ) );
	}

	public function test_something_that_is_not_an_account_is_null(): void {
		$this->assertNull(
			$this->provider( $this->respondWith( '{"id":"cus_1","object":"customer"}' ) )
				->identifyAccount( [ 'secret_key' => 'sk_test_123' ] )
		);
	}

	public function test_no_secret_key_means_no_request(): void {
		$spy = $this->spy();

		$this->assertNull( $this->provider( $spy )->identifyAccount( [ 'publishable_key' => 'pk_test_1' ] ) );
		$this->assertSame( '', $spy->url );
	}

	public function test_asks_stripe_for_its_own_account_with_the_secret_key(): void {
		$spy = $this->spy();

		$this->provider( $spy )->identifyAccount( [ 'secret_key' => 'sk_test_123' ] );

		$this->assertSame( 'https://api.stripe.com/v1/account', $spy->url );
		$this->assertSame( 'Bearer sk_test_123', $spy->headers['Authorization'] ?? null );
	}

	/**
	 * @return HttpClientInterface&object{url: string, headers: array<string, string>}
	 */
	private function spy(): HttpClientInterface {
		return new class() implements HttpClientInterface {
			public string $url = '';

			/** @var array<string, string> */
			public array $headers = [];

			public function post( string $url, array $fields, array $headers = [] ): HttpResponse {
				return new HttpResponse( 200, '{}' );
			}

			public function get( string $url, array $headers = [] ): HttpResponse {
				$this->url     = $url;
				$this->headers = $headers;

				return new HttpResponse( 200, '{"id":"acct_1"}' );
			}
		};
	}

	private function provider( HttpClientInterface $http ): StripeProvider {
		return new StripeProvider(
			new StripeClient( $http ),
			new StripeWebhookVerifier(),
			new class() implements ClockInterface {
				public function now(): DateTimeImmutable {
					return new DateTimeImmutable( '2026-01-01 00:00:00' );
				}

				public function timestamp(): int {
					return 1767225600;
				}
			}
		);
	}

	private function respondWith( string $body, int $status = 200 ): HttpClientInterface {
		return new class( $body, $status ) implements HttpClientInterface {
			public function __construct(
				private readonly string $body,
				private readonly int $status
			) {}

			public function post( string $url, array $fields, array $headers = [] ): HttpResponse {
				return new HttpResponse( $this->status, $this->body );
			}

			public function get( string $url, array $headers = [] ): HttpResponse {
				return new HttpResponse( $this->status, $this->body );
			}
		};
	}
}
