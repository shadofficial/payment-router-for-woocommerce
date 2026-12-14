<?php
declare( strict_types=1 );

namespace PRWC\Rest;

/**
 * Who may touch routing configuration.
 *
 * @internal
 *
 * One capability for every endpoint in this namespace, including the
 * simulator. Simulating is a read of the routing configuration -- it returns
 * rule labels, connection uuids and the full decision trace -- so letting a
 * lower-privileged user run it would hand them the configuration they are not
 * allowed to view directly.
 *
 * manage_woocommerce rather than manage_options: this is store configuration,
 * and a shop manager who may configure payment gateways may configure which
 * account they settle to. It is the same decision WooCommerce already lets
 * them make.
 */
final class Permissions {

	public const CAPABILITY = 'manage_woocommerce';

	/**
	 * Not instantiable.
	 */
	private function __construct() {}

	/**
	 * Permission callback for every route in this namespace.
	 *
	 * Returns a bool rather than a WP_Error so that WordPress produces its own
	 * 401 for a logged-out request and 403 for a logged-in one without the
	 * capability. Distinguishing those ourselves would mean telling an
	 * unauthenticated caller that the endpoint exists.
	 */
	public static function manageRouting(): bool {
		return current_user_can( self::CAPABILITY );
	}
}
