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
 * Creates the connections table.
 *
 * @internal
 *
 * Two separate credential columns, deliberately:
 *
 *   - public_config holds whatever the provider needs the browser to see. For
 *     Stripe that is the publishable key, which Elements requires at mount
 *     time. Encrypting it would mean decrypting it again on every cart
 *     response for no benefit: it is designed to be public.
 *   - secrets holds the encrypted envelope. It is never selected on the
 *     routing path, never returned by the REST layer, and never logged.
 *
 * Keeping them apart makes the dangerous column obvious. A single blob would
 * force the publishable key through decryption on the hot path, and would make
 * "did this response leak a secret?" a question about parsing rather than
 * about which column was selected.
 */
final class CreateConnectionsTable implements MigrationInterface {

	public function version(): string {
		return '2026_11_23_0001';
	}

	public function describe(): string {
		return 'Create the connections table.';
	}

	public function up(): void {
		global $wpdb;

		$table   = TableNames::prefixed( TableNames::CONNECTIONS );
		$collate = $wpdb->get_charset_collate();

		// dbDelta() is idempotent by design: it diffs the existing table against
		// this definition, so re-entering a migration after a timeout is safe.
		// It is also famously fussy -- two spaces after PRIMARY KEY, one field
		// per line, lower-case types -- hence the exact formatting below.
		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			uuid char(36) NOT NULL,
			provider_id varchar(64) NOT NULL,
			label varchar(191) NOT NULL DEFAULT '',
			enabled tinyint(1) NOT NULL DEFAULT 1,
			is_default tinyint(1) NOT NULL DEFAULT 0,
			supported_currencies text NULL,
			supported_countries text NULL,
			public_config longtext NULL,
			secrets longtext NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY uuid (uuid),
			KEY provider_id (provider_id),
			KEY enabled_default (enabled,is_default)
		) {$collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta( $sql );

		if ( ! $this->tableExists( $table ) ) {
			throw MigrationFailedException::forVersion( $this->version(), 'connections table was not created' );
		}
	}

	/**
	 * dbDelta() reports what it intended to do, not what happened, so the
	 * result is verified rather than trusted.
	 */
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
