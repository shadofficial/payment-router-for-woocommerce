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

use PRWC\Domain\Rule;
use PRWC\Support\Clock\ClockInterface;
use PRWC\Support\Logging\LoggerInterface;

/**
 * Reads and writes rules together with their conditions.
 *
 * @internal
 *
 * Two queries, never N+1. Rules and all of their conditions are fetched in one
 * round trip each and stitched in PHP. A per-rule condition query would put one
 * query per rule on the cart path, which is the hottest path this plugin has.
 */
final class RuleRepository {

	/**
	 * @var list<Rule>|null
	 */
	private ?array $memoised = null;

	public function __construct(
		private readonly RuleMapper $mapper,
		private readonly LoggerInterface $logger,
		private readonly ClockInterface $clock
	) {}

	/**
	 * Every rule, in evaluation order, including disabled ones.
	 *
	 * Ordered here as well as in the engine. The engine sorts because it cannot
	 * trust its caller; this orders because an ORDER BY on an indexed column is
	 * free and keeps the simulator's listing stable.
	 *
	 * @return list<Rule>
	 */
	public function all(): array {
		if ( null !== $this->memoised ) {
			return $this->memoised;
		}

		global $wpdb;

		$rulesTable      = TableNames::prefixed( TableNames::RULES );
		$conditionsTable = TableNames::prefixed( TableNames::RULE_CONDITIONS );

		// %i binds the table name as an identifier (WordPress 6.2+; this plugin
		// requires 6.4), so nothing here is interpolated into SQL.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table, memoised above.
		$ruleRows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT uuid, label, position, enabled, connection_uuid, match_type
				 FROM %i ORDER BY position ASC, uuid ASC',
				$rulesTable
			),
			ARRAY_A
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table, memoised above.
		$conditionRows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT rule_uuid, condition_id, value
				 FROM %i ORDER BY rule_uuid ASC, sort_order ASC',
				$conditionsTable
			),
			ARRAY_A
		);

		$this->memoised = $this->stitch(
			is_array( $ruleRows ) ? $ruleRows : [],
			is_array( $conditionRows ) ? $conditionRows : []
		);

		return $this->memoised;
	}

	public function findByUuid( string $uuid ): ?Rule {
		foreach ( $this->all() as $rule ) {
			if ( $rule->uuid() === $uuid ) {
				return $rule;
			}
		}

		return null;
	}

	/**
	 * Insert or update a rule and replace its conditions.
	 *
	 * Conditions are deleted and re-inserted rather than diffed. A rule's
	 * condition list is small, ordered, and meaningless partially applied, so
	 * replacing it wholesale is both simpler and safer than reconciling it.
	 *
	 * @throws PersistenceException When the write fails.
	 */
	public function save( Rule $rule ): void {
		global $wpdb;

		$rulesTable      = TableNames::prefixed( TableNames::RULES );
		$conditionsTable = TableNames::prefixed( TableNames::RULE_CONDITIONS );
		$now             = $this->now();

		// Encoded before any write, so that an unencodable condition value
		// aborts before the rule row has been touched.
		$conditionRows = $this->mapper->conditionRows( $rule );
		$data          = $this->mapper->toRow( $rule, $now );

		if ( null !== $this->rowId( $rule->uuid() ) ) {
			$written = $wpdb->update( $rulesTable, $data, [ 'uuid' => $rule->uuid() ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$data['created_at'] = $now;
			$written            = $wpdb->insert( $rulesTable, $data ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}

		if ( false === $written ) {
			throw PersistenceException::writeFailed( TableNames::RULES, 'save a rule' );
		}

		$wpdb->delete( $conditionsTable, [ 'rule_uuid' => $rule->uuid() ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		foreach ( $conditionRows as $row ) {
			if ( false === $wpdb->insert( $conditionsTable, $row ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				throw PersistenceException::writeFailed( TableNames::RULE_CONDITIONS, 'save a condition' );
			}
		}

		$this->forgetMemo();
	}

	/**
	 * @throws PersistenceException When the delete fails.
	 */
	public function delete( string $uuid ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$deleted = $wpdb->delete(
			TableNames::prefixed( TableNames::RULES ),
			[ 'uuid' => $uuid ]
		);

		if ( false === $deleted ) {
			throw PersistenceException::writeFailed( TableNames::RULES, 'delete a rule' );
		}

		// Conditions are removed after the rule, so an interrupted delete leaves
		// orphaned conditions rather than a rule with no conditions. An orphan
		// is invisible; a rule with no conditions matches nothing and would look
		// like a bug to the merchant.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete(
			TableNames::prefixed( TableNames::RULE_CONDITIONS ),
			[ 'rule_uuid' => $uuid ]
		);

		$this->forgetMemo();
	}

	public function forgetMemo(): void {
		$this->memoised = null;
	}

	/**
	 * @param list<array<string, mixed>> $ruleRows      Rule rows in order.
	 * @param list<array<string, mixed>> $conditionRows All condition rows.
	 *
	 * @return list<Rule>
	 */
	private function stitch( array $ruleRows, array $conditionRows ): array {
		$grouped = [];

		foreach ( $conditionRows as $row ) {
			$ruleUuid = $row['rule_uuid'] ?? null;

			if ( is_string( $ruleUuid ) ) {
				$grouped[ $ruleUuid ][] = $row;
			}
		}

		$rules = [];

		foreach ( $ruleRows as $row ) {
			$uuid = $row['uuid'] ?? null;

			try {
				$rules[] = $this->mapper->toDomain(
					$row,
					is_string( $uuid ) ? ( $grouped[ $uuid ] ?? [] ) : []
				);
			} catch ( PersistenceException $error ) {
				// A rule that cannot be read is dropped rather than guessed at.
				// Dropping it can only remove a route, never create one.
				$this->logger->error(
					'Skipping an unreadable rule row.',
					[ 'error' => $error->getMessage() ]
				);
			}
		}

		return $rules;
	}

	private function rowId( string $uuid ): ?int {
		global $wpdb;

		$table = TableNames::prefixed( TableNames::RULES );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table, existence probe.
		$id = $wpdb->get_var(
			$wpdb->prepare( 'SELECT id FROM %i WHERE uuid = %s', $table, $uuid )
		);

		return null === $id ? null : (int) $id;
	}

	private function now(): string {
		return gmdate( 'Y-m-d H:i:s', $this->clock->timestamp() );
	}
}

// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
