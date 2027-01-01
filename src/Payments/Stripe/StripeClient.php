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

namespace PRWC\Payments\Stripe;

use PRWC\Support\Http\HttpClientInterface;
use PRWC\Support\Http\HttpException;
use PRWC\Support\Http\HttpResponse;

/**
 * The subset of the Stripe API this plugin uses.
 *
 * @internal
 *
 * Hand-rolled against the HTTP API rather than using stripe-php. That library
 * is excellent and large, and every byte of it would be prefixed by PHP-Scoper
 * into each release. What is needed here is two endpoints and a form-encoded
 * POST. If the surface grows past what fits in this file, revisit the
 * decision -- but it should be a decision, not a default.
 *
 * API version is pinned. Stripe rolls its API forward and an unpinned
 * integration changes behaviour on their schedule rather than ours, which for
 * payment code is not a trade worth making.
 */
final class StripeClient {

	private const BASE_URL = 'https://api.stripe.com/v1';

	/**
	 * Pinned deliberately. Raise it as a considered change, with a read of the
	 * upgrade notes, never incidentally.
	 */
	private const API_VERSION = '2024-06-20';

	public function __construct(
		private readonly HttpClientInterface $http
	) {}

	/**
	 * Create a PaymentIntent.
	 *
	 * The deferred-intent flow: the intent is created server-side at payment
	 * time, after routing has been re-resolved against the real order, so a
	 * stale client-side decision can never determine which account is charged.
	 *
	 * @param string               $secretKey      Connection's secret key.
	 * @param int                  $amountMinor    Amount in the currency's smallest unit.
	 * @param string               $currency       ISO 4217 code.
	 * @param string               $idempotencyKey Stable across retries of one attempt.
	 * @param array<string, mixed> $metadata       Stored against the intent.
	 * @param string|null          $paymentMethodConfiguration The set of methods to offer; null for the account's default.
	 *
	 * @return array<string, mixed> Decoded PaymentIntent.
	 *
	 * @throws StripeException When Stripe is unreachable or unintelligible.
	 */
	public function createPaymentIntent(
		string $secretKey,
		int $amountMinor,
		string $currency,
		string $idempotencyKey,
		array $metadata = [],
		?string $paymentMethodConfiguration = null
	): array {
		$fields = [
			'amount'                             => $amountMinor,
			'currency'                           => strtolower( $currency ),
			// Lets the merchant decide which methods to offer from the Stripe
			// dashboard rather than this plugin hard-coding a list it would
			// then have to maintain.
			'automatic_payment_methods[enabled]' => 'true',
		];

		// Which of the account's sets of methods to offer. Must match the one
		// the browser's Payment Element was mounted with, or the customer
		// could pick a method this intent will not accept.
		if ( null !== $paymentMethodConfiguration ) {
			$fields['payment_method_configuration'] = $paymentMethodConfiguration;
		}

		foreach ( $metadata as $key => $value ) {
			if ( is_scalar( $value ) ) {
				$fields[ 'metadata[' . $key . ']' ] = (string) $value;
			}
		}

		return $this->decode(
			$this->request( 'POST', '/payment_intents', $secretKey, $fields, $idempotencyKey )
		);
	}

	/**
	 * Read a PaymentIntent back.
	 *
	 * Used after the customer completes authentication, when the plugin needs
	 * Stripe's word on the outcome rather than the browser's.
	 *
	 * @return array<string, mixed> Decoded PaymentIntent.
	 *
	 * @throws StripeException When Stripe is unreachable or unintelligible.
	 */
	public function retrievePaymentIntent( string $secretKey, string $intentId ): array {
		// The charge, and the balance transaction behind it, expanded in the
		// same call. Those carry the card used and what Stripe actually took
		// in fees -- the figures a merchant reconciles against a payout --
		// and fetching them separately would be two more round trips during
		// a checkout the customer is waiting on.
		$path = '/payment_intents/' . rawurlencode( $intentId )
			. '?expand[]=latest_charge.balance_transaction';

		return $this->decode( $this->request( 'GET', $path, $secretKey ) );
	}

	/**
	 * The account's payment method configurations: the named sets of
	 * methods it can offer, with which of them each currently shows.
	 *
	 * @return array<string, mixed> Decoded list, or a decoded error.
	 *
	 * @throws StripeException When Stripe is unreachable or unintelligible.
	 */
	public function listPaymentMethodConfigurations( string $secretKey ): array {
		return $this->decode( $this->request( 'GET', '/payment_method_configurations?limit=100', $secretKey ) );
	}

	/**
	 * The account a secret key belongs to.
	 *
	 * Stripe's Account object for the key's own account. Read once, when a
	 * merchant saves credentials, so the admin can show Stripe's name and id
	 * for it. A restricted key without the Account read permission gets an
	 * error object back, which the caller treats as "cannot say".
	 *
	 * @return array<string, mixed> Decoded Account, or a Stripe error object.
	 *
	 * @throws StripeException When Stripe is unreachable or unintelligible.
	 */
	public function retrieveAccount( string $secretKey ): array {
		return $this->decode( $this->request( 'GET', '/account', $secretKey ) );
	}

	/**
	 * Refund a charge.
	 *
	 * The payment intent is named rather than the charge: Stripe resolves it,
	 * and the intent id is what this plugin stored when it took the payment.
	 *
	 * @param string $secretKey      Connection's secret key.
	 * @param string $intentId       PaymentIntent to refund against.
	 * @param int    $amountMinor    Amount in the currency's smallest unit.
	 * @param string $idempotencyKey Stable across retries of one refund.
	 * @param string $reason         One of Stripe's accepted reasons, or empty.
	 *
	 * @return array<string, mixed> Decoded Refund.
	 *
	 * @throws StripeException When Stripe is unreachable or unintelligible.
	 */
	public function createRefund(
		string $secretKey,
		string $intentId,
		int $amountMinor,
		string $idempotencyKey,
		string $reason = ''
	): array {
		$fields = [
			'payment_intent' => $intentId,
			'amount'         => $amountMinor,
		];

		// Stripe accepts only three reasons and rejects anything else, so a
		// merchant's free-text note is not forwarded here. It stays on the
		// WooCommerce order, where it is readable.
		if ( in_array( $reason, [ 'duplicate', 'fraudulent', 'requested_by_customer' ], true ) ) {
			$fields['reason'] = $reason;
		}

		return $this->decode(
			$this->request( 'POST', '/refunds', $secretKey, $fields, $idempotencyKey )
		);
	}

	/**
	 * @param array<string, mixed> $fields Request body.
	 *
	 * @throws StripeException When the request cannot be completed.
	 */
	private function request(
		string $method,
		string $path,
		string $secretKey,
		array $fields = [],
		?string $idempotencyKey = null
	): HttpResponse {
		$headers = [
			'Authorization'  => 'Bearer ' . $secretKey,
			'Stripe-Version' => self::API_VERSION,
		];

		if ( null !== $idempotencyKey ) {
			// Stripe replays the original response for a repeated key, so a
			// customer double-clicking Pay cannot create two intents.
			$headers['Idempotency-Key'] = $idempotencyKey;
		}

		try {
			return 'GET' === $method
				? $this->http->get( self::BASE_URL . $path, $headers )
				: $this->http->post( self::BASE_URL . $path, $fields, $headers );
		} catch ( HttpException $error ) {
			throw StripeException::unreachable( $error->getMessage() );
		}
	}

	/**
	 * @return array<string, mixed>
	 *
	 * @throws StripeException When the body is not a Stripe object.
	 */
	private function decode( HttpResponse $response ): array {
		$payload = $response->json();

		if ( [] === $payload ) {
			throw StripeException::malformed();
		}

		return $payload;
	}
}

// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
