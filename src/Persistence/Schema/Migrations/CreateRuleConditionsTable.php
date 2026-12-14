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
 * Creates the rule conditions table.
 *
 * @internal
 *
 * One row per configured condition, rather than a JSON column on the rule.
 * The value itself is JSON -- its shape belongs to the condition, and the
 * database has no business knowing it -- but which conditions a rule uses is
 * queryable, which matters for the Phase 4 question "what breaks if this
 * add-on is deactivated?".
 *
 * condition_id is varchar(64) and deliberately not constrained to a known set:
 * add-ons register their own, and a rule referencing a condition whose add-on
 * is currently inactive must survive a round trip through storage rather than
 * being silently dropped on save.
 */
final class CreateRuleConditionsTable implements MigrationInterface {

	public function version(): string {
		return '2026_11_23_0003';
	}

	public function describe(): string {
		return 'Create the rule conditions table.';
	}

	public function up(): void {
		global $wpdb;

		$table   = TableNames::prefixed( TableNames::RULE_CONDITIONS );
		$collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			rule_uuid char(36) NOT NULL,
			condition_id varchar(64) NOT NULL,
			value longtext NULL,
			sort_order int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY rule_uuid (rule_uuid,sort_order),
			KEY condition_id (condition_id)
		) {$collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta( $sql );

		if ( ! $this->tableExists( $table ) ) {
			throw MigrationFailedException::forVersion( $this->version(), 'rule conditions table was not created' );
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
