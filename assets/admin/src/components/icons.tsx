/**
 * Icons this plugin draws itself, for things @wordpress/icons has no glyph
 * for. Each is an SVG element, so it goes anywhere a @wordpress/icons glyph
 * does: `<Icon icon={ credentials } />` or a Button's `icon` prop.
 *
 * Stroked with currentColor, so an icon takes the colour of the text around
 * it like the rest of the set does.
 */

/**
 * A person with a key: the credentials that let an account take payments.
 *
 * From coolicons by Kryston Schwarze, MIT licence:
 * https://github.com/krystonschwarze/coolicons/blob/main/LICENSE
 * Copyright (c) 2026 Kryston Schwarze. The notice is repeated in readme.txt
 * under Credits, because the shipped bundle is minified and drops comments.
 */
export const credentials = (
	<svg
		xmlns="http://www.w3.org/2000/svg"
		viewBox="0 0 24 24"
		aria-hidden="true"
		focusable="false"
	>
		<path
			fill="none"
			stroke="currentColor"
			strokeLinecap="round"
			strokeLinejoin="round"
			strokeWidth="2"
			d="M4 7a4 4 0 1 0 8 0a4 4 0 0 0-8 0M3 21c0-3.314 2.239-6 5-6s5 2.686 5 6m6-9v-2h-3m3 2v5m0-5h-3m1 7a2 2 0 1 0 4 0a2 2 0 0 0-4 0"
		/>
	</svg>
);
