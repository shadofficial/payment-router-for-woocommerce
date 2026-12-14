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

namespace PRWC\Persistence\Schema\Migrations;

use PRWC\Persistence\Schema\MigrationFailedException;
use PRWC\Persistence\Schema\MigrationInterface;
use PRWC\Persistence\TableNames;

/**
 * Creates the rules table.
 *
 * @internal
 *
 * connection_uuid is a uuid rather than a foreign key to connections.id. No
 * foreign key constraint: WordPress hosts vary in storage engine, and a
 * constraint that fails to apply silently is worse than none. The engine
 * already treats a rule pointing at a missing connection as "skip this rule
 * and carry on", so a dangling reference degrades rather than breaks.
 */
final class CreateRulesTable implements MigrationInterface {

	public function version(): string {
		return '2026_11_23_0002';
	}

	public function describe(): string {
		return 'Create the rules table.';
	}

	public function up(): void {
		global $wpdb;

		$table   = TableNames::prefixed( TableNames::RULES );
		$collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			uuid char(36) NOT NULL,
			label varchar(191) NOT NULL DEFAULT '',
			position int(11) NOT NULL DEFAULT 0,
			enabled tinyint(1) NOT NULL DEFAULT 1,
			connection_uuid char(36) NOT NULL,
			match_type varchar(8) NOT NULL DEFAULT 'all',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY uuid (uuid),
			KEY evaluation_order (enabled,position),
			KEY connection_uuid (connection_uuid)
		) {$collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta( $sql );

		if ( ! $this->tableExists( $table ) ) {
			throw MigrationFailedException::forVersion( $this->version(), 'rules table was not created' );
		}
	}

	private function tableExists( string $table ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- schema check, nothing to cache.
		$found = $wpdb->get_var(
			$wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) )
		);

		return is_string( $found ) && $found === $table;
	}
}

// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
