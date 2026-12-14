<?php
declare( strict_types=1 );

namespace PRWC\Contracts;

use PRWC\Domain\RefundRequest;
use PRWC\Domain\RefundResult;

/**
 * A provider that can send money back.
 *
 * PUBLIC API, and separate from PaymentProviderInterface on purpose. A
 * provider that cannot refund -- bank transfer, cash on delivery, some local
 * methods -- is a real provider, not a broken one. Adding refund() to the base
 * interface would make every such add-on fatal on upgrade, which is why the
 * Contracts README forbids it.
 *
 * Callers check with instanceof before offering a refund.
 *
 * @api
 */
interface SupportsRefunds {

	/**
	 * Refund part or all of a payment.
	 *
	 * Must not throw for an ordinary refusal -- a refund window that has
	 * closed, or a charge already fully refunded, is a RefundResult::failed().
	 *
	 * @param array<string, mixed> $credentials Decrypted credentials for the connection.
	 */
	public function refund( RefundRequest $request, array $credentials ): RefundResult;
}
