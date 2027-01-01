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
 * @package PRWC
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove plugin data for the current site.
 */
function prwc_uninstall_site(): void {
	global $wpdb;

	// Credentials always go.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall, no cache to invalidate.
	$wpdb->query(
		"DELETE FROM {$wpdb->prefix}prwc_connections WHERE 1 = 1"
	);

	// Bookkeeping for the review request: no use to anyone once the plugin
	// is gone, so it goes whatever the data setting says.
	delete_option( 'prwc_first_live_payment_at' );

	$purge_everything = (bool) get_option( 'prwc_delete_data_on_uninstall', false );

	if ( ! $purge_everything ) {
		return;
	}

	$tables = [
		'prwc_routing_logs',
		'prwc_webhook_events',
		'prwc_transactions',
		'prwc_rule_conditions',
		'prwc_rules',
		'prwc_connections',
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
		'prwc_schema_version',
		'prwc_migration_lock',
		'prwc_settings',
		'prwc_gateway_rules',
		'prwc_delete_data_on_uninstall',
	];

	foreach ( $options as $option ) {
		delete_option( $option );
	}
}

if ( is_multisite() ) {
	// Each site in the network has its own tables and options.
	$prwc_sites = get_sites(
		[
			'fields' => 'ids',
			'number' => 0,
		]
	);

	foreach ( $prwc_sites as $prwc_site_id ) {
		switch_to_blog( (int) $prwc_site_id );
		prwc_uninstall_site();
		restore_current_blog();
	}

	unset( $prwc_sites, $prwc_site_id );
} else {
	prwc_uninstall_site();
}

// Each admin's answer to the review request. User meta is shared by every
// site in a network, so this runs once rather than per site.
delete_metadata( 'user', 0, 'prwc_review_prompt', '', true );
