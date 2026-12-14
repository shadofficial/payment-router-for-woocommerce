<?php
declare( strict_types=1 );

namespace PRWC\Payments;

use PRWC\Contracts\PaymentProviderInterface;
use PRWC\Domain\PaymentRequest;
use PRWC\Domain\PaymentResult;

/**
 * A provider that moves no money.
 *
 * @internal
 *
 * Exists so the Store API integration can be built and exercised before any
 * real provider does. Everything downstream of the engine -- cart extension
 * data, the context-hash guard, the order flow -- can be driven end to end
 * against this, and when the Stripe adapter lands it slots into the same
 * interface rather than being the first thing to ever use it.
 *
 * Deterministic rather than random: the outcome is decided by the amount, so a
 * test or a manual click-through can ask for a failure without mocking.
 *
 *   - amount ending in .99  -> fails, as a declined card would
 *   - amount ending in .01  -> pending, as 3-D Secure would
 *   - anything else         -> succeeds
 *
 * Registered only when PRWC_ENABLE_FAKE_PROVIDER is defined and true, so it
 * cannot appear on a production store by accident.
 */
final class FakeProvider implements PaymentProviderInterface {

	public const ID = 'fake';

	/**
	 * Currencies this fake claims to handle. Narrow on purpose, so that
	 * "provider does not support this currency" is reachable in testing.
	 *
	 * @var list<string>
	 */
	private const SUPPORTED = [ 'USD', 'EUR', 'GBP', 'JPY' ];

	public function id(): string {
		return self::ID;
	}

	public function label(): string {
		return 'Test provider (takes no money)';
	}

	public function supports( string $currency ): bool {
		return in_array( strtoupper( $currency ), self::SUPPORTED, true );
	}

	/**
	 * @param array<string, mixed> $publicConfig Non-secret connection configuration.
	 *
	 * @return array<string, mixed>
	 */
	public function describe( array $publicConfig ): array {
		return [
			'provider'    => self::ID,
			'label'       => $this->label(),
			'test_mode'   => true,
			// Echoed so the client-side wiring can be verified end to end:
			// whatever the merchant stored as public configuration should
			// arrive in the browser unchanged.
			'public_keys' => array_keys( $publicConfig ),
		];
	}

	/**
	 * @param array<string, mixed> $credentials Decrypted credentials for the connection.
	 */
	public function pay( PaymentRequest $request, array $credentials ): PaymentResult {
		// Credentials are accepted and ignored. Asserting their presence here
		// would make the fake harder to use than the thing it stands in for.
		unset( $credentials );

		$minor     = $request->amount()->minorAmount();
		$reference = sprintf( 'fake_%s', substr( $request->idempotencyKey(), 0, 24 ) );
		$remainder = abs( $minor ) % 100;

		if ( 99 === $remainder ) {
			return PaymentResult::failed(
				'The test provider was asked to decline this amount.',
				$reference,
				[ 'simulated' => 'decline' ]
			);
		}

		if ( 1 === $remainder ) {
			return PaymentResult::pending(
				$reference,
				[
					'simulated'      => 'authentication_required',
					'continue_token' => $reference,
				]
			);
		}

		return PaymentResult::succeeded(
			$reference,
			[
				'simulated'  => 'capture',
				'amount'     => $request->amount()->toDecimalString(),
				'currency'   => $request->amount()->currency()->toString(),
				'connection' => $request->connectionUuid(),
			]
		);
	}
}
