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
 * Creates the webhook events table.
 *
 * @internal
 *
 * This table is a replay guard, not a log. Providers retry deliveries -- that
 * is the contract, and it is why webhooks are reliable -- so the same event
 * will arrive more than once, and processing it twice would refund twice or
 * complete an order twice.
 *
 * The UNIQUE KEY on (connection_uuid, event_id) is the guard itself. Checking
 * for a row and then inserting one would leave a window between the two in
 * which a concurrent delivery passes the same check; letting the database
 * reject the duplicate insert has no such window. Two deliveries racing means
 * one INSERT succeeds and the other does not, which is exactly the required
 * answer.
 *
 * Scoped per connection because event ids are only unique within a provider
 * account.
 */
final class CreateWebhookEventsTable implements MigrationInterface {

	public function version(): string {
		return '2026_11_26_0004';
	}

	public function describe(): string {
		return 'Create the webhook events table.';
	}

	public function up(): void {
		global $wpdb;

		$table   = TableNames::prefixed( TableNames::WEBHOOK_EVENTS );
		$collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			connection_uuid char(36) NOT NULL,
			event_id varchar(191) NOT NULL,
			event_type varchar(64) NOT NULL,
			payment_reference varchar(191) NOT NULL DEFAULT '',
			received_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY delivery (connection_uuid,event_id),
			KEY payment_reference (payment_reference),
			KEY received_at (received_at)
		) {$collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta( $sql );

		if ( ! $this->tableExists( $table ) ) {
			throw MigrationFailedException::forVersion( $this->version(), 'webhook events table was not created' );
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
