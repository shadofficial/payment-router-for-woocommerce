<?php
declare( strict_types=1 );

namespace PRWC\Persistence;

use PRWC\Domain\ConditionAssignment;
use PRWC\Domain\InvalidValueException;
use PRWC\Domain\MatchType;
use PRWC\Routing\Gateways\GatewayAction;
use PRWC\Routing\Gateways\GatewayRule;
use PRWC\Support\Logging\LoggerInterface;

/**
 * Reads and writes the payment method rules.
 *
 * @internal
 *
 * One option rather than a table. There are a handful of these rules, they
 * are always read and saved as a whole list -- order matters, and a reorder
 * is a rewrite anyway -- and an option needs no migration.
 *
 * Reads are tolerant: an entry that no longer makes sense is skipped and
 * logged, so one bad entry costs that rule rather than every rule on the
 * checkout.
 */
final class GatewayRuleStore {

	public const OPTION = 'prwc_gateway_rules';

	/**
	 * @var list<GatewayRule>|null
	 */
	private ?array $memoised = null;

	public function __construct(
		private readonly LoggerInterface $logger
	) {}

	/**
	 * Every rule, in order, including disabled ones.
	 *
	 * @return list<GatewayRule>
	 */
	public function all(): array {
		if ( null !== $this->memoised ) {
			return $this->memoised;
		}

		$raw   = get_option( self::OPTION, [] );
		$rules = [];

		foreach ( is_array( $raw ) ? $raw : [] as $index => $entry ) {
			$rule = is_array( $entry ) ? $this->fromArray( $entry ) : null;

			if ( null === $rule ) {
				$this->logger->warning(
					'A stored payment method rule could not be read and was skipped.',
					[ 'index' => $index ]
				);

				continue;
			}

			$rules[] = $rule;
		}

		$this->memoised = $rules;

		return $rules;
	}

	/**
	 * Replace every rule with these, in this order.
	 *
	 * @param list<GatewayRule> $rules The rules.
	 *
	 * @throws PersistenceException When the option cannot be written.
	 */
	public function replace( array $rules ): void {
		$rows = array_map( [ $this, 'toArray' ], array_values( $rules ) );

		// update_option() returns false both on failure and when nothing
		// changed, so an unchanged list is told apart by reading it back.
		if ( ! update_option( self::OPTION, $rows, true ) && get_option( self::OPTION ) !== $rows ) {
			throw PersistenceException::writeFailed( 'prwc_gateway_rules', 'save payment method rules' );
		}

		$this->memoised = array_values( $rules );
	}

	/**
	 * @return array<string, mixed>
	 */
	private function toArray( GatewayRule $rule ): array {
		return [
			'uuid'        => $rule->uuid(),
			'label'       => $rule->label(),
			'enabled'     => $rule->isEnabled(),
			'match_type'  => $rule->matchType()->value,
			'action'      => $rule->action()->value,
			'gateway_ids' => $rule->gatewayIds(),
			'conditions'  => array_map(
				static fn ( ConditionAssignment $condition ): array => [
					'condition_id' => $condition->conditionId(),
					'value'        => $condition->value(),
				],
				$rule->conditions()
			),
		];
	}

	/**
	 * @param array<mixed> $entry One stored rule.
	 */
	private function fromArray( array $entry ): ?GatewayRule {
		$action    = GatewayAction::tryFrom( is_string( $entry['action'] ?? null ) ? $entry['action'] : '' );
		$matchType = MatchType::tryFrom( is_string( $entry['match_type'] ?? null ) ? $entry['match_type'] : '' );
		$uuid      = $entry['uuid'] ?? null;
		$ids       = $entry['gateway_ids'] ?? null;

		if ( null === $action || null === $matchType || ! is_string( $uuid ) || ! is_array( $ids ) ) {
			return null;
		}

		try {
			$conditions = [];

			foreach ( is_array( $entry['conditions'] ?? null ) ? $entry['conditions'] : [] as $condition ) {
				$id = is_array( $condition ) ? ( $condition['condition_id'] ?? null ) : null;

				if ( ! is_string( $id ) ) {
					return null;
				}

				$conditions[] = ConditionAssignment::create( $id, $condition['value'] ?? null );
			}

			return GatewayRule::create(
				$uuid,
				is_string( $entry['label'] ?? null ) ? $entry['label'] : '',
				true === ( $entry['enabled'] ?? true ),
				$matchType,
				$conditions,
				$action,
				array_values( $ids )
			);
		} catch ( InvalidValueException $error ) {
			unset( $error );

			return null;
		}
	}
}
