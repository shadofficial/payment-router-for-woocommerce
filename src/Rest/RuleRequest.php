<?php
declare( strict_types=1 );

namespace PRWC\Rest;

use PRWC\Domain\ConditionAssignment;
use PRWC\Domain\InvalidValueException;
use PRWC\Domain\MatchType;
use PRWC\Domain\Rule;

/**
 * Builds a Rule from a write request body.
 *
 * @internal
 *
 * Pure. Condition values are passed through unvalidated and that is
 * deliberate: their shape belongs to the condition, which may come from an
 * add-on this code has never seen. The condition validates its own value at
 * evaluation time and returns false when it cannot, so a nonsense value costs
 * a non-matching rule rather than a rejected save -- which matters when an
 * add-on is temporarily deactivated and the merchant still needs to edit the
 * rest of the rule.
 *
 * The condition ID is validated, because an empty one is unrecoverable.
 */
final class RuleRequest {

	/**
	 * @param array<string, mixed> $payload Decoded request body.
	 * @param string               $uuid    Existing uuid, or a freshly generated one.
	 *
	 * @throws InvalidRequestException When the payload does not describe a rule.
	 */
	public function toDomain( array $payload, string $uuid ): Rule {
		$connectionUuid = $payload['connection_uuid'] ?? null;

		if ( ! is_string( $connectionUuid ) || '' === trim( $connectionUuid ) ) {
			throw InvalidRequestException::missingField( 'connection_uuid' );
		}

		$label = $payload['label'] ?? '';

		if ( ! is_string( $label ) ) {
			throw InvalidRequestException::badField( 'label', 'a string' );
		}

		$position = $payload['position'] ?? 0;

		if ( is_string( $position ) && 1 === preg_match( '/^-?\d+$/', $position ) ) {
			$position = (int) $position;
		}

		if ( ! is_int( $position ) ) {
			throw InvalidRequestException::badField( 'position', 'an integer' );
		}

		try {
			return Rule::create(
				$uuid,
				$label,
				$position,
				$connectionUuid,
				$this->matchType( $payload ),
				$this->conditions( $payload ),
				$this->enabled( $payload )
			);
		} catch ( InvalidValueException $error ) {
			// Not forwarded: the domain message embeds the offending value.
			unset( $error );

			throw InvalidRequestException::badField( 'payload', 'a complete rule' );
		}
	}

	/**
	 * @param array<string, mixed> $payload Decoded request body.
	 *
	 * @throws InvalidRequestException When present but not a known match type.
	 */
	private function matchType( array $payload ): MatchType {
		$raw = $payload['match_type'] ?? MatchType::All->value;

		if ( ! is_string( $raw ) ) {
			throw InvalidRequestException::badField( 'match_type', 'either "all" or "any"' );
		}

		$matchType = MatchType::tryFrom( strtolower( trim( $raw ) ) );

		// Unlike the mapper reading an old database row, a REST write is a live
		// client sending something wrong right now. Rejecting it tells them;
		// defaulting silently would store a rule that does not do what the
		// request said.
		if ( null === $matchType ) {
			throw InvalidRequestException::badField( 'match_type', 'either "all" or "any"' );
		}

		return $matchType;
	}

	/**
	 * @param array<string, mixed> $payload Decoded request body.
	 *
	 * @return list<ConditionAssignment>
	 *
	 * @throws InvalidRequestException When conditions are malformed.
	 */
	private function conditions( array $payload ): array {
		$raw = $payload['conditions'] ?? [];

		if ( ! is_array( $raw ) ) {
			throw InvalidRequestException::badField( 'conditions', 'an array of condition objects' );
		}

		$conditions = [];

		foreach ( $raw as $item ) {
			if ( ! is_array( $item ) ) {
				throw InvalidRequestException::badField( 'conditions', 'an array of condition objects' );
			}

			$conditionId = $item['condition_id'] ?? null;

			if ( ! is_string( $conditionId ) || '' === trim( $conditionId ) ) {
				throw InvalidRequestException::badField( 'conditions', 'objects each carrying a condition_id' );
			}

			$conditions[] = ConditionAssignment::create( $conditionId, $item['value'] ?? null );
		}

		return $conditions;
	}

	/**
	 * @param array<string, mixed> $payload Decoded request body.
	 *
	 * @throws InvalidRequestException When present but not a boolean.
	 */
	private function enabled( array $payload ): bool {
		if ( ! array_key_exists( 'enabled', $payload ) ) {
			return true;
		}

		if ( ! is_bool( $payload['enabled'] ) ) {
			throw InvalidRequestException::badField( 'enabled', 'a boolean' );
		}

		return $payload['enabled'];
	}
}
