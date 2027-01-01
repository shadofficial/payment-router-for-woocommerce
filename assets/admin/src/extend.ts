/**
 * The seam add-ons mount into.
 *
 * An add-on that extends routing has to put its screens somewhere. Before
 * this existed the only answer was "a page of your own", and the result was
 * exactly what you would expect: a merchant configured accounts and rules on
 * one screen, then went looking for volume distribution on another, under a
 * separate menu entry, in a panel that only looked like this one because the
 * stylesheet had been copied across. Two screens, one job.
 *
 * So the host offers a slot instead. An add-on registers a section; it
 * becomes a tab in this screen's own tab bar, on this screen's own router,
 * rendered inside this screen's own panel. From the merchant's side there is
 * one settings screen and installing an add-on adds to it, which is what
 * "add-on" was supposed to mean.
 *
 * ## Using it
 *
 * Enqueue a script that depends on `prwc-admin` -- the handle is passed to
 * the `prwc_admin_assets` action for exactly this -- and register from it:
 *
 *     window.prwc.registerSection( {
 *         id: 'pro-distribution',
 *         label: 'Distribution',
 *         render: ( context ) => <DistributionPage { ...context } />,
 *     } );
 *
 * The dependency is what makes the ordering safe: WordPress emits the host
 * bundle first, so `window.prwc` exists by the time the add-on's script runs.
 * Registration after the screen has mounted is still fine -- the store
 * notifies React -- so a late or lazily loaded add-on is not a special case.
 *
 * ## What is promised
 *
 * `apiVersion` is the contract. It changes when the shape of SectionContext
 * or AdminSection changes in a way an existing add-on would notice, and an
 * add-on that cares should check it before registering. Everything else on
 * this screen -- components, styles, REST payload shapes -- is internal and
 * carries no such promise.
 *
 * ## What is deliberately not here
 *
 * No access to the host's components, API client or state setters. An add-on
 * gets data, three callbacks and a place to render. Handing out the client
 * would make every internal endpoint part of this contract by accident, and
 * handing out setters would let an add-on corrupt the host's idea of what is
 * configured. What it needs for real work -- the accounts, the ability to say
 * something happened, and a way to send the merchant to the right tab -- is
 * passed in.
 */

import { useSyncExternalStore } from 'react';
import type { Connection } from '@/types';

/** The version of the shapes below. Bumped on a breaking change. */
export const API_VERSION = 1;

/**
 * Where a section can send the merchant.
 *
 * Deliberately the host's own sections and nothing else. An add-on that
 * needs its own sub-pages routes inside its own subtree, where it is free to
 * do so however it likes, rather than pushing paths onto this router.
 */
export type HostSection =
	| 'home'
	| 'rules'
	| 'methods'
	| 'accounts'
	| 'simulator';

/**
 * What a section is handed on every render.
 */
export interface SectionContext {
	/**
	 * Every configured account, as the host currently understands them.
	 *
	 * This is the host's state, not a fetch of its own: a section rendered
	 * after the merchant adds an account sees the new one without asking,
	 * and an add-on holding derived data can re-derive it by depending on
	 * this array. The identity changes whenever the host reloads.
	 */
	connections: Connection[];
	/** The store's base currency, e.g. 'INR'. */
	storeCurrency: string;
	/** The store's base country, e.g. 'IN'. '' when unknown. */
	storeCountry: string;
	/**
	 * Report an outcome in the host's own toasts.
	 *
	 * Shared on purpose. An add-on rendering its own notice strip inside a
	 * panel that already has one is how a screen starts looking assembled
	 * from parts.
	 */
	notify: {
		success: ( message: string ) => void;
		error: ( message: string ) => void;
	};
	/**
	 * Reload the host's accounts, rules and providers.
	 *
	 * For an add-on whose write changes something the host displays -- an
	 * account's credentials, say. Not needed for a write that only touches
	 * the add-on's own storage.
	 */
	refresh: () => Promise< void >;
	/** Navigate to one of the host's sections. */
	goTo: ( section: HostSection ) => void;
}

/**
 * A tab contributed by an add-on.
 */
export interface AdminSection {
	/**
	 * Unique, and the `path` query argument this section lives at:
	 * `admin.php?page=prwc-payment-router&path=<id>`.
	 *
	 * Lowercase letters, digits and hyphens. Prefix it with your add-on --
	 * `pro-distribution` rather than `distribution` -- because this is a
	 * shared namespace and the URL is a thing merchants bookmark.
	 */
	id: string;
	/** The tab's label. Two words at most; it sits in a row with four others. */
	label: string;
	/** Renders the section's body, inside the host's panel. */
	render: ( context: SectionContext ) => React.ReactNode;
}

/** Paths the host owns. An add-on cannot take one. */
const RESERVED = [
	'',
	'home',
	'rules',
	'methods',
	'payment-methods',
	'accounts',
	'simulator',
];

const VALID_ID = /^[a-z][a-z0-9-]*$/;

type Listener = () => void;

const listeners = new Set< Listener >();

let sections: AdminSection[] = [];

/**
 * The registered sections.
 *
 * The same array identity until something registers, which is what
 * useSyncExternalStore requires -- returning a fresh array each call would
 * re-render forever.
 */
function snapshot(): AdminSection[] {
	return sections;
}

function subscribe( listener: Listener ): () => void {
	listeners.add( listener );

	return () => {
		listeners.delete( listener );
	};
}

/**
 * Add a section, or replace one already registered under the same id.
 *
 * Replacing rather than refusing, because the realistic cause of a second
 * registration is a script enqueued twice, and the merchant should see one
 * tab rather than two identical ones.
 *
 * A malformed section is dropped with a console warning rather than thrown.
 * This runs during someone else's script evaluation: throwing would take
 * down whatever else that script was doing, to punish a mistake its author
 * will see in the console anyway.
 *
 * @param section The section to register.
 */
function registerSection( section: AdminSection ): void {
	const problem = validate( section );

	if ( problem !== null ) {
		// eslint-disable-next-line no-console
		console.warn( `Payment Router: ignoring a section. ${ problem }` );

		return;
	}

	sections = [
		...sections.filter( ( existing ) => existing.id !== section.id ),
		section,
	];

	listeners.forEach( ( listener ) => listener() );
}

/**
 * Why a section cannot be registered, or null if it can.
 *
 * @param section The candidate.
 */
function validate( section: AdminSection ): string | null {
	if ( typeof section !== 'object' || section === null ) {
		return 'Expected an object.';
	}

	if ( typeof section.id !== 'string' || ! VALID_ID.test( section.id ) ) {
		return `"${ String(
			section.id
		) }" is not a usable id. Use lowercase letters, digits and hyphens, starting with a letter.`;
	}

	if ( RESERVED.includes( section.id ) ) {
		return `"${ section.id }" is reserved by the host screen.`;
	}

	if ( typeof section.label !== 'string' || section.label.trim() === '' ) {
		return `Section "${ section.id }" has no label.`;
	}

	if ( typeof section.render !== 'function' ) {
		return `Section "${ section.id }" has no render function.`;
	}

	return null;
}

/**
 * Whether a `path` could name an add-on's section.
 *
 * Shape only. It says nothing about whether such a section exists, because
 * the router has to turn a URL into a route before any add-on has
 * necessarily registered. The host's own paths are refused here as well as
 * in registerSection, so this cannot capture `rules`.
 *
 * @param path The trimmed `path` query argument.
 */
export function isSectionId( path: string ): boolean {
	return VALID_ID.test( path ) && ! RESERVED.includes( path );
}

/**
 * The registered sections, re-rendering the caller when one is added.
 *
 * useSyncExternalStore rather than state plus an effect: an add-on's script
 * can register before React's first commit or long after it, and this is the
 * one hook that reads both cases correctly without a render where the tab is
 * missing.
 */
export function useSections(): AdminSection[] {
	return useSyncExternalStore( subscribe, snapshot, snapshot );
}

/**
 * The section registered under an id, or null.
 *
 * @param id The id to look for.
 */
export function useSection( id: string ): AdminSection | null {
	const all = useSections();

	return all.find( ( section ) => section.id === id ) ?? null;
}

/** The public surface, as add-ons see it. */
export interface AdminApi {
	/** The shape version of SectionContext and AdminSection. */
	apiVersion: number;
	registerSection: ( section: AdminSection ) => void;
}

declare global {
	interface Window {
		prwc?: AdminApi;
	}
}

/**
 * Publish the API.
 *
 * At module scope, so it is there for any script that declared this bundle
 * as a dependency -- those run after this one and before anything waits on
 * the DOM.
 *
 * An existing `window.prwc` is left alone. Two copies of this bundle on one
 * page means something is misconfigured, and the repair is not for the
 * second copy to replace the registry the first one's add-ons have already
 * registered against.
 */
export function publish(): void {
	if ( window.prwc ) {
		return;
	}

	window.prwc = {
		apiVersion: API_VERSION,
		registerSection,
	};
}
