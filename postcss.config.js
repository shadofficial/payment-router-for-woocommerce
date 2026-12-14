/**
 * PostCSS pipeline for both admin bundles.
 *
 * @wordpress/scripts falls back to its own preset (autoprefixer +
 * postcss-import) only when no config file is present in the project --
 * see `hasPostCSSConfig()` in its webpack config. Adding this file replaces
 * that preset for every bundle wp-scripts builds, admin and checkout alike.
 * Harmless for checkout today (it has no CSS file yet), and correct if it
 * ever gets one: the same design system should apply.
 *
 * autoprefixer is kept explicitly rather than relied on implicitly, since
 * Tailwind v4 does not vendor-prefix on its own.
 */
module.exports = {
	plugins: {
		'@tailwindcss/postcss': {},
		autoprefixer: {},
	},
};
