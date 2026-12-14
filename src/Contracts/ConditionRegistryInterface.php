<?php
declare( strict_types=1 );

namespace PRWC\Contracts;

/**
 * The set of conditions the engine can evaluate.
 *
 * PUBLIC API, frozen at 1.0. This is the object passed to
 * Hooks::REGISTER_CONDITIONS, so an add-on's registration call compiles against
 * this interface rather than against the concrete registry.
 *
 * Read methods are included because the rule builder and the REST layer both
 * need to enumerate what exists. They are safe to freeze: they describe the
 * registry, and anything new a future version needs to say about a condition
 * belongs on the condition, not here.
 *
 * @api
 */
interface ConditionRegistryInterface {

	/**
	 * Add a condition.
	 *
	 * Implementations reject a duplicate id rather than overwriting: two
	 * conditions claiming one id would make every rule using it depend on
	 * plugin load order.
	 *
	 * @throws \PRWC\Domain\InvalidValueException When the id is empty or taken.
	 */
	public function register( ConditionInterface $condition ): void;

	public function has( string $id ): bool;

	/**
	 * @return ConditionInterface|null Null when nothing is registered under that id.
	 */
	public function get( string $id ): ?ConditionInterface;

	/**
	 * @return array<string, ConditionInterface> Keyed by condition id.
	 */
	public function all(): array;
}
