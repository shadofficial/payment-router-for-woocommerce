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

namespace PRWC\Support;

use Closure;
use PRWC\Support\Exception\ServiceNotFoundException;

/**
 * A deliberately small service container.
 *
 * Services are registered as factories and resolved lazily, once. There is no
 * autowiring and no reflection: every dependency is wired explicitly in
 * Plugin::registerServices(), which means the entire object graph of the plugin
 * can be read in one file. That is worth more here than the typing saved by a
 * full-featured container, and it keeps checkout free of reflection overhead.
 *
 * @internal Not part of the public add-on API.
 */
final class Container {

	/**
	 * Factories keyed by service id.
	 *
	 * @var array<string, Closure(self): mixed>
	 */
	private array $factories = [];

	/**
	 * Already-resolved instances keyed by service id.
	 *
	 * @var array<string, mixed>
	 */
	private array $resolved = [];

	/**
	 * Service ids currently being resolved, used to detect circular wiring.
	 *
	 * @var array<string, true>
	 */
	private array $resolving = [];

	/**
	 * Register a factory for a service id.
	 *
	 * Registering an id that already exists replaces it, which is what makes
	 * services substitutable in integration tests.
	 *
	 * @param string                $id      Service id, conventionally a class name.
	 * @param Closure(self): mixed  $factory Receives the container, returns the service.
	 */
	public function set( string $id, Closure $factory ): void {
		$this->factories[ $id ] = $factory;
		unset( $this->resolved[ $id ] );
	}

	/**
	 * Register an already-constructed instance.
	 *
	 * @param string $id       Service id.
	 * @param mixed  $instance The service.
	 */
	public function instance( string $id, mixed $instance ): void {
		unset( $this->factories[ $id ] );
		$this->resolved[ $id ] = $instance;
	}

	/**
	 * @param string $id Service id.
	 */
	public function has( string $id ): bool {
		return isset( $this->factories[ $id ] ) || array_key_exists( $id, $this->resolved );
	}

	/**
	 * Resolve a service.
	 *
	 * @param string $id Service id.
	 *
	 * @throws ServiceNotFoundException When the id is unknown or wiring is circular.
	 */
	public function get( string $id ): mixed {
		if ( array_key_exists( $id, $this->resolved ) ) {
			return $this->resolved[ $id ];
		}

		if ( ! isset( $this->factories[ $id ] ) ) {
			throw ServiceNotFoundException::forId( $id );
		}

		if ( isset( $this->resolving[ $id ] ) ) {
			throw ServiceNotFoundException::circular( $id, array_keys( $this->resolving ) );
		}

		$this->resolving[ $id ] = true;

		try {
			$service = ( $this->factories[ $id ] )( $this );
		} finally {
			unset( $this->resolving[ $id ] );
		}

		$this->resolved[ $id ] = $service;

		return $service;
	}

	/**
	 * Resolve a service, asserting its type.
	 *
	 * Lets call sites stay typed without a `@var` annotation at every use.
	 *
	 * @template T of object
	 *
	 * @param class-string<T> $className Expected class or interface.
	 *
	 * @return T
	 *
	 * @throws ServiceNotFoundException When unknown, or not of the expected type.
	 */
	public function typed( string $className ): object {
		$service = $this->get( $className );

		if ( ! $service instanceof $className ) {
			throw ServiceNotFoundException::wrongType( $className, get_debug_type( $service ) );
		}

		return $service;
	}
}

// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
