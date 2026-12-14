/**
 * Type declarations for WooCommerce Blocks runtime globals.
 *
 * These are not npm packages here: webpack maps them to `wc.wcBlocksRegistry`
 * and `wc.wcSettings`, which the checkout page has already enqueued. The
 * shapes below cover only what this bundle uses -- a fuller set would be
 * guesswork about an API this code does not call.
 */

declare module '@woocommerce/blocks-registry' {
	export interface PaymentMethodConfig {
		name: string;
		label: unknown;
		ariaLabel: string;
		content: unknown;
		edit: unknown;
		canMakePayment: ( args: { cart?: unknown } ) => boolean;
		supports?: { features?: string[] };
	}

	export function registerPaymentMethod( config: PaymentMethodConfig ): void;
}

declare module '@woocommerce/settings' {
	export function getSetting< T >( name: string, fallback?: T ): T;
}

declare module '@wordpress/html-entities' {
	export function decodeEntities( text: string ): string;
}
