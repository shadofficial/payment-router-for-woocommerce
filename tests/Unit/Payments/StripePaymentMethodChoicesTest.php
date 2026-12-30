<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit\Payments;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use PRWC\Contracts\ChoosesPaymentMethods;
use PRWC\Domain\CurrencyCode;
use PRWC\Domain\Money;
use PRWC\Domain\PaymentRequest;
use PRWC\Payments\Stripe\StripeClient;
use PRWC\Payments\Stripe\StripeProvider;
use PRWC\Payments\Stripe\StripeWebhookVerifier;
use PRWC\Support\Clock\ClockInterface;
use PRWC\Support\Http\HttpClientInterface;
use PRWC\Support\Http\HttpException;
use PRWC\Support\Http\HttpResponse;

/**
 * Choosing which of a Stripe account's payment method configurations to use.
 *
 * @covers \PRWC\Payments\Stripe\StripeProvider
 * @covers \PRWC\Payments\Stripe\StripeClient
 */
final class StripePaymentMethodChoicesTest extends TestCase {

	private const LIST = '{"object":"list","data":['
		. '{"id":"pmc_default1","name":"Default","active":true,"is_default":true,"application":null,'
		. '"card":{"available":true},"klarna":{"available":false},"apple_pay":{"available":true}},'
		. '{"id":"pmc_eu1","name":"EU store","active":true,"is_default":false,"application":null,'
		. '"card":{"available":true},"klarna":{"available":true}},'
		. '{"id":"pmc_old1","name":"Retired","active":false,"is_default":false,"application":null,"card":{"available":true}},'
		. '{"id":"pmc_platform1","name":"Some platform","active":true,"is_default":false,"application":"ca_x","card":{"available":true}}'
		. ']}';

	public function test_lists_the_usable_configurations_with_their_methods(): void {
		$choices = $this->provider( $this->respondWith( self::LIST ) )
			->paymentMethodChoices( [ 'secret_key' => 'sk_test_1' ] );

		$this->assertSame(
			[
				[
					'id'      => 'pmc_default1',
					'name'    => 'Default',
					'default' => true,
					'methods' => [ 'card', 'apple_pay' ],
				],
				[
					'id'      => 'pmc_eu1',
					'name'    => 'EU store',
					'default' => false,
					'methods' => [ 'card', 'klarna' ],
				],
			],
			$choices
		);
	}

	public function test_an_error_or_an_unreachable_stripe_is_null(): void {
		$this->assertNull(
			$this->provider( $this->respondWith( '{"error":{"type":"invalid_request_error"}}', 403 ) )
				->paymentMethodChoices( [ 'secret_key' => 'rk_test_1' ] )
		);

		$down = new class() implements HttpClientInterface {
			public function post( string $url, array $fields, array $headers = [] ): HttpResponse {
				throw new HttpException( 'down' );
			}

			public function get( string $url, array $headers = [] ): HttpResponse {
				throw new HttpException( 'down' );
			}
		};

		$this->assertNull( $this->provider( $down )->paymentMethodChoices( [ 'secret_key' => 'sk_test_1' ] ) );
	}

	public function test_no_secret_key_means_no_choices(): void {
		$this->assertNull( $this->provider( $this->respondWith( self::LIST ) )->paymentMethodChoices( [] ) );
	}

	public function test_the_payment_is_created_with_the_chosen_configuration(): void {
		$spy = $this->spy();

		$this->provider( $spy )->pay(
			$this->request(),
			[
				'secret_key'                      => 'sk_test_1',
				ChoosesPaymentMethods::CONFIG_KEY => 'pmc_eu1',
			]
		);

		$this->assertSame( 'pmc_eu1', $spy->fields['payment_method_configuration'] ?? null );
		$this->assertSame( 'true', $spy->fields['automatic_payment_methods[enabled]'] ?? null );
	}

	public function test_without_a_choice_the_account_default_is_used(): void {
		$spy = $this->spy();

		$this->provider( $spy )->pay( $this->request(), [ 'secret_key' => 'sk_test_1' ] );

		$this->assertArrayNotHasKey( 'payment_method_configuration', $spy->fields );
	}

	public function test_a_value_that_is_not_a_configuration_id_is_never_sent(): void {
		$spy = $this->spy();

		$this->provider( $spy )->pay(
			$this->request(),
			[
				'secret_key'                      => 'sk_test_1',
				ChoosesPaymentMethods::CONFIG_KEY => 'pmc_x&amount=1',
			]
		);

		$this->assertArrayNotHasKey( 'payment_method_configuration', $spy->fields );
	}

	public function test_the_browser_is_told_the_same_configuration(): void {
		$provider = $this->provider( $this->respondWith( '{}' ) );

		$this->assertSame(
			'pmc_eu1',
			$provider->describe( [ ChoosesPaymentMethods::CONFIG_KEY => 'pmc_eu1' ] )['payment_method_configuration']
		);
		$this->assertSame( '', $provider->describe( [] )['payment_method_configuration'] );
	}

	/**
	 * @return HttpClientInterface&object{fields: array<string, mixed>}
	 */
	private function spy(): HttpClientInterface {
		return new class() implements HttpClientInterface {
			/** @var array<string, mixed> */
			public array $fields = [];

			public function post( string $url, array $fields, array $headers = [] ): HttpResponse {
				$this->fields = $fields;

				return new HttpResponse( 200, '{"id":"pi_1","status":"requires_payment_method","client_secret":"pi_1_secret_x"}' );
			}

			public function get( string $url, array $headers = [] ): HttpResponse {
				return new HttpResponse( 200, '{}' );
			}
		};
	}

	private function request(): PaymentRequest {
		return PaymentRequest::create(
			'c1',
			Money::ofMinor( 1000, CurrencyCode::fromString( 'EUR' ) ),
			42,
			'context-hash',
			'idem-key-for-order-42'
		);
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
