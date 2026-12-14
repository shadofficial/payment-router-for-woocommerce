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

namespace PRWC\Persistence;

use PRWC\Domain\ConditionAssignment;
use PRWC\Domain\InvalidValueException;
use PRWC\Domain\MatchType;
use PRWC\Domain\Rule;

/**
 * Translates between rule rows and a Rule.
 *
 * @internal
 *
 * Pure, for the same reason ConnectionMapper is.
 *
 * A condition whose stored value will not decode is kept, with a null value,
 * rather than dropped. Dropping it would shrink the rule -- a three-condition
 * rule silently becoming a two-condition rule matches MORE carts, which is a
 * fail-open. Kept as null, the condition rejects the value, the rule does not
 * match, and the trace says which condition could not be evaluated.
 */
final class RuleMapper {

	/**
	 * @param array<string, mixed>       $row            One row from the rules table.
	 * @param list<array<string, mixed>> $conditionRows  Its condition rows, in sort order.
	 *
	 * @throws PersistenceException When the rule row cannot be trusted.
	 */
	public function toDomain( array $row, array $conditionRows ): Rule {
		$uuid = $this->requireString( $row, 'uuid' );

		try {
			return Rule::create(
				$uuid,
				is_string( $row['label'] ?? null ) ? $row['label'] : '',
				(int) ( $row['position'] ?? 0 ),
				$this->requireString( $row, 'connection_uuid' ),
				$this->matchType( $row['match_type'] ?? null ),
				$this->conditions( $conditionRows ),
				$this->toBool( $row['enabled'] ?? null )
			);
		} catch ( InvalidValueException $error ) {
			throw PersistenceException::malformedRow(
				TableNames::RULES,
				sprintf( 'uuid %s: %s', $uuid, $error->getMessage() )
			);
		}
	}

	/**
	 * @param string $now MySQL datetime, supplied by the caller so this stays pure.
	 *
	 * @return array<string, mixed>
	 */
	public function toRow( Rule $rule, string $now ): array {
		return [
			'uuid'            => $rule->uuid(),
			'label'           => $rule->label(),
			'position'        => $rule->position(),
			'enabled'         => $rule->isEnabled() ? 1 : 0,
			'connection_uuid' => $rule->connectionUuid(),
			'match_type'      => $rule->matchType()->value,
			'updated_at'      => $now,
		];
	}

	/**
	 * @return list<array<string, mixed>> Rows for the rule_conditions table.
	 *
	 * @throws PersistenceException When a value cannot be encoded.
	 */
	public function conditionRows( Rule $rule ): array {
		$rows  = [];
		$order = 0;

		foreach ( $rule->conditions() as $assignment ) {
			// json_encode() rather than wp_json_encode(): this class must run in
			// the unit suite, which has no WordPress.
			$encoded = json_encode( $assignment->value() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode

			if ( ! is_string( $encoded ) ) {
				throw PersistenceException::writeFailed(
					TableNames::RULE_CONDITIONS,
					sprintf( 'encode the value for condition "%s"', $assignment->conditionId() )
				);
			}

			$rows[] = [
				'rule_uuid'    => $rule->uuid(),
				'condition_id' => $assignment->conditionId(),
				'value'        => $encoded,
				'sort_order'   => $order,
			];

			++$order;
		}

		return $rows;
	}

	/**
	 * @param list<array<string, mixed>> $rows Condition rows for one rule.
	 *
	 * @return list<ConditionAssignment>
	 *
	 * @throws PersistenceException When a condition row has no id.
	 */
	private function conditions( array $rows ): array {
		$conditions = [];

		foreach ( $rows as $row ) {
			$conditionId = $row['condition_id'] ?? null;

			if ( ! is_string( $conditionId ) || '' === trim( $conditionId ) ) {
				throw PersistenceException::malformedRow(
					TableNames::RULE_CONDITIONS,
					'condition_id is missing'
				);
			}

			$conditions[] = ConditionAssignment::create( $conditionId, $this->decodeValue( $row['value'] ?? null ) );
		}

		return $conditions;
	}

	/**
	 * @param mixed $raw Stored JSON value.
	 *
	 * @return mixed Decoded value, or null when it will not decode.
	 */
	private function decodeValue( mixed $raw ): mixed {
		if ( ! is_string( $raw ) || '' === $raw ) {
			return null;
		}

		$decoded = json_decode( $raw, true );

		// json_decode() returns null both for the literal "null" and for a
		// parse failure. Both end up as null here, which is correct: the
		// condition rejects null either way.
		return $decoded;
	}

	/**
	 * An unrecognised match type falls back to ALL, the stricter of the two.
	 * Defaulting to ANY would make a corrupt row match more carts.
	 *
	 * @param mixed $raw Stored match type.
	 */
	private function matchType( mixed $raw ): MatchType {
		return is_string( $raw ) ? ( MatchType::tryFrom( $raw ) ?? MatchType::All ) : MatchType::All;
	}

	/**
	 * @param array<string, mixed> $row    Row being mapped.
	 * @param string               $column Required column.
	 *
	 * @throws PersistenceException When absent or empty.
	 */
	private function requireString( array $row, string $column ): string {
		$value = $row[ $column ] ?? null;

		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			throw PersistenceException::malformedRow( TableNames::RULES, $column . ' is missing' );
		}

		return $value;
	}

	/**
	 * @param mixed $value Raw column value.
	 */
	private function toBool( mixed $value ): bool {
		return in_array( $value, [ 1, '1', true ], true );
	}
}

// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
