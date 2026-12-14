<?php
declare( strict_types=1 );

namespace PRWC\Rest;

use PRWC\Domain\ConditionAssignment;
use PRWC\Domain\Rule;

/**
 * Shapes a Rule for an API response.
 *
 * @internal
 */
final class RulePresenter {

	/**
	 * @return array<string, mixed>
	 */
	public function present( Rule $rule ): array {
		return [
			'uuid'            => $rule->uuid(),
			'label'           => $rule->label(),
			'position'        => $rule->position(),
			'enabled'         => $rule->isEnabled(),
			'connection_uuid' => $rule->connectionUuid(),
			'match_type'      => $rule->matchType()->value,
			'conditions'      => array_map(
				static fn ( ConditionAssignment $assignment ): array => [
					'condition_id' => $assignment->conditionId(),
					'value'        => $assignment->value(),
				],
				$rule->conditions()
			),
		];
	}

	/**
	 * @param list<Rule> $rules Rules to present.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function presentMany( array $rules ): array {
		return array_map( fn ( Rule $rule ): array => $this->present( $rule ), $rules );
	}
}
