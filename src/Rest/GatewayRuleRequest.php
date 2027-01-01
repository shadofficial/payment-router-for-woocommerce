<?php
declare( strict_types=1 );

namespace PRWC\Rest;

use PRWC\Domain\InvalidValueException;
use PRWC\Domain\MatchType;
use PRWC\Routing\Gateways\GatewayAction;
use PRWC\Routing\Gateways\GatewayRule;

/**
 * Turns a request body into payment method rules.
 *
 * @internal
 *
 * Allowlists throughout: an action and a match type from their fixed sets,
 * payment methods only from those installed on the store, and bounded sizes,
 * so a request cannot store a rule that names something that does not exist.
 */
final class GatewayRuleRequest {

	/**
	 * The limits below are repeated in the error messages, which must be
	 * literal text.
	 */
	public const MAX_RULES = 50;

	private const MAX_LABEL = 191;

	private const MAX_CONDITIONS = 20;

	private const UUID = '/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/';

	/**
	 * @param mixed        $raw   The request's `rules` value.
	 * @param list<string> $known Ids of the payment methods installed.
	 *
	 * @return list<GatewayRule>
	 *
	 * @throws InvalidRequestException When the rules are malformed.
	 */
	public function toDomain( mixed $raw, array $known ): array {
		// Keys 0, 1, 2... in order. Written out rather than with PHP's list
		// check, which Plugin Check ties to WordPress 6.5; this plugin
		// supports 6.4.
		if ( ! is_array( $raw ) || array_values( $raw ) !== $raw ) {
			throw InvalidRequestException::badField( 'rules', 'a list of rules' );
		}

		if ( count( $raw ) > self::MAX_RULES ) {
			throw InvalidRequestException::badField( 'rules', 'at most 50 rules' );
		}

		$rules = [];
		$seen  = [];

		foreach ( $raw as $item ) {
			if ( ! is_array( $item ) ) {
				throw InvalidRequestException::badField( 'rules', 'a list of rule objects' );
			}

			$rule = $this->rule( $item, $known );

			if ( isset( $seen[ $rule->uuid() ] ) ) {
				throw InvalidRequestException::badField( 'rules', 'rules with distinct identifiers' );
			}

			$seen[ $rule->uuid() ] = true;
			$rules[]               = $rule;
		}

		return $rules;
	}

	/**
	 * @param array<mixed> $item  One rule.
	 * @param list<string> $known Ids of the payment methods installed.
	 *
	 * @throws InvalidRequestException When the rule is malformed.
	 */
	private function rule( array $item, array $known ): GatewayRule {
		$uuid = $item['uuid'] ?? '';

		if ( ! is_string( $uuid ) ) {
			throw InvalidRequestException::badField( 'uuid', 'a string' );
		}

		// A new rule arrives without one; anything sent must be a real uuid.
		if ( '' === $uuid ) {
			$uuid = wp_generate_uuid4();
		} elseif ( 1 !== preg_match( self::UUID, $uuid ) ) {
			throw InvalidRequestException::badField( 'uuid', 'a uuid' );
		}

		$label = $item['label'] ?? '';

		if ( ! is_string( $label ) || mb_strlen( $label ) > self::MAX_LABEL ) {
			throw InvalidRequestException::badField( 'label', 'a string of at most 191 characters' );
		}

		$enabled = $item['enabled'] ?? true;

		if ( ! is_bool( $enabled ) ) {
			throw InvalidRequestException::badField( 'enabled', 'a boolean' );
		}

		$action = GatewayAction::tryFrom( is_string( $item['action'] ?? null ) ? $item['action'] : '' );

		if ( null === $action ) {
			throw InvalidRequestException::badField( 'action', 'either "hide" or "only"' );
		}

		$matchType = MatchType::tryFrom( is_string( $item['match_type'] ?? null ) ? $item['match_type'] : MatchType::All->value );

		if ( null === $matchType ) {
			throw InvalidRequestException::badField( 'match_type', 'either "all" or "any"' );
		}

		$conditions = ConditionsPayload::parse( $item['conditions'] ?? [] );

		if ( [] === $conditions || count( $conditions ) > self::MAX_CONDITIONS ) {
			throw InvalidRequestException::badField( 'conditions', 'between 1 and 20 conditions' );
		}

		$ids = $item['gateway_ids'] ?? null;

		if ( ! is_array( $ids ) || [] === $ids ) {
			throw InvalidRequestException::badField( 'gateway_ids', 'at least one payment method' );
		}

		foreach ( $ids as $id ) {
			if ( ! is_string( $id ) || ! in_array( $id, $known, true ) ) {
				throw InvalidRequestException::badField( 'gateway_ids', 'payment methods installed on this store' );
			}
		}

		try {
			return GatewayRule::create(
				$uuid,
				sanitize_text_field( $label ),
				$enabled,
				$matchType,
				$conditions,
				$action,
				array_values( $ids )
			);
		} catch ( InvalidValueException $error ) {
			unset( $error );

			throw InvalidRequestException::badField( 'rules', 'complete rules' );
		}
	}
}
