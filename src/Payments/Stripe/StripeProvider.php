<?php
declare( strict_types=1 );

namespace PRWC\Payments\Stripe;

use PRWC\Contracts\ChoosesPaymentMethods;
use PRWC\Contracts\DescribesCredentials;
use PRWC\Contracts\IdentifiesAccounts;
use PRWC\Contracts\LinksToTransactions;
use PRWC\Contracts\PaymentProviderInterface;
use PRWC\Contracts\SupportsPaymentStatus;
use PRWC\Contracts\SupportsRefunds;
use PRWC\Contracts\SupportsWebhooks;
use PRWC\Domain\AccountIdentity;
use PRWC\Domain\CurrencyCode;
use PRWC\Domain\InvalidValueException;
use PRWC\Domain\Money;
use PRWC\Domain\PaymentRequest;
use PRWC\Domain\PaymentResult;
use PRWC\Domain\RefundRequest;
use PRWC\Domain\RefundResult;
use PRWC\Domain\WebhookEvent;
use PRWC\Domain\WebhookEventType;
use PRWC\Support\Clock\ClockInterface;

/**
 * Stripe, as a routable payment provider.
 *
 * @internal
 *
 * One instance serves every connection. The account to charge is decided per
 * payment, by the router, and arrives as the credentials argument -- which is
 * the whole point of the plugin. A provider that held a key as state could
 * only ever serve one account.
 *
 * Framework-free by layering rule, so everything WordPress-shaped (HTTP,
 * logging) arrives through a constructor argument.
 */
final class StripeProvider implements PaymentProviderInterface, ChoosesPaymentMethods, DescribesCredentials, IdentifiesAccounts, LinksToTransactions, SupportsPaymentStatus, SupportsRefunds, SupportsWebhooks {

	public const ID = 'stripe';

	public function __construct(
		private readonly StripeClient $client,
		private readonly StripeWebhookVerifier $verifier,
		private readonly ClockInterface $clock
	) {}

	public function id(): string {
		return self::ID;
	}

	public function label(): string {
		return 'Stripe';
	}

	/**
	 * Stripe settles far more currencies than are worth listing, and the list
	 * depends on the account. Anything with a well-formed code is accepted
	 * here and judged by Stripe, which is the only authority on what a given
	 * account can actually take.
	 */
	public function supports( string $currency ): bool {
		return 1 === preg_match( '/^[A-Za-z]{3}$/', $currency );
	}

	/**
	 * @return array<string, array{label: string, secret: bool, required: bool, help: string}>
	 */
	public function credentialFields(): array {
		return [
			'secret_key'      => [
				'label'    => 'Secret key',
				'secret'   => true,
				'required' => true,
				'help'     => 'Starts with sk_ or rk_. Found under Developers → API keys.',
			],
			'publishable_key' => [
				'label'    => 'Publishable key',
				// Public by design: the browser needs it to mount Elements.
				// Marking it secret would encrypt a value that has to be sent
				// to every shopper anyway.
				'secret'   => false,
				'required' => true,
				'help'     => 'Starts with pk_. Safe to expose; the browser needs it at checkout.',
			],
			'webhook_secret'  => [
				'label'    => 'Webhook signing secret',
				'secret'   => true,
				// Not required to take a payment, but without it this account
				// cannot confirm one that completes asynchronously.
				'required' => false,
				'help'     => 'Starts with whsec_. Created when you add the webhook endpoint below.',
			],
		];
	}

	/**
	 * @param array<string, mixed> $publicConfig Non-secret connection configuration.
	 *
	 * @return array<string, mixed>
	 */
	public function describe( array $publicConfig ): array {
		$publishable = $publicConfig['publishable_key'] ?? '';

		return [
			'provider'                     => self::ID,
			'label'                        => $this->label(),
			// Elements needs this at mount time, and it changes per connection
			// -- which is exactly why it rides on the cart response and the
			// client re-mounts when connection_uuid changes.
			'publishable_key'              => is_string( $publishable ) ? $publishable : '',
			// The set of methods Elements should offer, matching the one the
			// PaymentIntent will be created with. Empty: the default.
			'payment_method_configuration' => self::choice( $publicConfig[ self::CONFIG_KEY ] ?? null ) ?? '',
			'account_label'                => is_string( $publicConfig['account_label'] ?? null )
				? $publicConfig['account_label']
				: '',
		];
	}

	/**
	 * Ask Stripe which account the secret key opens.
	 *
	 * Keeps the id, the name the account shows on its dashboard (or its
	 * public business name when that is unset), its country and its default
	 * currency. The account's email and owner details are in the same
	 * response and are left there: they are personal data, and identifying
	 * the account does not need them.
	 *
	 * @param array<string, mixed> $credentials Decrypted credentials for one key set.
	 */
	public function identifyAccount( array $credentials ): ?AccountIdentity {
		$secretKey = $credentials['secret_key'] ?? null;

		if ( ! is_string( $secretKey ) || '' === trim( $secretKey ) ) {
			return null;
		}

		try {
			$account = $this->client->retrieveAccount( trim( $secretKey ) );
		} catch ( StripeException $error ) {
			unset( $error );

			// Unreachable or unintelligible. The caller logs that the details
			// could not be read; the message itself is not needed for that.
			return null;
		}

		$id = $account['id'] ?? null;

		if ( isset( $account['error'] ) || ! is_string( $id ) || ! str_starts_with( $id, 'acct_' ) ) {
			// An error object: a wrong key, or a restricted key without the
			// Account read permission.
			return null;
		}

		$name = self::path( $account, 'settings', 'dashboard', 'display_name' );

		if ( '' === $name ) {
			$name = self::path( $account, 'business_profile', 'name' );
		}

		$country  = $account['country'] ?? null;
		$currency = $account['default_currency'] ?? null;

		try {
			return AccountIdentity::create(
				$id,
				$name,
				is_string( $country ) ? $country : null,
				is_string( $currency ) ? $currency : null
			);
		} catch ( InvalidValueException $error ) {
			unset( $error );

			return null;
		}
	}

	/**
	 * The account's payment method configurations that can be used.
	 *
	 * Inactive ones are left out -- Stripe refuses a payment that names one
	 * -- and so are those a Connect platform manages for its own app, which
	 * belong to that platform rather than to this store.
	 *
	 * @param array<string, mixed> $credentials Decrypted credentials for one key set.
	 *
	 * @return list<array{id: string, name: string, default: bool, methods: list<string>}>|null
	 */
	public function paymentMethodChoices( array $credentials ): ?array {
		$secretKey = $credentials['secret_key'] ?? null;

		if ( ! is_string( $secretKey ) || '' === trim( $secretKey ) ) {
			return null;
		}

		try {
			$list = $this->client->listPaymentMethodConfigurations( trim( $secretKey ) );
		} catch ( StripeException $error ) {
			unset( $error );

			// Unreachable or unintelligible; the admin says it could not
			// load the list, and nothing is stored.
			return null;
		}

		if ( isset( $list['error'] ) || ! is_array( $list['data'] ?? null ) ) {
			return null;
		}

		$choices = [];

		foreach ( $list['data'] as $configuration ) {
			if ( ! is_array( $configuration ) ) {
				continue;
			}

			$id = self::choice( $configuration['id'] ?? null );

			if ( null === $id || true !== ( $configuration['active'] ?? false ) || is_string( $configuration['application'] ?? null ) ) {
				continue;
			}

			$methods = [];

			foreach ( $configuration as $key => $value ) {
				// Each method is an object whose `available` says whether
				// customers see it with this configuration.
				if ( is_string( $key ) && is_array( $value ) && true === ( $value['available'] ?? null ) ) {
					$methods[] = $key;
				}
			}

			$name = $configuration['name'] ?? '';

			$choices[] = [
				'id'      => $id,
				'name'    => is_string( $name ) ? mb_substr( $name, 0, 100 ) : '',
				'default' => true === ( $configuration['is_default'] ?? false ),
				'methods' => $methods,
			];
		}

		return $choices;
	}

	/**
	 * A payment method configuration id, or null if the value is not one.
	 *
	 * @param mixed $value Candidate id.
	 */
	private static function choice( mixed $value ): ?string {
		return is_string( $value ) && 1 === preg_match( '/^pmc_[A-Za-z0-9]{1,100}$/', $value ) ? $value : null;
	}

	/**
	 * A string nested inside a decoded Stripe object, or empty.
	 *
	 * @param array<string, mixed> $data Decoded object.
	 * @param string               ...$keys Path to follow.
	 */
	private static function path( array $data, string ...$keys ): string {
		$value = $data;

		foreach ( $keys as $key ) {
			if ( ! is_array( $value ) || ! array_key_exists( $key, $value ) ) {
				return '';
			}

			$value = $value[ $key ];
		}

		return is_string( $value ) ? $value : '';
	}

	/**
	 * @param array<string, mixed> $credentials Decrypted credentials for the routed connection.
	 */
	public function pay( PaymentRequest $request, array $credentials ): PaymentResult {
		$secretKey = $credentials['secret_key'] ?? null;

		if ( ! is_string( $secretKey ) || '' === trim( $secretKey ) ) {
			// Configuration, not a decline. Surfaced as a failure because
			// there is nothing a customer can do, and logged upstream so a
			// merchant can see which account is unconfigured.
			return PaymentResult::failed( 'This payment method is not fully configured.' );
		}

		$amount = $request->amount();

		// No arithmetic here, deliberately. Stripe wants the amount in the
		// currency's smallest unit -- 1250 for 12.50 USD, and 1250 for 1250
		// JPY, which has no minor unit at all. Money already stores exactly
		// that, because CurrencyCode carries each currency's exponent. Any
		// multiplication at this point would be the bug it looks like a fix
		// for: a x100 charge on every zero-decimal currency.
		$minor = $amount->minorAmount();

		if ( $minor <= 0 ) {
			return PaymentResult::failed( 'This order has nothing to pay.' );
		}

		try {
			$intent = $this->client->createPaymentIntent(
				$secretKey,
				$minor,
				$amount->currency()->toString(),
				$request->idempotencyKey(),
				[
					'order_id'        => $request->orderId(),
					'connection_uuid' => $request->connectionUuid(),
					// Lets a payment be traced back to the decision that
					// produced it, from Stripe's dashboard, months later.
					'context_hash'    => $request->contextHash(),
				],
				self::choice( $credentials[ self::CONFIG_KEY ] ?? null )
			);
		} catch ( StripeException $error ) {
			unset( $error );

			return PaymentResult::failed( 'The payment could not be started. Please try again.' );
		}

		return $this->interpret( $intent );
	}

	/**
	 * Turn a PaymentIntent into a result.
	 *
	 * @param array<string, mixed> $intent Decoded PaymentIntent.
	 */
	private function interpret( array $intent ): PaymentResult {
		$id     = is_string( $intent['id'] ?? null ) ? $intent['id'] : '';
		$status = is_string( $intent['status'] ?? null ) ? $intent['status'] : '';
		$secret = is_string( $intent['client_secret'] ?? null ) ? $intent['client_secret'] : '';

		// An error object rather than an intent: Stripe rejected the request.
		if ( isset( $intent['error'] ) && is_array( $intent['error'] ) ) {
			$message = $intent['error']['message'] ?? null;

			return PaymentResult::failed(
				is_string( $message ) && '' !== $message
					? $message
					: 'The payment was declined.',
				$id
			);
		}

		return match ( $status ) {
			'succeeded' => PaymentResult::succeeded(
				$id,
				[ 'status' => $status ] + $this->chargeDetails( $intent )
			),

			// The customer still has something to do -- confirm the payment,
			// or complete 3-D Secure. The client secret goes back so the
			// browser can finish what it started; it is scoped to this one
			// intent and is not a credential for the account.
			'requires_action', 'requires_confirmation', 'requires_payment_method', 'processing' => PaymentResult::pending(
				$id,
				[
					'status'        => $status,
					'client_secret' => $secret,
				]
			),

			default => PaymentResult::failed( 'The payment was not completed.', $id, [ 'status' => $status ] ),
		};
	}

	/**
	 * Where to view a payment in the Stripe dashboard.
	 *
	 * Test and live are separate sections of the dashboard, not a filter
	 * within one, so sending a merchant to the wrong one shows them "no such
	 * payment" for a payment that plainly exists.
	 */
	public function transactionUrl( string $reference, string $mode ): string {
		if ( '' === trim( $reference ) ) {
			return '';
		}

		$segment = 'live' === $mode ? '' : 'test/';

		return 'https://dashboard.stripe.com/' . $segment . 'payments/' . rawurlencode( $reference );
	}

	/**
	 * What is worth recording about a completed charge.
	 *
	 * Everything here is the kind of thing a merchant reaches for months
	 * later: which card was used when a customer disputes, what Stripe took
	 * in fees when a payout does not match the order total, and a receipt to
	 * send when one is asked for. None of it can be reconstructed from the
	 * order afterwards, and none of it is secret.
	 *
	 * Deliberately absent: client_secret. It is in the result context
	 * because the browser needs it to confirm, and it must never be written
	 * anywhere durable -- anyone who can read it can confirm the payment.
	 * PaymentCoordinator keeps an allowlist for that reason; this is the
	 * second half of the same precaution.
	 *
	 * Present only after a charge exists. Before confirmation the intent has
	 * no latest_charge, and every key here is simply missing rather than
	 * empty.
	 *
	 * @param array<string, mixed> $intent Decoded PaymentIntent.
	 *
	 * @return array<string, string>
	 */
	private function chargeDetails( array $intent ): array {
		$charge = $intent['latest_charge'] ?? null;

		if ( ! is_array( $charge ) ) {
			return [];
		}

		$details = [];

		if ( is_string( $charge['id'] ?? null ) ) {
			$details['charge_id'] = $charge['id'];
		}

		if ( is_string( $charge['receipt_url'] ?? null ) ) {
			$details['receipt_url'] = $charge['receipt_url'];
		}

		$card = $charge['payment_method_details']['card'] ?? null;

		if ( is_array( $card ) ) {
			if ( is_string( $card['brand'] ?? null ) ) {
				$details['card_brand'] = $card['brand'];
			}

			if ( is_string( $card['last4'] ?? null ) ) {
				$details['card_last4'] = $card['last4'];
			}
		}

		$balance = $charge['balance_transaction'] ?? null;

		if ( is_array( $balance ) ) {
			// Fees settle in the account's own currency, which is not
			// necessarily the one the customer paid in, so the currency is
			// recorded alongside rather than assumed from the order.
			$currency = is_string( $balance['currency'] ?? null )
				? strtoupper( $balance['currency'] )
				: '';

			foreach ( [ 'fee', 'net' ] as $field ) {
				$amount = $balance[ $field ] ?? null;

				if ( is_int( $amount ) && '' !== $currency ) {
					$details[ $field ] = $this->format( $amount, $currency );
				}
			}
		}

		return $details;
	}

	/**
	 * A minor-unit amount as a readable string.
	 *
	 * Through Money, so each currency's exponent is respected: 1250 is 12.50
	 * in GBP and 1250 in JPY. Dividing by 100 here would be the same x100
	 * bug this plugin avoids everywhere else money is handled.
	 */
	private function format( int $minor, string $currency ): string {
		try {
			$money = Money::ofMinor( $minor, CurrencyCode::fromString( $currency ) );
		} catch ( InvalidValueException $error ) {
			unset( $error );

			return '';
		}

		return $money->toDecimalString() . ' ' . $currency;
	}

	/**
	 * Ask Stripe what became of an intent.
	 *
	 * Reads the intent back rather than believing the browser. After 3-D
	 * Secure the customer's own software reports success, and it is the one
	 * party to the payment with a reason to lie about it; this is the step
	 * that makes the outcome trustworthy.
	 *
	 * The response goes through the same interpret() the original charge did,
	 * so an intent means the same thing whichever way it was reached.
	 *
	 * @param array<string, mixed> $credentials Decrypted credentials for the connection.
	 */
	public function paymentStatus( string $reference, array $credentials ): PaymentResult {
		$secretKey = $credentials['secret_key'] ?? null;

		if ( ! is_string( $secretKey ) || '' === trim( $secretKey ) ) {
			return PaymentResult::failed( 'This payment method is not fully configured.' );
		}

		if ( '' === trim( $reference ) ) {
			return PaymentResult::failed( 'This payment has no provider reference to check.' );
		}

		try {
			$intent = $this->client->retrievePaymentIntent( $secretKey, $reference );
		} catch ( StripeException $error ) {
			unset( $error );

			// Unreachable is not refused. Reporting failure here would fail an
			// order that may well have been paid, and the webhook will settle
			// it either way.
			return PaymentResult::pending( $reference, [ 'status' => 'unknown' ] );
		}

		return $this->interpret( $intent );
	}

	/**
	 * Send money back to the account that received it.
	 *
	 * The connection is not re-decided here, and must never be: the request
	 * carries the account the original payment went to. Routing a refund would
	 * return the customer's money from an account that never received it.
	 *
	 * @param array<string, mixed> $credentials Decrypted credentials for that connection.
	 */
	public function refund( RefundRequest $request, array $credentials ): RefundResult {
		$secretKey = $credentials['secret_key'] ?? null;

		if ( ! is_string( $secretKey ) || '' === trim( $secretKey ) ) {
			return RefundResult::failed( 'This connection has no secret key configured.' );
		}

		try {
			$refund = $this->client->createRefund(
				$secretKey,
				$request->paymentReference(),
				$request->amount()->minorAmount(),
				$request->idempotencyKey(),
				$request->reason()
			);
		} catch ( StripeException $error ) {
			unset( $error );

			return RefundResult::failed( 'The refund could not be sent to Stripe.' );
		}

		if ( isset( $refund['error'] ) && is_array( $refund['error'] ) ) {
			$message = $refund['error']['message'] ?? null;

			return RefundResult::failed(
				is_string( $message ) && '' !== $message ? $message : 'Stripe refused the refund.'
			);
		}

		$id     = is_string( $refund['id'] ?? null ) ? $refund['id'] : '';
		$status = is_string( $refund['status'] ?? null ) ? $refund['status'] : '';

		return match ( $status ) {
			'succeeded' => RefundResult::succeeded( $id, [ 'status' => $status ] ),
			'pending', 'requires_action' => RefundResult::pending( $id, [ 'status' => $status ] ),
			default => RefundResult::failed( 'Stripe did not complete the refund.', [ 'status' => $status ] ),
		};
	}

	/**
	 * @param string                $rawBody Unmodified request body.
	 * @param array<string, string> $headers Request headers, lower-cased keys.
	 * @param string                $secret  This connection's webhook signing secret.
	 */
	public function verifyWebhook( string $rawBody, array $headers, string $secret ): bool {
		return $this->verifier->verify( $rawBody, $headers, $secret, $this->clock->timestamp() );
	}

	/**
	 * Reduce a Stripe event to the small vocabulary this plugin acts on.
	 *
	 * Returns null for everything else, which is most events. Stripe sends
	 * dozens of types and a store that reacted to all of them would be
	 * reacting to its own bookkeeping.
	 *
	 * @param array<string, mixed> $payload Decoded, verified body.
	 */
	public function interpretWebhook( array $payload ): ?WebhookEvent {
		$id   = is_string( $payload['id'] ?? null ) ? $payload['id'] : '';
		$type = is_string( $payload['type'] ?? null ) ? $payload['type'] : '';

		$stripeObject = $payload['data']['object'] ?? null;

		if ( '' === $id || ! is_array( $stripeObject ) ) {
			return null;
		}

		$mapped = match ( $type ) {
			'payment_intent.succeeded'      => WebhookEventType::PaymentSucceeded,
			'payment_intent.payment_failed' => WebhookEventType::PaymentFailed,
			'charge.refunded'               => WebhookEventType::RefundSucceeded,
			'charge.dispute.created'        => WebhookEventType::DisputeOpened,
			default                         => null,
		};

		if ( null === $mapped ) {
			return null;
		}

		try {
			return WebhookEvent::create(
				$id,
				$mapped,
				$this->referenceFrom( $stripeObject ),
				$this->amountFrom( $stripeObject ),
				[ 'stripe_type' => $type ]
			);
		} catch ( InvalidValueException $error ) {
			unset( $error );

			return null;
		}
	}

	/**
	 * The payment this event concerns.
	 *
	 * A charge object names its intent; an intent object is its own reference.
	 *
	 * @param array<array-key, mixed> $stripeObject Stripe object from the event.
	 */
	private function referenceFrom( array $stripeObject ): string {
		$intent = $stripeObject['payment_intent'] ?? null;

		if ( is_string( $intent ) && '' !== $intent ) {
			return $intent;
		}

		return is_string( $stripeObject['id'] ?? null ) ? $stripeObject['id'] : '';
	}

	/**
	 * @param array<array-key, mixed> $stripeObject Stripe object from the event.
	 */
	private function amountFrom( array $stripeObject ): ?Money {
		$amount   = $stripeObject['amount'] ?? null;
		$currency = $stripeObject['currency'] ?? null;

		if ( ! is_int( $amount ) || ! is_string( $currency ) ) {
			return null;
		}

		try {
			return Money::ofMinor( $amount, CurrencyCode::fromString( $currency ) );
		} catch ( InvalidValueException $error ) {
			unset( $error );

			return null;
		}
	}
}
