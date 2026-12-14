<?php
declare( strict_types=1 );

namespace PRWC\Contracts;

use PRWC\Domain\PaymentResult;

/**
 * A provider that can be asked how a payment actually ended.
 *
 * PUBLIC API, and a separate capability for the same reason as
 * SupportsRefunds: a provider that settles synchronously has nothing to
 * report after the fact, and adding this to PaymentProviderInterface would
 * make every existing add-on fatal on upgrade.
 *
 * This exists because of what happens at the end of a 3-D Secure flow. The
 * browser completes authentication and tells the page it went well, but the
 * browser is not a party to the payment -- it is the customer's own software,
 * reporting on a transaction it has every incentive to misreport. The only
 * acceptable answer to "was this paid?" comes from asking the provider.
 *
 * Callers check with instanceof before asking.
 *
 * @api
 */
interface SupportsPaymentStatus {

	/**
	 * Ask the provider what became of a payment it was given.
	 *
	 * Must not throw for an ordinary answer. An unknown reference, an expired
	 * intent or an abandoned authentication are all PaymentResult::failed();
	 * a payment still in flight is PaymentResult::pending().
	 *
	 * @param string               $reference   The provider's own identifier, as returned by pay().
	 * @param array<string, mixed> $credentials Decrypted credentials for the connection.
	 */
	public function paymentStatus( string $reference, array $credentials ): PaymentResult;
}
