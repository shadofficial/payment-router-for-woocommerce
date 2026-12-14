<?php
declare( strict_types=1 );

namespace PRWC\Contracts;

use PRWC\Domain\PaymentRequest;
use PRWC\Domain\PaymentResult;

/**
 * A payment provider the router can send a payment to.
 *
 * PUBLIC API. Add-ons implement this and register through
 * Hooks::REGISTER_PROVIDERS.
 *
 * Deliberately small. Refunds and webhooks are not here: they become separate
 * capability interfaces, because adding a method to this one later would make
 * every existing add-on fatal on upgrade. A provider that cannot refund is a
 * real provider, not a broken one.
 *
 * Framework-free by layering rule -- src/Payments may not reference WordPress
 * -- so an implementation is testable without a WordPress bootstrap, and a
 * provider that needs WordPress reaches for it through an adapter rather than
 * directly.
 *
 * @api
 */
interface PaymentProviderInterface {

	/**
	 * Stable identifier, stored on every connection using this provider.
	 *
	 * Changing it orphans those connections. Vendor-prefix anything an add-on
	 * registers.
	 */
	public function id(): string;

	/**
	 * Short merchant-facing name, in English.
	 *
	 * Untranslated for the same reason conditions are: this layer has no
	 * translation function. The admin localises it.
	 */
	public function label(): string;

	/**
	 * Whether this provider can take this payment at all.
	 *
	 * Asked before the payment is attempted, so an unsupported currency costs
	 * a hidden payment method rather than a declined order. Returning true
	 * here is not a promise of success -- the provider may still fail -- only
	 * that the attempt is sensible.
	 *
	 * @param string $currency ISO 4217 code.
	 */
	public function supports( string $currency ): bool;

	/**
	 * Data the browser needs in order to present this provider.
	 *
	 * Called with the connection's public configuration -- never its secrets.
	 * Whatever is returned ends up in a cart response, so it must contain
	 * nothing that would not be safe in one.
	 *
	 * @param array<string, mixed> $publicConfig Non-secret connection configuration.
	 *
	 * @return array<string, mixed>
	 */
	public function describe( array $publicConfig ): array;

	/**
	 * Take the payment.
	 *
	 * Implementations must not throw for an ordinary decline: a declined card
	 * is a PaymentResult::failed(), not an exception. Exceptions are for the
	 * provider being unreachable or misconfigured, and the caller treats them
	 * as a failed payment either way.
	 *
	 * @param array<string, mixed> $credentials Decrypted credentials for the connection.
	 */
	public function pay( PaymentRequest $request, array $credentials ): PaymentResult;
}
