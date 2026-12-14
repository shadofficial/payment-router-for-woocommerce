<?php
declare( strict_types=1 );

namespace PRWC\Domain;

/**
 * One routing rule: conditions, and the connection to use when they hold.
 *
 * PUBLIC API.
 *
 * @api
 */
final class Rule {

	/**
	 * @param list<ConditionAssignment> $conditions Configured conditions.
	 */
	private function __construct(
		private readonly string $uuid,
		private readonly string $label,
		private readonly int $position,
		private readonly bool $enabled,
		private readonly string $connectionUuid,
		private readonly MatchType $matchType,
		private readonly array $conditions
	) {}

	/**
	 * @param string                    $uuid           Stable identifier.
	 * @param string                    $label          Merchant-facing name.
	 * @param int                       $position       Evaluation order, lowest first.
	 * @param string                    $connectionUuid Connection to route to when this rule wins.
	 * @param list<ConditionAssignment> $conditions     Configured conditions.
	 *
	 * @throws InvalidValueException When the uuid or connection uuid is empty.
	 */
	public static function create(
		string $uuid,
		string $label,
		int $position,
		string $connectionUuid,
		MatchType $matchType = MatchType::All,
		array $conditions = [],
		bool $enabled = true
	): self {
		if ( '' === trim( $uuid ) ) {
			throw InvalidValueException::emptyValue( 'A rule uuid' );
		}

		if ( '' === trim( $connectionUuid ) ) {
			throw InvalidValueException::emptyValue( 'A rule connection uuid' );
		}

		return new self(
			$uuid,
			$label,
			$position,
			$enabled,
			$connectionUuid,
			$matchType,
			array_values( $conditions )
		);
	}

	public function uuid(): string {
		return $this->uuid;
	}

	public function label(): string {
		return $this->label;
	}

	public function position(): int {
		return $this->position;
	}

	public function isEnabled(): bool {
		return $this->enabled;
	}

	public function connectionUuid(): string {
		return $this->connectionUuid;
	}

	public function matchType(): MatchType {
		return $this->matchType;
	}

	/**
	 * @return list<ConditionAssignment>
	 */
	public function conditions(): array {
		return $this->conditions;
	}
}
