<?php
declare( strict_types=1 );

namespace PRWC\Contracts;

/**
 * The set of payment providers available to the router.
 *
 * PUBLIC API. This is the object passed to Hooks::REGISTER_PROVIDERS.
 *
 * @api
 */
interface ProviderRegistryInterface {

	/**
	 * Add a provider.
	 *
	 * Implementations reject a duplicate id rather than overwriting: two
	 * providers claiming one id would make every connection using it depend on
	 * plugin load order.
	 *
	 * @throws \PRWC\Domain\InvalidValueException When the id is empty or taken.
	 */
	public function register( PaymentProviderInterface $provider ): void;

	public function has( string $id ): bool;

	/**
	 * @return PaymentProviderInterface|null Null when nothing is registered under that id.
	 */
	public function get( string $id ): ?PaymentProviderInterface;

	/**
	 * @return array<string, PaymentProviderInterface> Keyed by provider id.
	 */
	public function all(): array;
}
