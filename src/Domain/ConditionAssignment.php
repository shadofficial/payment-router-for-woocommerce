<?php
declare( strict_types=1 );

namespace PRWC\Domain;

/**
 * One condition, as configured on one rule.
 *
 * PUBLIC API.
 *
 * Holds the stored value, not the behaviour. Conditions are registered once
 * and are stateless, so the same registered condition serves every rule that
 * uses it, and a rule can be stored, exported and simulated without the
 * condition's code being loaded.
 *
 * @api
 */
final class ConditionAssignment {

	/**
	 * @param mixed $value Shape is the condition's own business.
	 */
	private function __construct(
		private readonly string $conditionId,
		private readonly mixed $value
	) {}

	/**
	 * @param string $conditionId Id the condition registered itself under.
	 * @param mixed  $value       Stored configuration for this rule.
	 *
	 * @throws InvalidValueException When the condition id is empty.
	 */
	public static function create( string $conditionId, mixed $value ): self {
		if ( '' === trim( $conditionId ) ) {
			throw InvalidValueException::emptyValue( 'A condition id' );
		}

		return new self( $conditionId, $value );
	}

	public function conditionId(): string {
		return $this->conditionId;
	}

	/**
	 * @return mixed
	 */
	public function value(): mixed {
		return $this->value;
	}
}
