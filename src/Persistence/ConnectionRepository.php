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

use PRWC\Contracts\ConnectionDirectoryInterface;
use PRWC\Domain\Connection;
use PRWC\Support\Clock\ClockInterface;
use PRWC\Support\Logging\LoggerInterface;

/**
 * Reads and writes connections.
 *
 * @internal
 *
 * The read path never selects the secrets column. That is not an optimisation:
 * a value that is never loaded cannot be accidentally serialised into a REST
 * response, a log line, or a var_dump in someone's debugging session. Secrets
 * are reachable only through CredentialStore, which is called by the provider
 * adapter and by nothing else.
 *
 * Results are memoised for the request. A cart request asks for connections
 * once per routing decision and a cart can be re-routed several times in one
 * request; the object cache proper is Phase 8's business.
 */
final class ConnectionRepository implements ConnectionDirectoryInterface {

	/**
	 * @var list<Connection>|null
	 */
	private ?array $memoised = null;

	public function __construct(
		private readonly ConnectionMapper $mapper,
		private readonly LoggerInterface $logger,
		private readonly ClockInterface $clock
	) {}

	/**
	 * Every connection, including disabled ones.
	 *
	 * The engine needs the disabled ones too: a decision that silently ignored
	 * a disabled connection could not explain in its trace why the rule
	 * pointing at it was skipped.
	 *
	 * @return list<Connection>
	 */
	public function all(): array {
		if ( null !== $this->memoised ) {
			return $this->memoised;
		}

		global $wpdb;

		$table = TableNames::prefixed( TableNames::CONNECTIONS );

		// The column list is written out rather than being SELECT *, and the
		// secrets column is absent from it deliberately and permanently: a
		// value that is never loaded cannot leak into a response or a log.
		//
		// %i binds the table name as an identifier (WordPress 6.2+; this plugin
		// requires 6.4), so nothing in this statement is interpolated.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table, memoised above.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT uuid, provider_id, label, enabled, is_default, supported_currencies, supported_countries
				 FROM %i ORDER BY id ASC',
				$table
			),
			ARRAY_A
		);

		$this->memoised = $this->mapRows( is_array( $rows ) ? $rows : [] );

		return $this->memoised;
	}

	public function findByUuid( string $uuid ): ?Connection {
		foreach ( $this->all() as $connection ) {
			if ( $connection->uuid() === $uuid ) {
				return $connection;
			}
		}

		return null;
	}

	/**
	 * Insert or update, by uuid.
	 *
	 * Credentials are not touched here. Saving a connection from the admin must
	 * not be able to blank a stored API key as a side effect of a label edit.
	 *
	 * @throws PersistenceException When the write fails.
	 */
	public function save( Connection $connection ): void {
		global $wpdb;

		$table = TableNames::prefixed( TableNames::CONNECTIONS );
		$now   = $this->now();
		$data  = $this->mapper->toRow( $connection, $now );

		$exists = null !== $this->rowId( $connection->uuid() );

		if ( $exists ) {
			$written = $wpdb->update( $table, $data, [ 'uuid' => $connection->uuid() ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$data['created_at'] = $now;
			$written            = $wpdb->insert( $table, $data ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}

		if ( false === $written ) {
			throw PersistenceException::writeFailed( TableNames::CONNECTIONS, 'save a connection' );
		}

		if ( $connection->isDefault() ) {
			$this->demoteOtherDefaults( $connection->uuid() );
		}

		$this->forgetMemo();
	}

	/**
	 * @throws PersistenceException When the delete fails.
	 */
	public function delete( string $uuid ): void {
		global $wpdb;

		$table   = TableNames::prefixed( TableNames::CONNECTIONS );
		$deleted = $wpdb->delete( $table, [ 'uuid' => $uuid ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		if ( false === $deleted ) {
			throw PersistenceException::writeFailed( TableNames::CONNECTIONS, 'delete a connection' );
		}

		$this->forgetMemo();
	}

	/**
	 * Drop the per-request memo. Called after writes, and available to tests.
	 */
	public function forgetMemo(): void {
		$this->memoised = null;
	}

	/**
	 * Exactly one connection may be the default.
	 *
	 * Enforced here rather than by a constraint: MySQL has no partial unique
	 * index, so "unique among rows where is_default = 1" is not expressible.
	 */
	private function demoteOtherDefaults( string $keepUuid ): void {
		global $wpdb;

		$table = TableNames::prefixed( TableNames::CONNECTIONS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table, no cache to invalidate.
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET is_default = 0 WHERE uuid != %s AND is_default = 1',
				$table,
				$keepUuid
			)
		);
	}

	private function rowId( string $uuid ): ?int {
		global $wpdb;

		$table = TableNames::prefixed( TableNames::CONNECTIONS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table, existence probe.
		$id = $wpdb->get_var(
			$wpdb->prepare( 'SELECT id FROM %i WHERE uuid = %s', $table, $uuid )
		);

		return null === $id ? null : (int) $id;
	}

	/**
	 * @param list<array<string, mixed>> $rows Raw rows.
	 *
	 * @return list<Connection>
	 */
	private function mapRows( array $rows ): array {
		$connections = [];

		foreach ( $rows as $row ) {
			try {
				$connections[] = $this->mapper->toDomain( $row );
			} catch ( PersistenceException $error ) {
				// Dropped, not repaired. A connection that cannot be mapped
				// cannot be trusted to describe its own restrictions, and
				// including it could widen what it is allowed to serve.
				$this->logger->error(
					'Skipping an unreadable connection row.',
					[ 'error' => $error->getMessage() ]
				);
			}
		}

		return $connections;
	}

	private function now(): string {
		return gmdate( 'Y-m-d H:i:s', $this->clock->timestamp() );
	}
}

// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
