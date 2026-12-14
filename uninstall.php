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
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall, no cache to invalidate.
	$wpdb->query(
		"DELETE FROM {$wpdb->prefix}wpr_connections WHERE 1 = 1"
	);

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
		// %i binds the table name as an identifier (WordPress 6.2+; this plugin
		// requires 6.4), so the name is quoted and escaped by the database
		// layer. This replaced a hand-rolled str_replace() of backticks: the
		// value was never user-supplied, but escaping an identifier by hand is
		// the kind of thing that is correct until someone extends the list.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall, no cache to invalidate.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $table ) );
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
