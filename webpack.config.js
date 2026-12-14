/**
 * Build configuration for the admin and checkout applications.
 *
 * Extends the @wordpress/scripts default rather than replacing it: that
 * default is what externalises `react`, `react-dom` and every `@wordpress/*`
 * import to the globals WordPress already enqueues, and what emits the
 * `*.asset.php` file the PHP side reads for script dependencies and a cache-
 * busting version. Hand-rolling a config here would mean bundling a second
 * copy of React into the page.
 *
 * Three additions:
 *
 *   1. The `@/` alias that tsconfig.json already declares.
 *   2. `@woocommerce/*` externals. WooCommerce Blocks publishes its registry
 *      and settings as runtime globals under `wc.*`, exactly as WordPress does
 *      under `wp.*`, but the default extraction plugin only knows the
 *      WordPress ones. Without this the checkout bundle would either fail to
 *      resolve them, or -- worse -- bundle a second copy of the payment
 *      registry that the real checkout would ignore.
 *   3. The matching script handles, so WordPress enqueues WooCommerce's
 *      scripts before ours rather than after.
 */

const path = require( 'path' );
const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );
const DependencyExtractionWebpackPlugin = require( '@wordpress/dependency-extraction-webpack-plugin' );

/**
 * Map a `@woocommerce/*` import to the global the checkout already exposes.
 *
 * @param {string} request Module being imported.
 * @return {string[]|undefined} Global path, or undefined to use the default.
 */
const requestToExternal = ( request ) => {
	const externals = {
		'@woocommerce/blocks-registry': [ 'wc', 'wcBlocksRegistry' ],
		'@woocommerce/settings': [ 'wc', 'wcSettings' ],
	};

	return externals[ request ];
};

/**
 * Map a `@woocommerce/*` import to the script handle that provides it.
 *
 * @param {string} request Module being imported.
 * @return {string|undefined} Script handle, or undefined to use the default.
 */
const requestToHandle = ( request ) => {
	const handles = {
		'@woocommerce/blocks-registry': 'wc-blocks-registry',
		'@woocommerce/settings': 'wc-settings',
	};

	return handles[ request ];
};

module.exports = {
	...defaultConfig,
	resolve: {
		...defaultConfig.resolve,
		alias: {
			...( defaultConfig.resolve && defaultConfig.resolve.alias ),
			'@': path.resolve( __dirname, 'assets/admin/src' ),
		},
	},
	plugins: [
		// Replace the default extraction plugin with one that also knows about
		// WooCommerce's globals. Filtering by constructor name rather than by
		// instanceof, because the default config may hold a different copy of
		// the module than the one required here.
		...defaultConfig.plugins.filter(
			( plugin ) =>
				plugin.constructor.name !== 'DependencyExtractionWebpackPlugin'
		),
		new DependencyExtractionWebpackPlugin( {
			injectPolyfill: false,
			requestToExternal,
			requestToHandle,
		} ),
	],
};
