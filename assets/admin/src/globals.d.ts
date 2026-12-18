/**
 * Type declarations for imports webpack resolves and TypeScript cannot.
 *
 * The stylesheet is imported for its side effect -- it is what puts the
 * design system into the build, via css-loader and MiniCssExtractPlugin,
 * which emit style-index.css alongside the bundle. TypeScript has no idea
 * what a .css file is, so without this it reports the import as a module it
 * cannot find (TS2882) and, under a compiler strict enough to say so, that
 * is an error rather than a shrug.
 *
 * Declared with no exports on purpose. A side-effect import has nothing to
 * bind, and giving these a `default` would invite someone to import one and
 * get `undefined` at runtime -- css-loader in this configuration extracts the
 * file rather than handing back a class map.
 *
 * Same idea as assets/checkout/src/globals.d.ts, which declares the
 * WooCommerce Blocks globals webpack maps to `wc.*`.
 */

declare module '*.css';
