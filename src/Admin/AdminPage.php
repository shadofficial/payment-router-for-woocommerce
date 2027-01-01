<?php
declare( strict_types=1 );

namespace PRWC\Admin;

use PRWC\Contracts\Hooks;
use PRWC\Contracts\Screen;
use PRWC\Rest\Permissions;
use PRWC\Rest\RestRoutes;
use PRWC\Support\Crypto\CryptoException;
use PRWC\Support\Crypto\KeyProviderInterface;
use PRWC\Platform\WordPress\Checkout\RouterGateway;
use PRWC\Platform\WordPress\Crypto\WpConfigKeyProvider;

/**
 * The settings screen, and the one script tag that boots it.
 *
 * @internal
 *
 * The page itself renders an empty container. Everything else is the React
 * application, which talks to prwc/v1 -- so the admin has exactly one way to
 * change routing configuration, and it is the same way an integration would do
 * it. A screen that posted to admin-post.php as well would be a second write
 * path with its own validation, and the two would drift.
 *
 * Its own page under the WooCommerce menu, routed client-side. The sections
 * are a `path` query argument -- `admin.php?page=prwc-payment-router&path=rules`
 * -- which React reads and swaps without a page load.
 *
 * An earlier version registered this as routes inside WooCommerce Admin's
 * single-page app. That forced the URL into WooCommerce's shape and, more
 * awkwardly, meant every section had to be registered in PHP as well: the
 * allowed-page list is keyed by the full slug, so an unregistered sub-path
 * was refused outright with "Sorry, you are not allowed to access this page"
 * before any JavaScript ran. Owning the page removes both problems -- `path`
 * is an ordinary query argument on a page WordPress already allows.
 */
final class AdminPage {

	/**
	 * The screen's `page` argument.
	 *
	 * Defined by PRWC\Contracts\Screen, which is the copy add-ons are
	 * allowed to read. Stated once, in the public namespace, so the menu and
	 * every add-on linking to it cannot disagree.
	 */
	public const MENU_SLUG = Screen::PAGE_SLUG;

	/**
	 * The admin bundle's script handle.
	 *
	 * Public because an add-on needs it to declare a dependency, which is
	 * how it gets its script to run after this one and find the registry
	 * waiting. Passed to Hooks::ADMIN_ASSETS as well, so a listener does not
	 * have to name this class.
	 */
	public const SCRIPT_HANDLE = 'prwc-admin';

	/**
	 * Where the "Buy me a coffee" link on the Plugins screen points.
	 */
	public const DONATE_URL = 'https://buymeacoffee.com/subscribeme';

	public function __construct(
		private readonly string $pluginFile,
		private readonly string $version,
		private readonly PromotedExtensions $extensions,
		private readonly KeyProviderInterface $keys,
		private readonly ReviewPrompt $reviewPrompt
	) {}

	public function register(): void {
		add_action( 'admin_menu', [ $this, 'addMenu' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ] );

		// "Settings" on this plugin's row on the Plugins screen. The filter
		// name carries the plugin's basename, so it fires for this plugin
		// only -- no need to check which row is being rendered.
		add_filter(
			'plugin_action_links_' . plugin_basename( $this->pluginFile ),
			[ $this, 'addActionLinks' ]
		);

		add_filter( 'plugin_row_meta', [ $this, 'addRowMeta' ], 10, 2 );
	}

	/**
	 * Add a "Buy me a coffee" link beside "View details" on the Plugins screen.
	 *
	 * The row's meta line, not its action links: actions are things to do to
	 * the plugin, while meta is where WordPress itself puts links about it.
	 * Shown on this plugin's row only, and nowhere else in the admin -- a
	 * donation link that follows people around is a nag, and the plugin
	 * guidelines treat it as one.
	 *
	 * @param mixed $links Existing meta links.
	 * @param mixed $file  Basename of the plugin whose row is being rendered.
	 *
	 * @return array<int|string, string>
	 */
	public function addRowMeta( $links, $file ): array {
		$links = is_array( $links ) ? $links : [];

		if ( plugin_basename( $this->pluginFile ) !== $file ) {
			return $links;
		}

		$links['prwc_donate'] = sprintf(
			'<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
			esc_url( self::DONATE_URL ),
			esc_html__( '☕ Buy me a coffee', 'payment-router-for-woocommerce' )
		);

		return $links;
	}

	/**
	 * Add a Settings link to the plugin's row on the Plugins screen.
	 *
	 * Prepended rather than appended, which is where WordPress core and most
	 * plugins put it, so it lands where people already look.
	 *
	 * Capability-gated: someone who cannot open the screen is not offered a
	 * link to it. This is a courtesy rather than a control -- the screen
	 * checks the capability itself, and the Plugins screen is already behind
	 * activate_plugins -- but a link that leads to "you are not allowed" is a
	 * small lie about what the reader can do.
	 *
	 * @param mixed $links Existing action links, keyed by action.
	 *
	 * @return array<string, string>
	 */
	public function addActionLinks( $links ): array {
		$links = is_array( $links ) ? $links : [];

		if ( ! current_user_can( Permissions::CAPABILITY ) ) {
			return $links;
		}

		$settings = sprintf(
			'<a href="%1$s">%2$s</a>',
			esc_url( $this->pageUrl() ),
			esc_html__( 'Settings', 'payment-router-for-woocommerce' )
		);

		return array_merge( [ 'prwc_settings' => $settings ], $links );
	}

	/**
	 * Add the screen under WooCommerce.
	 *
	 * Same capability as the REST layer. Two different answers to "who may
	 * configure routing?" would eventually disagree, and the one that mattered
	 * would be whichever an attacker found first.
	 */
	public function addMenu(): void {
		$this->connectToWooCommerce();

		add_submenu_page(
			'woocommerce',
			__( 'Payment Router', 'payment-router-for-woocommerce' ),
			__( 'Payment Router', 'payment-router-for-woocommerce' ),
			Permissions::CAPABILITY,
			self::MENU_SLUG,
			[ $this, 'render' ]
		);
	}

	/**
	 * @param string $hookSuffix Screen identifier supplied by WordPress.
	 */
	public function enqueue( string $hookSuffix ): void {
		if ( ! $this->isOurScreen( $hookSuffix ) ) {
			return;
		}

		$base  = plugin_dir_path( $this->pluginFile ) . 'assets/admin/build/';
		$asset = $base . 'index.asset.php';

		if ( ! is_readable( $asset ) ) {
			// A checkout from git has no build output. Say so plainly rather
			// than enqueuing a script that does not exist and leaving a blank
			// screen with a 404 in the console.
			add_action( 'admin_notices', [ $this, 'renderMissingBuildNotice' ] );

			return;
		}

		/**
		 * Generated at build time by @wordpress/scripts.
		 *
		 * @var array{dependencies: list<string>, version: string} $manifest
		 */
		$manifest = require $asset;
		$url      = plugin_dir_url( $this->pluginFile ) . 'assets/admin/build/';

		$dependencies = $manifest['dependencies'];

		wp_enqueue_script(
			self::SCRIPT_HANDLE,
			$url . 'index.js',
			$dependencies,
			$manifest['version'],
			true
		);

		// No dependency on wp-components: this screen's styling is
		// self-contained (Tailwind plus the components under
		// assets/admin/src/components/ui), so pulling in core's component
		// stylesheet would download CSS nothing on the page uses.
		wp_enqueue_style(
			self::SCRIPT_HANDLE,
			$url . 'style-index.css',
			[],
			$manifest['version']
		);

		wp_add_inline_script(
			self::SCRIPT_HANDLE,
			'window.prwcAdminSettings = ' . wp_json_encode( $this->settings() ) . ';',
			'before'
		);

		wp_set_script_translations(
			self::SCRIPT_HANDLE,
			'payment-router-for-woocommerce',
			plugin_dir_path( $this->pluginFile ) . 'languages'
		);

		/**
		 * Fires once this screen's assets are enqueued.
		 *
		 * After the enqueue rather than before: a listener's whole purpose
		 * is to depend on the handle, and depending on a handle that has not
		 * been registered yet is how a script silently fails to load.
		 *
		 * @since 0.2.0
		 *
		 * @param string $handle Script handle of the admin bundle.
		 */
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- the name is a Hooks:: constant, which the sniff cannot resolve; PRWC\Tests\Unit\Contracts\HooksTest asserts every one of them is prefixed.
		do_action( Hooks::ADMIN_ASSETS, self::SCRIPT_HANDLE );
	}

	/**
	 * Give this screen WooCommerce's own header and breadcrumbs.
	 *
	 * wc_admin_connect_page() is the counterpart to wc_admin_register_page():
	 * rather than turning the screen into a route inside WooCommerce Admin's
	 * single-page app -- which would take the URL with it -- it tells
	 * WooCommerce that an ordinary wp-admin page belongs to it. WooCommerce
	 * then renders its header above whatever the page outputs.
	 *
	 * So the screen keeps its own page and its own client-side routing, and
	 * still sits inside WooCommerce rather than beside it.
	 *
	 * screen_id has to match what PageController::get_current_screen_id()
	 * reports for this page, which for a submenu of `woocommerce` is the
	 * menu slug prefixed with the parent.
	 */
	private function connectToWooCommerce(): void {
		if ( ! function_exists( 'wc_admin_connect_page' ) ) {
			return;
		}

		wc_admin_connect_page(
			[
				'id'        => self::MENU_SLUG,
				'screen_id' => 'woocommerce_page_' . self::MENU_SLUG,
				'title'     => __( 'Payment Router', 'payment-router-for-woocommerce' ),
				'parent'    => 'woocommerce',
			]
		);
	}

	/**
	 * Whether this screen should carry the application.
	 *
	 * One screen. Enqueuing a React bundle across wp-admin is a cost every
	 * other plugin's screen would pay for this one.
	 *
	 * @param string $hookSuffix Screen identifier supplied by WordPress.
	 */
	private function isOurScreen( string $hookSuffix ): bool {
		return 'woocommerce_page_' . self::MENU_SLUG === $hookSuffix;
	}

	/**
	 * Where the screen lives, for links that point at it.
	 */
	private function pageUrl(): string {
		return admin_url( 'admin.php?page=' . self::MENU_SLUG );
	}

	/**
	 * Render the mount point.
	 *
	 * The capability is checked again here. add_submenu_page() already gates
	 * the menu entry, but the callback is reachable by anyone who knows the
	 * page slug, and "it is not in the menu" is not an access control.
	 */
	public function render(): void {
		if ( ! current_user_can( Permissions::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to configure payment routing.', 'payment-router-for-woocommerce' ) );
		}

		// hide-if-no-js matches what core puts on the block editor's container:
		// with scripting off, nothing will ever replace the skeleton, and a
		// placeholder that pulses forever is worse than an empty screen.
		//
		// `wrap` goes on this element, a direct child of #wpbody-content, and
		// nowhere inside it. WooCommerce's header script looks up the page's
		// `.wrap` anywhere on the page and inserts its header beside it as a
		// sibling, which throws if the match is nested -- as it was when the
		// class sat on the application's own container.
		printf(
			'<div class="wrap hide-if-no-js" id="prwc-admin-root">%s</div>',
			$this->placeholder() // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup assembled in placeholder(); its one translatable string is escaped there.
		);
	}

	/**
	 * What stands in until the application mounts.
	 *
	 * This used to be the word "Loading…", which made the screen arrive in
	 * three states rather than two: the text, then React's skeleton, then the
	 * real thing. The text was the only one that looked like a different
	 * page, and it is the one nobody needs -- so it is now the same skeleton
	 * React renders, and the handoff is invisible.
	 *
	 * The markup is deliberately duplicated from the shell rather than
	 * shared. Nothing can render React's components before React has loaded,
	 * and the alternative -- a blank container -- flashes empty for however
	 * long the bundle takes to parse. Only the outer frame is repeated here,
	 * so the two copies cannot drift far: the panel, a header bar and a tab
	 * strip, which is what React paints first and what does not depend on
	 * any data.
	 *
	 * Classes rather than inline styles, because the stylesheet is enqueued
	 * on this screen and is already in the page by the time this renders.
	 */
	private function placeholder(): string {
		$bone = '<span aria-hidden="true" class="block animate-pulse rounded-md bg-surface-200 %s"></span>';

		$rows = '';

		for ( $i = 0; $i < 3; $i++ ) {
			$rows .= '<div class="prwc-card flex items-center gap-4 p-4 pl-5">'
				. sprintf( $bone, 'h-7 w-7 rounded-lg' )
				. '<div class="flex-1 space-y-2">'
				. sprintf( $bone, 'h-3.5 w-2/3 max-w-sm' )
				. sprintf( $bone, 'h-3 w-24' )
				. '</div>'
				. sprintf( $bone, 'h-8 w-20 shrink-0 rounded-lg' )
				. '</div>';
		}

		return '<div class="prwc-admin" role="status" aria-live="polite">'
			. '<span class="sr-only">'
			. esc_html__( 'Loading…', 'payment-router-for-woocommerce' )
			. '</span>'
			. '<div class="mx-auto mt-4 w-full max-w-7xl overflow-hidden rounded-2xl border border-surface-200 bg-surface-50 shadow-sm">'
			. '<div class="flex items-center gap-3 border-b border-surface-200 bg-surface-0 px-5 py-4">'
			. sprintf( $bone, 'h-10 w-10 rounded-xl' )
			. '<div class="space-y-2">'
			. sprintf( $bone, 'h-4 w-36' )
			. sprintf( $bone, 'h-3 w-52' )
			. '</div>'
			. '</div>'
			. '<div class="flex items-center gap-6 border-b border-surface-200 px-6 py-4">'
			. sprintf( $bone, 'h-3.5 w-14' )
			. sprintf( $bone, 'h-3.5 w-14' )
			. sprintf( $bone, 'h-3.5 w-20' )
			. sprintf( $bone, 'h-3.5 w-20' )
			. '</div>'
			. '<div class="space-y-2.5 p-5 sm:p-6">' . $rows . '</div>'
			. '</div></div>';
	}

	public function renderMissingBuildNotice(): void {
		printf(
			'<div class="notice notice-error"><p><strong>%1$s</strong> %2$s</p></div>',
			esc_html__( 'Payment Router for WooCommerce', 'payment-router-for-woocommerce' ),
			esc_html__(
				'has no admin build. Run "npm install && npm run build" in the plugin directory.',
				'payment-router-for-woocommerce'
			)
		);
	}

	/**
	 * Values the application needs before its first request.
	 *
	 * Passed inline rather than fetched, so the first paint does not wait on a
	 * round trip. The nonce is what authenticates every later REST call; it is
	 * scoped to the logged-in user and expires with their session.
	 *
	 * @return array<string, mixed>
	 */
	private function settings(): array {
		return [
			'restUrl'       => esc_url_raw( rest_url( RestRoutes::NAMESPACE ) ),
			'nonce'         => wp_create_nonce( 'wp_rest' ),
			'storeCurrency' => $this->storeCurrency(),
			'storeCountry'  => $this->storeCountry(),
			'version'       => $this->version,
			// The route is declared in one place and read in the other. If
			// the two sides disagreed, the menu entry would lead to a path
			// the application has no page for, and the screen would simply
			// be blank with nothing in the console to say why.
			// Sent inline rather than fetched: the home screen renders it on
			// first paint, and a promo that pops in after a round trip reads
			// as an advert that loaded late.
			'extensions'    => $this->extensions->all(),
			'userName'      => $this->userName(),
			'reviewPrompt'  => [
				'show' => $this->reviewPrompt->shouldShow( get_current_user_id() ),
				'url'  => ReviewPrompt::REVIEW_URL,
			],
			// Sent inline rather than fetched. The account form needs them
			// the moment it opens, and these are static reference data --
			// a request for them would be a round trip that always returns
			// the same answer.
			'countries'     => $this->countries(),
			'currencies'    => $this->currencies(),
			'categories'    => $this->productCategories(),
			'docsUrl'       => 'https://wordpress.org/plugins/payment-router-for-woocommerce/',
			// Where the key protecting stored credentials comes from. The
			// account screen has to be able to say when it is derived from
			// the site's salts, because rotating those -- which
			// administrators are routinely advised to do -- would make every
			// stored credential permanently unreadable.
			'credentialKey' => [
				'source'   => $this->keySource(),
				'constant' => WpConfigKeyProvider::KEY_CONSTANT,
			],
			// Whether the payment method is switched on at checkout, for the
			// setup guide's last step. It lives in WooCommerce's own settings,
			// which is exactly why merchants finish everything here and then
			// wonder why checkout shows nothing.
			'gateway'       => [
				'enabled'     => $this->gatewayEnabled(),
				'settingsUrl' => admin_url( 'admin.php?page=wc-settings&tab=checkout&section=' . RouterGateway::GATEWAY_ID ),
			],
		];
	}

	/**
	 * Whether the Payment Router method is enabled in WooCommerce → Payments.
	 *
	 * Read from the option WooCommerce saves the gateway's settings in, rather
	 * than by building the gateway, so rendering this screen never depends on
	 * WooCommerce having loaded its payment gateways.
	 */
	private function gatewayEnabled(): bool {
		$settings = get_option( 'woocommerce_' . RouterGateway::GATEWAY_ID . '_settings', [] );

		return is_array( $settings ) && ( $settings['enabled'] ?? 'no' ) === 'yes';
	}

	/**
	 * Where the credential encryption key comes from.
	 *
	 * Resolving the key can throw -- a site with no salts and no dedicated
	 * constant has no key at all -- and this runs while rendering an admin
	 * screen, where an uncaught exception is a white page. A failure is
	 * reported as its own state rather than swallowed into "derived",
	 * because the two call for completely different advice.
	 *
	 * @return 'dedicated'|'derived'|'unavailable'
	 */
	private function keySource(): string {
		try {
			return $this->keys->isDedicated() ? 'dedicated' : 'derived';
		} catch ( CryptoException $error ) {
			unset( $error );

			return 'unavailable';
		}
	}

	/**
	 * Product categories, as id => name, with the path to each.
	 *
	 * The rule builder stored category ids and asked the merchant to supply
	 * them, which meant leaving this screen, finding the term id in a URL on
	 * another one, and typing it back in. The ids are still what is stored --
	 * a renamed category must not silently stop matching -- but nobody should
	 * have to know them.
	 *
	 * Names carry their parent ("Clothing → Shirts") because a bare "Shirts"
	 * is ambiguous the moment a store has two of them, and stores that
	 * categorise deeply are exactly the ones that route on category.
	 *
	 * Sent inline with everything else. One cached get_terms() call on a
	 * screen opened occasionally is cheaper than an endpoint, and it keeps
	 * the picker instant. A store with many thousands of categories would
	 * want a searching endpoint instead; at that point this becomes one.
	 *
	 * @return array<int, string>
	 */
	private function productCategories(): array {
		if ( ! taxonomy_exists( 'product_cat' ) ) {
			return [];
		}

		$terms = get_terms(
			[
				'taxonomy'   => 'product_cat',
				// Including empty ones: a merchant may well write the rule
				// before stocking the category.
				'hide_empty' => false,
			]
		);

		if ( ! is_array( $terms ) ) {
			return [];
		}

		$names = [];

		foreach ( $terms as $term ) {
			if ( $term instanceof \WP_Term ) {
				$names[ $term->term_id ] = [
					'name'   => $term->name,
					'parent' => (int) $term->parent,
				];
			}
		}

		$labelled = [];

		foreach ( $names as $id => $term ) {
			$labelled[ $id ] = $this->categoryPath( $id, $names );
		}

		asort( $labelled );

		return $labelled;
	}

	/**
	 * Build "Parent → Child" for one term.
	 *
	 * Depth-capped rather than trusting the data: a term whose parent chain
	 * loops would otherwise spin here forever, and a corrupt taxonomy should
	 * not hang an admin screen.
	 *
	 * @param int                                        $id    Term to label.
	 * @param array<int, array{name: string, parent: int}> $terms All terms.
	 */
	private function categoryPath( int $id, array $terms ): string {
		$parts = [];
		$seen  = [];
		$at    = $id;

		for ( $depth = 0; $depth < 10; $depth++ ) {
			if ( ! isset( $terms[ $at ] ) || isset( $seen[ $at ] ) ) {
				break;
			}

			$seen[ $at ] = true;
			array_unshift( $parts, $terms[ $at ]['name'] );
			$at = $terms[ $at ]['parent'];

			if ( 0 === $at ) {
				break;
			}
		}

		return implode( ' → ', $parts );
	}

	/**
	 * Every country WooCommerce knows, as code => name.
	 *
	 * Taken from WooCommerce rather than a list of our own, so the names and
	 * the set match what the merchant sees everywhere else in their store.
	 *
	 * @return array<string, string>
	 */
	private function countries(): array {
		if ( ! function_exists( 'WC' ) ) {
			return [];
		}

		$countries = WC()->countries;

		if ( null === $countries || ! method_exists( $countries, 'get_countries' ) ) {
			return [];
		}

		$list = $countries->get_countries();

		return is_array( $list ) ? array_map( 'strval', $list ) : [];
	}

	/**
	 * Every currency WooCommerce knows, as code => name.
	 *
	 * @return array<string, string>
	 */
	private function currencies(): array {
		if ( ! function_exists( 'get_woocommerce_currencies' ) ) {
			return [];
		}

		$list = get_woocommerce_currencies();

		return is_array( $list ) ? array_map( 'strval', $list ) : [];
	}

	/**
	 * The current user's display name, for the greeting.
	 *
	 * Falls back to an empty string rather than "there" or "admin"; the home
	 * screen omits the greeting entirely rather than inventing a name.
	 */
	private function userName(): string {
		$user = wp_get_current_user();

		if ( ! $user instanceof \WP_User ) {
			return '';
		}

		$name = '' !== $user->display_name ? $user->display_name : $user->user_login;

		return (string) $name;
	}

	/**
	 * The store's base country.
	 *
	 * Used to tell a merchant when none of their accounts can serve the
	 * country they sell from -- which is invisible otherwise, because the
	 * symptom is a checkout with no payment method and no explanation.
	 */
	private function storeCountry(): string {
		if ( ! function_exists( 'WC' ) ) {
			return '';
		}

		$countries = WC()->countries;

		if ( null === $countries || ! method_exists( $countries, 'get_base_country' ) ) {
			return '';
		}

		return (string) $countries->get_base_country();
	}

	/**
	 * The store's own currency, used to prefill the simulator.
	 *
	 * Read through WooCommerce when it is available rather than assumed: a
	 * simulator prefilled with the wrong currency produces a decision that
	 * looks authoritative and is not.
	 */
	private function storeCurrency(): string {
		if ( function_exists( 'get_woocommerce_currency' ) ) {
			return (string) get_woocommerce_currency();
		}

		$stored = get_option( 'woocommerce_currency', 'USD' );

		return is_string( $stored ) && '' !== $stored ? $stored : 'USD';
	}
}
