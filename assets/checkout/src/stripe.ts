/**
 * Loads Stripe.js, once, from Stripe's own servers.
 *
 * Not bundled, and not optional: Stripe requires js.stripe.com to be loaded
 * directly from them on every page that touches card data. It is how their
 * fraud signals work, and self-hosting the file takes the site out of PCI
 * SAQ-A. So this injects the real script tag rather than importing anything.
 *
 * No @stripe/stripe-js dependency for what is thirty lines of script
 * injection -- the same judgement StripeClient makes on the PHP side about
 * stripe-php. If the surface here grows past loading and one constructor,
 * revisit it, but as a decision rather than a default.
 *
 * The promise is memoised, so several payment fields mounting at once share
 * one script tag. Failure resolves to null rather than rejecting: a blocked
 * CDN should disable the payment method, not break the checkout page.
 */

export interface StripeElement {
	mount: ( selector: HTMLElement ) => void;
	unmount: () => void;
	destroy: () => void;
	on: ( event: string, handler: ( payload: unknown ) => void ) => void;
}

export interface StripeElements {
	create: (
		type: string,
		options?: Record< string, unknown >
	) => StripeElement;
	submit: () => Promise< { error?: { message?: string } } >;
	/** Optional: older Stripe.js builds predate it, so callers use `?.`. */
	update?: ( options: Record< string, unknown > ) => void;
}

export interface Stripe {
	elements: ( options: Record< string, unknown > ) => StripeElements;
	confirmPayment: ( options: {
		elements: StripeElements;
		clientSecret: string;
		confirmParams?: Record< string, unknown >;
		redirect?: 'always' | 'if_required';
	} ) => Promise< { error?: { message?: string; type?: string } } >;
}

type StripeFactory = ( key: string ) => Stripe;

declare global {
	interface Window {
		Stripe?: StripeFactory;
	}
}

const SRC = 'https://js.stripe.com/v3/';

let pending: Promise< StripeFactory | null > | null = null;

export function loadStripeJs(): Promise< StripeFactory | null > {
	if ( pending !== null ) {
		return pending;
	}

	pending = new Promise( ( resolve ) => {
		if ( typeof window.Stripe === 'function' ) {
			resolve( window.Stripe );

			return;
		}

		// Another plugin may already be loading it; listening to the existing
		// tag avoids a second request and a race over window.Stripe.
		const existing = document.querySelector< HTMLScriptElement >(
			`script[src^="${ SRC }"]`
		);

		const script = existing ?? document.createElement( 'script' );

		const settle = () =>
			resolve(
				typeof window.Stripe === 'function' ? window.Stripe : null
			);

		script.addEventListener( 'load', settle );
		script.addEventListener( 'error', () => resolve( null ) );

		if ( existing === null ) {
			script.src = SRC;
			script.async = true;
			document.head.appendChild( script );
		}
	} );

	return pending;
}
