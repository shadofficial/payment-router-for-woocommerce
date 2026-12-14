<?php
declare( strict_types=1 );

namespace WPR\Routing;

use WPR\Contracts\ConditionInterface;
use WPR\Contracts\ConditionRegistryInterface;
use WPR\Domain\InvalidValueException;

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
