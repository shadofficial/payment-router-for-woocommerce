<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit\Payments;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use PRWC\Domain\PaymentStatus;
use PRWC\Payments\Stripe\StripeClient;
use PRWC\Payments\Stripe\StripeProvider;
use PRWC\Payments\Stripe\StripeWebhookVerifier;
use PRWC\Support\Clock\ClockInterface;
use PRWC\Support\Http\HttpClientInterface;
use PRWC\Support\Http\HttpException;
use PRWC\Support\Http\HttpResponse;

/**
 * Asking Stripe how a payment actually ended.
 *
 * This is what stands between "the customer's browser said 3-D Secure worked"
 * and marking an order paid, so the cases that matter most here are the ones
 * where the answer is not a clean yes.
 *
 * @covers \PRWC\Payments\Stripe\StripeProvider
 */
final class StripePaymentStatusTest extends TestCase {

	public function test_reports_a_succeeded_intent_as_paid(): void {
		$provider = $this->provider(
			$this->respondWith( '{"id":"pi_123","status":"succeeded"}' )
		);

		$result = $provider->paymentStatus( 'pi_123', [ 'secret_key' => 'sk_test' ] );

		$this->assertSame( PaymentStatus::Succeeded, $result->status() );
		$this->assertSame( 'pi_123', $result->reference() );
	}

	public function test_reports_an_unfinished_intent_as_pending(): void {
		$provider = $this->provider(
			$this->respondWith( '{"id":"pi_123","status":"requires_action","client_secret":"cs_1"}' )
		);

		$result = $provider->paymentStatus( 'pi_123', [ 'secret_key' => 'sk_test' ] );

		$this->assertSame( PaymentStatus::Pending, $result->status() );
	}

	public function test_reports_a_cancelled_intent_as_failed(): void {
		$provider = $this->provider(
			$this->respondWith( '{"id":"pi_123","status":"canceled"}' )
		);

		$result = $provider->paymentStatus( 'pi_123', [ 'secret_key' => 'sk_test' ] );

		$this->assertSame( PaymentStatus::Failed, $result->status() );
	}

	public function test_reports_a_stripe_error_object_as_failed(): void {
		$provider = $this->provider(
			$this->respondWith( '{"error":{"message":"No such payment_intent"}}', 404 )
		);

		$result = $provider->paymentStatus( 'pi_nope', [ 'secret_key' => 'sk_test' ] );

		$this->assertSame( PaymentStatus::Failed, $result->status() );
	}

	/**
	 * The important one.
	 *
	 * An unreachable Stripe must not fail the order. The customer may well
	 * have paid, and the webhook will settle it; reporting failure here would
	 * mark a paid order failed because of a network blip at our end.
	 */
	public function test_an_unreachable_stripe_leaves_the_payment_pending(): void {
		$provider = $this->provider(
			new class() implements HttpClientInterface {
				public function post( string $url, array $fields, array $headers = [] ): HttpResponse {
					throw new HttpException( 'network down' );
				}

				public function get( string $url, array $headers = [] ): HttpResponse {
					throw new HttpException( 'network down' );
				}
			}
		);

		$result = $provider->paymentStatus( 'pi_123', [ 'secret_key' => 'sk_test' ] );

		$this->assertSame( PaymentStatus::Pending, $result->status() );
		$this->assertSame( 'pi_123', $result->reference() );
	}

	public function test_refuses_without_a_secret_key(): void {
		$provider = $this->provider( $this->respondWith( '{"id":"pi_123","status":"succeeded"}' ) );

		$result = $provider->paymentStatus( 'pi_123', [] );

		$this->assertSame( PaymentStatus::Failed, $result->status() );
	}

	public function test_refuses_without_a_reference(): void {
		$provider = $this->provider( $this->respondWith( '{"id":"pi_123","status":"succeeded"}' ) );

		$result = $provider->paymentStatus( '', [ 'secret_key' => 'sk_test' ] );

		$this->assertSame( PaymentStatus::Failed, $result->status() );
	}

	/**
	 * The reference is what identifies the payment, so it has to reach Stripe
	 * in the URL rather than being dropped or sent as a body field.
	 */
	public function test_asks_stripe_for_the_intent_it_was_given(): void {
		$spy = new class() implements HttpClientInterface {
			public string $url = '';

			/** @var array<string, string> */
			public array $headers = [];

			public function post( string $url, array $fields, array $headers = [] ): HttpResponse {
				return new HttpResponse( 200, '{}' );
			}

			public function get( string $url, array $headers = [] ): HttpResponse {
				$this->url     = $url;
				$this->headers = $headers;

				return new HttpResponse( 200, '{"id":"pi_abc","status":"succeeded"}' );
			}
		};

		$this->provider( $spy )->paymentStatus( 'pi_abc', [ 'secret_key' => 'sk_live_xyz' ] );

		$this->assertStringContainsString( '/payment_intents/pi_abc', $spy->url );
		$this->assertSame( 'Bearer sk_live_xyz', $spy->headers['Authorization'] ?? '' );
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
