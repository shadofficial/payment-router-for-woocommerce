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

namespace PRWC\Payments;

use PRWC\Contracts\PaymentProviderInterface;
use PRWC\Contracts\ProviderRegistryInterface;
use PRWC\Domain\InvalidValueException;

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

// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
