/**
 * Pay-later messages on product and cart pages.
 *
 * Draws Stripe's Payment Method Messaging Element ("Pay in 4 interest-free
 * payments with Klarna") with the publishable key of the account the order
 * would be routed to. Stripe decides what to say: it shows only the methods
 * that account has turned on and that suit the amount, currency and the
 * customer's country, and renders nothing when none do.
 *
 * Where the account and amount come from:
 *
 *   - Product pages and the classic cart: data attributes the server wrote
 *     after choosing the account the same way checkout would.
 *   - The block cart: the cart store, which already carries the routing
 *     decision under `extensions.prwc` and refreshes it on every change.
 *
 * Everything read here is checked before use: it reaches a third-party script.
 */

import { loadStripeJs } from '../../checkout/src/stripe';
import type { StripeElement } from '../../checkout/src/stripe';
import { routingFrom } from '../../checkout/src/types';

interface Message {
	key: string;
	/** Smallest currency unit, as Stripe expects. */
	amount: number;
	currency: string;
	/** Two-letter code; empty lets Stripe guess from the visitor's IP. */
	country: string;
}

interface MessagingElement extends StripeElement {
	/** Optional: older Stripe.js builds predate it. */
	update?: ( options: Record< string, unknown > ) => void;
}

interface Mounted {
	key: string;
	element: MessagingElement;
}

interface CartStore {
	getCartData: () => unknown;
}

interface WpData {
	select: ( store: string ) => unknown;
	subscribe: ( listener: () => void ) => void;
}

interface Variation {
	display_price?: unknown;
}

interface JQueryLike {
	( target: unknown ): {
		on: (
			events: string,
			handler: ( event: unknown, variation?: Variation ) => void
		) => void;
	};
}

declare global {
	interface Window {
		wp?: { data?: WpData };
		jQuery?: JQueryLike;
	}
}

const SELECTOR = '.prwc-pay-later';

const mounted = new WeakMap< HTMLElement, Mounted >();

// Each container's latest request. A slower earlier one that finishes after
// a newer one must not mount over it.
const latest = new WeakMap< HTMLElement, number >();

let requests = 0;

function message(
	key: unknown,
	amount: unknown,
	currency: unknown,
	country: unknown
): Message | null {
	const minor = Number( amount );

	if (
		typeof key !== 'string' ||
		! /^pk_(test|live)_[A-Za-z0-9]{1,255}$/.test( key ) ||
		typeof currency !== 'string' ||
		! /^[A-Za-z]{3}$/.test( currency ) ||
		! Number.isSafeInteger( minor ) ||
		minor < 1
	) {
		return null;
	}

	return {
		key,
		amount: minor,
		currency: currency.toUpperCase(),
		country:
			typeof country === 'string' && /^[A-Z]{2}$/.test( country )
				? country
				: '',
	};
}

/**
 * The options Stripe takes for one message.
 * @param next
 */
function options( next: Message ): Record< string, unknown > {
	return {
		amount: next.amount,
		currency: next.currency,
		...( next.country !== '' ? { countryCode: next.country } : {} ),
	};
}

async function show( container: HTMLElement, next: Message | null ) {
	const request = ++requests;
	latest.set( container, request );

	const current = mounted.get( container );

	if (
		next !== null &&
		current?.key === next.key &&
		current.element.update
	) {
		// Same account: change the amount in place rather than redraw.
		current.element.update( options( next ) );

		return;
	}

	current?.element.destroy();
	mounted.delete( container );

	if ( next === null ) {
		return;
	}

	const factory = await loadStripeJs();

	if ( factory === null || latest.get( container ) !== request ) {
		return;
	}

	const element = factory( next.key )
		.elements( {} )
		.create(
			'paymentMethodMessaging',
			options( next )
		) as MessagingElement;

	// Stripe answers some combinations -- a country it does not support,
	// say -- with an error rather than an empty message. Either way there is
	// nothing to promise, so the space is simply left empty.
	element.on( 'loaderror', () => {
		if ( mounted.get( container )?.element === element ) {
			element.destroy();
			mounted.delete( container );
		}
	} );

	element.mount( container );
	mounted.set( container, { key: next.key, element } );
}

function fromData( container: HTMLElement ): Message | null {
	return message(
		container.dataset.prwcKey,
		container.dataset.prwcAmount,
		container.dataset.prwcCurrency,
		container.dataset.prwcCountry
	);
}

/**
 * Product pages: follow the chosen variation's price.
 *
 * The account stays the one chosen for the product's starting price. A rule
 * on the order total could pick a different one for a dearer variation; the
 * message is a preview, and checkout decides again from the real order.
 * @param container
 */
function followVariations( container: HTMLElement ) {
	const form = document.querySelector( 'form.variations_form' );
	const exponent = Number( container.dataset.prwcExponent );

	if (
		form === null ||
		typeof window.jQuery !== 'function' ||
		! Number.isInteger( exponent ) ||
		exponent < 0 ||
		exponent > 4
	) {
		return;
	}

	const base = fromData( container );

	window.jQuery( form ).on( 'found_variation', ( _event, variation ) => {
		const price = Number( variation?.display_price );

		if ( base === null || ! Number.isFinite( price ) ) {
			return;
		}

		void show(
			container,
			message(
				base.key,
				Math.round( price * 10 ** exponent ),
				base.currency,
				base.country
			)
		);
	} );

	window.jQuery( form ).on( 'reset_data', () => {
		void show( container, base );
	} );
}

function addressCountry( address: unknown ): string {
	const country = ( address as { country?: unknown } | null )?.country;

	return typeof country === 'string' ? country : '';
}

function cartBlockMessage( fallbackCountry: string ): Message | null {
	const store = window.wp?.data?.select( 'wc/store/cart' ) as
		| CartStore
		| undefined;

	if ( typeof store?.getCartData !== 'function' ) {
		return null;
	}

	const cart = store.getCartData();
	const routing = routingFrom( cart );

	if ( routing === null || ! routing.can_pay ) {
		return null;
	}

	if ( routing.provider.provider !== 'stripe' ) {
		return null;
	}

	const data = cart as {
		totals?: Record< string, unknown >;
		billingAddress?: unknown;
		shippingAddress?: unknown;
	};

	return message(
		routing.provider.publishable_key,
		data.totals?.total_price,
		data.totals?.currency_code,
		addressCountry( data.billingAddress ) ||
			addressCountry( data.shippingAddress ) ||
			fallbackCountry
	);
}

/**
 * The block cart: redraw when the account or the total changes.
 * @param container
 */
function followCartBlock( container: HTMLElement ) {
	const data = window.wp?.data;

	if ( typeof data?.subscribe !== 'function' ) {
		return;
	}

	let seen = '';

	const refresh = () => {
		const next = cartBlockMessage( container.dataset.prwcCountry ?? '' );
		const signature = next
			? `${ next.key }|${ next.amount }|${ next.currency }|${ next.country }`
			: '';

		if ( signature !== seen ) {
			seen = signature;
			void show( container, next );
		}
	};

	data.subscribe( refresh );
	refresh();
}

function scan() {
	document.querySelectorAll< HTMLElement >( SELECTOR ).forEach( ( node ) => {
		if ( mounted.has( node ) || latest.has( node ) ) {
			return;
		}

		const source = node.dataset.prwcSource;

		if ( source === 'cart-block' ) {
			followCartBlock( node );

			return;
		}

		void show( node, fromData( node ) );

		if ( source === 'product' ) {
			followVariations( node );
		}
	} );
}

function start() {
	scan();

	// The classic cart redraws its totals, and the container with them,
	// after every quantity change.
	if ( typeof window.jQuery === 'function' ) {
		window.jQuery( document.body ).on( 'updated_cart_totals', scan );
	}
}

// After every deferred script has run, so the cart store exists.
if ( document.readyState === 'complete' ) {
	start();
} else {
	window.addEventListener( 'load', start );
}
