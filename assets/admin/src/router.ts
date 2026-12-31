/**
 * Client-side routing for the admin screen.
 *
 * The screen owns its own admin page and routes on a `path` query argument:
 *
 *     admin.php?page=prwc-payment-router&path=rules
 *
 * One driver, not two. An earlier version registered this as a set of routes
 * inside WooCommerce Admin's single-page app, which forced the URL into
 * WooCommerce's shape (`page=wc-admin&path=/payment-router/rules`), required
 * every sub-path to be registered in PHP or WordPress refused it outright,
 * and left this file running a second router inside WooCommerce's.
 *
 * `path` is an ordinary query argument on a page WordPress already allows, so
 * there is nothing per-section to register and nothing to be denied.
 *
 * Navigation is pushState, never assignment: changing the section swaps a
 * React subtree and leaves the rest of the page, its state and its loaded
 * data alone. Assigning to location would reload WordPress, re-run every
 * admin bootstrap and re-fetch everything this screen already has.
 *
 * Rule identity travels alongside as `rule`, so one route carries any rule
 * rather than needing a path per uuid.
 */

import { useEffect, useState } from 'react';
import { isSectionId } from '@/extend';

export type Route =
	| { name: 'home' }
	| { name: 'rules' }
	| { name: 'rule-new' }
	| { name: 'rule-edit'; uuid: string }
	| { name: 'accounts' }
	| { name: 'simulator' }
	| { name: 'methods' }
	/**
	 * A section contributed by an add-on, at its own `path`.
	 *
	 * The union is otherwise closed, and closed is what it wants to be for
	 * the host's own sections -- the compiler checks that every switch over
	 * it is exhaustive. But an add-on's sections are not knowable here, and
	 * the alternative to this case was the one we had: the add-on gets its
	 * own admin page, its own menu entry and its own copy of the shell.
	 *
	 * The id is not validated against anything at this layer. Whether a
	 * section is actually registered is a question for render time, because
	 * the answer changes: an add-on's script may register after this route
	 * has already been read off the URL.
	 */
	| { name: 'section'; id: string };

const DEFAULT_ROUTE: Route = { name: 'home' };

/** The admin page this screen lives on. */
export const PAGE_SLUG = 'prwc-payment-router';

/**
 * The `path` value for a route. '' is the landing page.
 *
 * @param route The route to describe.
 */
function pathFor( route: Route ): string {
	switch ( route.name ) {
		case 'home':
			return '';
		case 'rules':
		case 'rule-new':
		case 'rule-edit':
			return 'rules';
		case 'accounts':
			return 'accounts';
		case 'simulator':
			return 'simulator';
		case 'methods':
			return 'payment-methods';
		case 'section':
			return route.id;
	}
}

/**
 * Query arguments a route needs beyond its path.
 *
 * @param route The route to describe.
 */
function argsFor( route: Route ): Record< string, string > {
	if ( route.name === 'rule-new' ) {
		return { rule: 'new' };
	}

	if ( route.name === 'rule-edit' ) {
		return { rule: route.uuid };
	}

	return {};
}

/**
 * A URL for this route, suitable for an anchor's href.
 *
 * Real links rather than click handlers: a section should be openable in a
 * new tab, copyable and bookmarkable, none of which a button provides. The
 * click is intercepted for same-page navigation; a modified click is not.
 *
 * @param route Where the link should go.
 */
export function urlFor( route: Route ): string {
	const params = new URLSearchParams();

	params.set( 'page', PAGE_SLUG );

	const path = pathFor( route );

	if ( path !== '' ) {
		params.set( 'path', path );
	}

	Object.entries( argsFor( route ) ).forEach( ( [ key, value ] ) =>
		params.set( key, value )
	);

	return `admin.php?${ params.toString() }`;
}

/**
 * Turn the current URL into a route.
 *
 * A path that is not one of this screen's own, but is shaped like a section
 * id, is read as an add-on's section. Nothing here checks that one is
 * registered: an add-on's script may not have run yet, and answering "no
 * such section" before it has would send anyone opening a bookmarked add-on
 * tab back to the landing page. Render time decides, and it can change its
 * mind when the add-on registers.
 *
 * Anything else falls back to the landing page rather than rendering
 * nothing: a stale bookmark pointing at a removed section should land
 * somewhere useful, not on a blank screen.
 */
export function currentRoute(): Route {
	const params = new URLSearchParams( window.location.search );
	const path = ( params.get( 'path' ) ?? '' ).replace( /^\/+|\/+$/g, '' );

	if ( path === 'accounts' ) {
		return { name: 'accounts' };
	}

	if ( path === 'simulator' ) {
		return { name: 'simulator' };
	}

	if ( path === 'payment-methods' ) {
		return { name: 'methods' };
	}

	if ( path === 'rules' ) {
		const rule = params.get( 'rule' );

		if ( rule === 'new' ) {
			return { name: 'rule-new' };
		}

		if ( rule !== null && rule !== '' ) {
			return { name: 'rule-edit', uuid: rule };
		}

		return { name: 'rules' };
	}

	// Last, so the host's own paths are matched first. isSectionId also
	// refuses them, which makes this belt and braces rather than load-
	// bearing -- but a reader should not have to know that to see that
	// `rules` cannot be captured by an add-on.
	if ( isSectionId( path ) ) {
		return { name: 'section', id: path };
	}

	return DEFAULT_ROUTE;
}

/**
 * Go to a route without reloading the page.
 *
 * @param route Where to go.
 */
export function navigate( route: Route ): void {
	window.history.pushState( null, '', urlFor( route ) );

	// pushState does not notify anything, so the hook below is told directly.
	// A custom event rather than a synthetic popstate: popstate is the
	// browser's to emit, and other code on an admin page may reasonably
	// assume that is what it means.
	window.dispatchEvent( new Event( ROUTE_CHANGED ) );
}

const ROUTE_CHANGED = 'prwc:routechange';

/**
 * The current route, kept in step with the address bar.
 *
 * Following the URL rather than owning the state is what makes the back
 * button work: the browser changes the location on back and forward, and
 * this follows rather than holding a separate idea of where the user is.
 */
export function useRoute(): Route {
	const [ route, setRoute ] = useState< Route >( () => currentRoute() );

	useEffect( () => {
		const sync = () => setRoute( currentRoute() );

		window.addEventListener( 'popstate', sync );
		window.addEventListener( ROUTE_CHANGED, sync );

		return () => {
			window.removeEventListener( 'popstate', sync );
			window.removeEventListener( ROUTE_CHANGED, sync );
		};
	}, [] );

	return route;
}

/**
 * Intercept a click on a route link so it navigates in place.
 *
 * Modified clicks are left alone: ctrl/cmd-click, middle-click and
 * shift-click mean "open this somewhere else", and swallowing them would
 * break the one benefit of using real links in the first place.
 *
 * @param route Where the link goes.
 */
export function linkProps( route: Route ): {
	href: string;
	onClick: ( event: React.MouseEvent ) => void;
} {
	return {
		href: urlFor( route ),
		onClick: ( event: React.MouseEvent ) => {
			if (
				event.defaultPrevented ||
				event.metaKey ||
				event.ctrlKey ||
				event.shiftKey ||
				event.altKey ||
				event.button !== 0
			) {
				return;
			}

			event.preventDefault();
			navigate( route );
		},
	};
}
