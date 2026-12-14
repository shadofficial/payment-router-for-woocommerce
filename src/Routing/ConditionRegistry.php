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

namespace PRWC\Routing;

use PRWC\Contracts\ConditionInterface;
use PRWC\Contracts\ConditionRegistryInterface;
use PRWC\Domain\InvalidValueException;

/**
 * Every condition the engine knows how to evaluate.
 *
 * @internal
 *
 * The concrete registry behind ConditionRegistryInterface.
 *
 * Populated once at boot, through Hooks::REGISTER_CONDITIONS. Registration is
 * strict about duplicate ids: two conditions claiming the same id would make
 * every rule using it depend on plugin load order, and the resulting
 * misrouting would be intermittent and unreproducible.
 */
final class ConditionRegistry implements ConditionRegistryInterface {

	/**
	 * @var array<string, ConditionInterface>
	 */
	private array $conditions = [];

	/**
	 * @throws InvalidValueException When the id is empty or already taken.
	 */
	public function register( ConditionInterface $condition ): void {
		$id = $condition->id();

		if ( '' === trim( $id ) ) {
			throw InvalidValueException::emptyValue( 'A condition id' );
		}

		if ( isset( $this->conditions[ $id ] ) ) {
			throw InvalidValueException::notA(
				sprintf( 'An unused condition id (%s is already registered)', $id ),
				$id
			);
		}

		$this->conditions[ $id ] = $condition;
	}

	public function has( string $id ): bool {
		return isset( $this->conditions[ $id ] );
	}

	public function get( string $id ): ?ConditionInterface {
		return $this->conditions[ $id ] ?? null;
	}

	/**
	 * @return array<string, ConditionInterface>
	 */
	public function all(): array {
		return $this->conditions;
	}

	/**
	 * Every registered condition's schema, for the rule builder.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function schemas(): array {
		$schemas = [];

		foreach ( $this->conditions as $id => $condition ) {
			$schemas[ $id ] = [
				'label'  => $condition->label(),
				'schema' => $condition->valueSchema(),
			];
		}

		return $schemas;
	}
}

// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
