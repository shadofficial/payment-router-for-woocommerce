<?php
declare( strict_types=1 );

namespace PRWC\Contracts;

/**
 * Where the settings screen lives.
 *
 * An add-on that contributes a section needs to be able to link to it --
 * from its row on the Plugins screen, from a notice, from anywhere outside
 * the screen itself. That means knowing the page slug and the query argument
 * the sections route on.
 *
 * Both were already knowable, by reading PRWC\Admin\AdminPage, which is
 * marked internal and may change in any release. So they are stated here
 * instead, in the one namespace this plugin promises not to break. Nothing
 * else about that class becomes public by being named in this sentence.
 *
 * Constants only, and no WordPress: this namespace is framework-free and
 * bin/verify-architecture.php enforces that. Build the URL on your side --
 *
 *     admin_url( 'admin.php?page=' . Screen::PAGE_SLUG . '&' . Screen::SECTION_ARG . '=' . $id )
 *
 * @since 0.2.0
 */
final class Screen {

	/**
	 * The `page` argument of the settings screen.
	 *
	 * Under WooCommerce in the admin menu, so the full path is
	 * `admin.php?page=prwc-payment-router`.
	 */
	public const PAGE_SLUG = 'prwc-payment-router';

	/**
	 * The query argument that selects a section.
	 *
	 * An add-on's section is addressed by the id it registered with
	 * `window.prwc.registerSection`, so a section registered as
	 * `pro-distribution` is at `...&path=pro-distribution`. Omitted, the
	 * screen opens on its home section.
	 */
	public const SECTION_ARG = 'path';

	/**
	 * Not instantiable.
	 */
	private function __construct() {}
}
