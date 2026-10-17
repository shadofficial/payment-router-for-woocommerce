<?php
/**
 * Uninstall routine.
 *
 * Deleting a merchant's payment history because they clicked "Delete" on a
 * plugin row is not a recoverable mistake, so data removal is OPT-IN. Without
 * the explicit setting, uninstalling leaves transactions, routing logs and
 * webhook history intact.
 *
 * Encrypted credentials are the exception: they are always removed, because
 * leaving API keys in the database of a site that no longer uses them is a
 * liability with no upside.
 *
 * @package WPR
 */

declare( strict_types=1 );

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove plugin data for the current site.
 */
function wpr_uninstall_site(): void {
	global $wpdb;

	// Credentials always go.
	$wpdb->query(
		"DELETE FROM {$wpdb->prefix}wpr_connections WHERE 1 = 1"
	); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall, no cache to invalidate.

	$purge_everything = (bool) get_option( 'wpr_delete_data_on_uninstall', false );

	if ( ! $purge_everything ) {
		return;
	}

	$tables = [
		'wpr_routing_logs',
		'wpr_webhook_events',
		'wpr_transactions',
		'wpr_rule_conditions',
		'wpr_rules',
		'wpr_connections',
	];

	foreach ( $tables as $table ) {
		$name = $wpdb->prefix . $table;

		// Table names cannot be bound as placeholders. The value is not
		// user-supplied -- it comes from the hard-coded list above -- and is
		// escaped defensively regardless.
		$wpdb->query( 'DROP TABLE IF EXISTS `' . str_replace( '`', '', $name ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
	}

	$options = [
		'wpr_schema_version',
		'wpr_migration_lock',
		'wpr_settings',
		'wpr_delete_data_on_uninstall',
	];

	foreach ( $options as $option ) {
		delete_option( $option );
	}
}

if ( is_multisite() ) {
	// Each site in the network has its own tables and options.
	$wpr_sites = get_sites(
		[
			'fields' => 'ids',
			'number' => 0,
		]
	);

	foreach ( $wpr_sites as $wpr_site_id ) {
		switch_to_blog( (int) $wpr_site_id );
		wpr_uninstall_site();
		restore_current_blog();
	}

	unset( $wpr_sites, $wpr_site_id );
} else {
	wpr_uninstall_site();
}
