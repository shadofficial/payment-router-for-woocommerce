<?php
declare( strict_types=1 );

namespace PRWC\Rest;

use PRWC\Domain\ConditionAssignment;
use PRWC\Domain\InvalidValueException;

/**
 * Reads the conditions out of a rule request, for every kind of rule.
 *
 * @internal
 */
final class ConditionsPayload {

	private function __construct() {}

	/**
	 * @param mixed $raw The request's `conditions` value.
	 *
	 * @return list<ConditionAssignment>
	 *
	 * @throws InvalidRequestException When conditions are malformed.
	 */
	public static function parse( mixed $raw ): array {
		if ( null === $raw ) {
			return [];
		}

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

			try {
				$conditions[] = ConditionAssignment::create( $conditionId, $item['value'] ?? null );
			} catch ( InvalidValueException $error ) {
				unset( $error );

				throw InvalidRequestException::badField( 'conditions', 'objects each carrying a condition_id' );
			}
		}

		return $conditions;
	}
}
