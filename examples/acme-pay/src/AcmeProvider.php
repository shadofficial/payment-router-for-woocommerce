<?php
declare( strict_types=1 );

namespace Acme\Pay;

use PRWC\Contracts\DescribesCredentials;
use PRWC\Contracts\PaymentProviderInterface;
use PRWC\Contracts\SupportsRefunds;
use PRWC\Domain\PaymentRequest;
use PRWC\Domain\PaymentResult;
use PRWC\Domain\RefundRequest;
use PRWC\Domain\RefundResult;

/**
 * A payment provider, as an add-on supplies one.
 *
 * Implements the base interface plus two capabilities. That split is the
 * thing to copy: a provider that cannot refund -- bank transfer, cash on
 * delivery -- simply does not implement SupportsRefunds, and the router
 * checks with instanceof before offering refund controls. There is no
 * "unsupported operation" exception anywhere in this design.
 *
 * One instance serves every account. The credentials for the account being
 * charged arrive as an argument to pay(), decided per payment by the router.
 * A provider that held a key as a property could only ever serve one account,
 * which is the thing the router exists not to do -- so do not add a
 * constructor that takes one.
 *
 * The HTTP calls are left as comments. Everything structural is real.
 */
final class AcmeProvider implements PaymentProviderInterface, DescribesCredentials, SupportsRefunds {

	public function id(): string {
		return 'acme';
	}

	public function label(): string {
		return 'Acme Pay';
	}

	/**
	 * Which currencies this provider can settle.
	 *
	 * Answered per currency rather than as a list, so a provider whose answer
	 * depends on the account, or on a remote capability check, can give one.
	 */
	public function supports( string $currency ): bool {
		return in_array( strtoupper( $currency ), [ 'USD', 'EUR', 'GBP' ], true );
	}

	/**
	 * What an account needs, and which parts are secret.
	 *
	 * Fields marked secret are encrypted at rest and are write-only over the
	 * REST API: the admin can replace them and can ask whether they are set,
	 * but can never read them back. Fields not marked secret are stored in
	 * plain JSON and sent to the browser, so mark anything sensitive.
	 *
	 * @return array<string, array{label: string, secret: bool, required: bool, help: string}>
	 */
	public function credentialFields(): array {
		return [
			'api_key'     => [
				'label'    => 'API key',
				'secret'   => true,
				'required' => true,
				'help'     => 'From the Acme dashboard, under Developers.',
			],
			'merchant_id' => [
				'label'    => 'Merchant ID',
				// Not secret: the checkout needs it in the browser.
				'secret'   => false,
				'required' => true,
				'help'     => 'Safe to expose; the checkout needs it.',
			],
		];
	}

	/**
	 * Non-secret data the browser needs to present this provider.
	 *
	 * Rides on the cart response, so it refreshes whenever the cart changes
	 * and the checkout can re-render against the right account. Only ever
	 * handed public configuration -- there is no secret in scope here, by
	 * construction rather than by discipline.
	 *
	 * @param array<string, mixed> $publicConfig Non-secret account configuration.
	 *
	 * @return array<string, mixed>
	 */
	public function describe( array $publicConfig ): array {
		$merchantId = $publicConfig['merchant_id'] ?? '';

		return [
			'provider'    => $this->id(),
			'label'       => $this->label(),
			'merchant_id' => is_string( $merchantId ) ? $merchantId : '',
		];
	}

	/**
	 * Take the payment.
	 *
	 * Two things to copy from this:
	 *
	 * 1. The amount is used as-is. PaymentRequest carries Money, which stores
	 *    minor units and already knows each currency's exponent -- 1250 is
	 *    £12.50 and 1250 is ¥1250. Multiplying by 100 here is the bug that
	 *    looks most like a fix, and it overcharges every zero-decimal
	 *    currency by a hundred times.
	 * 2. An ordinary refusal is PaymentResult::failed(), not an exception. A
	 *    declined card is an outcome, not an error. Throwing is contained by
	 *    the router, but it is reported as a provider fault.
	 *
	 * @param array<string, mixed> $credentials Decrypted credentials for the routed account.
	 */
	public function pay( PaymentRequest $request, array $credentials ): PaymentResult {
		$apiKey = $credentials['api_key'] ?? null;

		if ( ! is_string( $apiKey ) || '' === trim( $apiKey ) ) {
			// Configuration, not a decline. Nothing the customer can do.
			return PaymentResult::failed( 'This payment method is not fully configured.' );
		}

		$minorUnits = $request->amount()->minorAmount();
		$currency   = $request->amount()->currency()->toString();

		// $response = $this->http->post( 'https://api.acme.test/charges', [
		//     'amount'   => $minorUnits,
		//     'currency' => $currency,
		//     // Pass the request's key through. The router derives it from the
		//     // order, so a double-clicked Pay button replays rather than
		//     // charging twice -- but only if it reaches the provider.
		//     'idempotency_key' => $request->idempotencyKey(),
		// ] );

		unset( $minorUnits, $currency );

		// Succeeded outright. Return the provider's own identifier: it is
		// what refunds and webhooks are matched on later, so an empty one
		// leaves the order unrefundable.
		return PaymentResult::succeeded( 'acme_' . $request->orderId() );

		// Needs the customer to do something -- 3-D Secure, a redirect, an
		// app confirmation. Return pending with whatever the checkout needs
		// to finish, and settle the order from a webhook or a status check:
		//
		// return PaymentResult::pending( $reference, [ 'client_secret' => $secret ] );
	}

	/**
	 * Send money back.
	 *
	 * The account is never re-decided here, and must not be: the request
	 * carries the account the original payment went to. Routing a refund
	 * would return the customer's money from an account that never received
	 * it, leaving two sets of books wrong.
	 *
	 * @param array<string, mixed> $credentials Decrypted credentials for that account.
	 */
	public function refund( RefundRequest $request, array $credentials ): RefundResult {
		$apiKey = $credentials['api_key'] ?? null;

		if ( ! is_string( $apiKey ) || '' === trim( $apiKey ) ) {
			return RefundResult::failed( 'This account has no API key configured.' );
		}

		// Partial refunds are ordinary: amount() may be less than the original
		// payment, and may be called repeatedly until the total is reached.
		// Pass the idempotency key through -- it distinguishes a retry of one
		// refund from a second, deliberate refund of the same amount.
		//
		// $response = $this->http->post( 'https://api.acme.test/refunds', [
		//     'charge'          => $request->paymentReference(),
		//     'amount'          => $request->amount()->minorAmount(),
		//     'idempotency_key' => $request->idempotencyKey(),
		// ] );

		return RefundResult::succeeded( 'acme_refund_' . $request->orderId() );
	}
}
