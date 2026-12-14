<?php
declare( strict_types=1 );

namespace WPR\Payments;

use WPR\Contracts\PaymentProviderInterface;
use WPR\Contracts\ProviderRegistryInterface;
use WPR\Domain\InvalidValueException;

/**
 * Every provider the router can send a payment to.
 *
 * @internal The interface is public; this implementation is not.
 */
final class ProviderRegistry implements ProviderRegistryInterface {

	/**
	 * @var array<string, PaymentProviderInterface>
	 */
	private array $providers = [];

	/**
	 * @throws InvalidValueException When the id is empty or already taken.
	 */
	public function register( PaymentProviderInterface $provider ): void {
		$id = $provider->id();

		if ( '' === trim( $id ) ) {
			throw InvalidValueException::emptyValue( 'A provider id' );
		}

		if ( isset( $this->providers[ $id ] ) ) {
			throw InvalidValueException::notA(
				sprintf( 'An unused provider id (%s is already registered)', $id ),
				$id
			);
		}

		$this->providers[ $id ] = $provider;
	}

	public function has( string $id ): bool {
		return isset( $this->providers[ $id ] );
	}

	public function get( string $id ): ?PaymentProviderInterface {
		return $this->providers[ $id ] ?? null;
	}

	/**
	 * @return array<string, PaymentProviderInterface>
	 */
	public function all(): array {
		return $this->providers;
	}
}
