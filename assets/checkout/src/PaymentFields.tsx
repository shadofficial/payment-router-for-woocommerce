/**
 * The card form, and the two moments this plugin takes part in checkout.
 *
 * The block checkout runs a fixed sequence (idle → before_processing →
 * processing → after_processing → complete). This hooks two points in it:
 *
 *   onPaymentSetup    fires before the Store API is called. It is NOT where
 *                     payment is taken -- WooCommerce takes payment on the
 *                     server, inside /wc/store/v1/checkout. All this does is
 *                     validate the card form and let the submit proceed.
 *
 *   onCheckoutSuccess fires after the server has replied and before the
 *                     browser is redirected, and the checkout waits for the
 *                     promise it returns. That wait is what makes 3-D Secure
 *                     possible: authentication happens here, while the page
 *                     is still the checkout.
 *
 * The order of events is why the intent is created server-side with no
 * payment method attached. At onPaymentSetup there is no client secret to
 * confirm against, because the account to charge has not been decided yet --
 * that happens during the Store API call, against the real order. By
 * onCheckoutSuccess the secret exists and comes back in `payment_details`.
 *
 * Everything in `payment_details` is a string. PaymentResult::set_payment_details()
 * casts each value with (string), so the gateway's `true` arrives as "1".
 *
 * The subtree is keyed on connection_uuid by its parent: Stripe Elements
 * binds to a publishable key at mount time, so a cart edit that re-routes to
 * a different account must tear this down and build it again rather than
 * leave Elements pointing at the previous account.
 */

import { useEffect, useRef, useState } from 'react';
import { useSelect } from '@wordpress/data';
import { getSetting } from '@woocommerce/settings';
import { routingFrom } from './types';
import type {
	InjectedPaymentMethodProps,
	PaymentMethodProps,
	RoutingExtension,
} from './types';
import { loadStripeJs } from './stripe';
import type { Stripe, StripeElements } from './stripe';
import { confirmOrder } from './confirm';

interface MethodSettings {
	confirm_url?: string;
	nonce?: string;
	layout?: 'tabs' | 'accordion';
}

function useRouting(): RoutingExtension | null {
	// The cart store is the single source of truth here: it already updates on
	// every cart mutation, so routing data refreshes without this component
	// polling or subscribing to anything of its own.
	return useSelect( ( select ) => {
		const store = select( 'wc/store/cart' ) as
			| { getCartData?: () => unknown }
			| undefined;

		return routingFrom( store?.getCartData?.() );
	}, [] );
}

/**
 * Read the gateway's values out of a checkout response.
 *
 * The Store API serialises payment details as [{key, value}], and the blocks
 * client hands them on as a plain object. Both shapes are accepted because
 * which one arrives is not this code's business to depend on.
 *
 * @param details Whatever the checkout response carried.
 */
function readDetails( details: unknown ): Record< string, string > {
	const out: Record< string, string > = {};

	if ( Array.isArray( details ) ) {
		details.forEach( ( entry ) => {
			if ( typeof entry === 'object' && entry !== null ) {
				const pair = entry as { key?: unknown; value?: unknown };

				if ( typeof pair.key === 'string' ) {
					out[ pair.key ] = String( pair.value ?? '' );
				}
			}
		} );

		return out;
	}

	if ( typeof details === 'object' && details !== null ) {
		Object.entries( details as Record< string, unknown > ).forEach(
			( [ key, value ] ) => {
				out[ key ] = String( value ?? '' );
			}
		);
	}

	return out;
}

function StripeFields( {
	routing,
	billing,
	eventRegistration,
	emitResponse,
}: InjectedPaymentMethodProps & { routing: RoutingExtension } ) {
	const mountPoint = useRef< HTMLDivElement >( null );
	const stripe = useRef< Stripe | null >( null );
	const elements = useRef< StripeElements | null >( null );

	const [ state, setState ] = useState< 'loading' | 'ready' | 'unavailable' >(
		'loading'
	);

	const settings = getSetting< MethodSettings >( 'prwc_router_data', {} );
	const total = billing?.cartTotal?.value ?? 0;
	const currency = billing?.currency?.code ?? 'USD';

	// Mount Elements against this account's publishable key.
	useEffect( () => {
		let live = true;
		let element: { destroy: () => void } | null = null;

		const key = routing.provider.publishable_key ?? '';
		const configuration =
			routing.provider.payment_method_configuration ?? '';

		if ( key === '' ) {
			// Routed to an account whose publishable key was never saved.
			// Nothing can be collected, so say so rather than render an empty
			// box the customer cannot type into.
			setState( 'unavailable' );

			return;
		}

		void ( async () => {
			const factory = await loadStripeJs();

			if ( ! live ) {
				return;
			}

			if ( factory === null || mountPoint.current === null ) {
				setState( 'unavailable' );

				return;
			}

			const instance = factory( key );

			// Deferred mode: the PaymentIntent does not exist yet, because
			// the account to charge is not decided until the server re-runs
			// routing against the real order.
			//
			// Note what is NOT set: paymentMethodCreation: 'manual'. That
			// option belongs to the stripe.createPaymentMethod path, where
			// the browser makes a PaymentMethod and hands its id to the
			// server. This integration confirms with
			// confirmPayment({ elements, clientSecret }) instead, which
			// creates the payment method as part of confirming -- and which
			// is what lets the Payment Element offer whatever the account has
			// enabled rather than cards alone.
			const group = instance.elements( {
				mode: 'payment',
				// Stripe wants the smallest currency unit, which is what the
				// cart total already is. No arithmetic here for the same
				// reason there is none in StripeProvider: multiplying would
				// be a x100 bug on every zero-decimal currency.
				amount: Math.max( 1, total ),
				currency: currency.toLowerCase(),
				// The set of methods the merchant chose for this account.
				// It must match the one the PaymentIntent is created with,
				// or Stripe refuses the confirmation, so both come from the
				// same stored value. Left out, the account's default applies.
				...( configuration !== ''
					? { paymentMethodConfiguration: configuration }
					: {} ),
			} );

			// The server allowlists this; the check here only narrows the
			// type, so anything unexpected falls back to tabs.
			const payment = group.create( 'payment', {
				layout:
					settings.layout === 'accordion'
						? {
								type: 'accordion',
								defaultCollapsed: false,
								radios: true,
								spacedAccordionItems: false,
						  }
						: 'tabs',
			} );

			payment.mount( mountPoint.current );

			stripe.current = instance;
			elements.current = group;
			element = payment;

			setState( 'ready' );
		} )();

		return () => {
			live = false;
			element?.destroy();
			stripe.current = null;
			elements.current = null;
		};
		// routing.connection_uuid is in the parent's key, so this effect runs
		// once per mounted account. Total and currency are handled below.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [
		routing.connection_uuid,
		routing.provider.publishable_key,
		routing.provider.payment_method_configuration,
	] );

	// A cart edit that changes the total must not re-mount Elements -- that
	// would discard a half-typed card -- so the amount is updated in place.
	useEffect( () => {
		elements.current?.update?.( {
			amount: Math.max( 1, total ),
			currency: currency.toLowerCase(),
		} );
	}, [ total, currency ] );

	// Before the Store API call: validate the form. Not a payment.
	useEffect( () => {
		return eventRegistration.onPaymentSetup( async () => {
			const group = elements.current;

			if ( group === null ) {
				return {
					type: emitResponse.responseTypes.ERROR,
					message:
						'The card form is not ready yet. Please try again.',
				};
			}

			const { error } = await group.submit();

			if ( error ) {
				return {
					type: emitResponse.responseTypes.ERROR,
					message: error.message ?? 'Please check your card details.',
				};
			}

			return { type: emitResponse.responseTypes.SUCCESS };
		} );
	}, [ eventRegistration, emitResponse ] );

	// After the server replied, before the redirect: authenticate if asked,
	// then have the server confirm the outcome with Stripe.
	useEffect( () => {
		return eventRegistration.onCheckoutSuccess( async ( payload ) => {
			const details = readDetails(
				payload?.processingResponse?.paymentDetails
			);

			// The server settled it outright -- no authentication needed.
			if ( details.prwc_requires_action !== '1' ) {
				return true;
			}

			const secret = details.prwc_client_secret ?? '';
			const instance = stripe.current;
			const group = elements.current;

			if ( instance === null || group === null || secret === '' ) {
				return {
					type: emitResponse.responseTypes.FAIL,
					message:
						'This payment needs confirming but the card form is no longer available. Please try again.',
				};
			}

			const { error } = await instance.confirmPayment( {
				elements: group,
				clientSecret: secret,
				confirmParams: {
					// Where Stripe sends the customer back to for methods
					// that must leave the page. The checkout already decided
					// where this order ends up.
					return_url: details.redirect ?? window.location.href,
				},
				// Keep the customer here when the method allows it, so the
				// confirmation below can run before they are redirected.
				redirect: 'if_required',
			} );

			if ( error ) {
				return {
					type: emitResponse.responseTypes.FAIL,
					message:
						error.message ?? 'The payment could not be confirmed.',
				};
			}

			// Authentication succeeded in the browser. That is not yet
			// evidence the order was paid, so ask the server to ask Stripe.
			await confirmOrder(
				settings.confirm_url ?? '',
				settings.nonce ?? '',
				details.prwc_order_id ?? '',
				details.prwc_order_key ?? ''
			);

			// Proceed regardless of what confirmation reported. Stripe has
			// accepted the payment; if the server could not reach it, or the
			// intent is still processing, the webhook settles the order.
			// Failing here would tell a customer who has paid that they have
			// not, which is the worse of the two mistakes.
			return true;
		} );
	}, [
		eventRegistration,
		emitResponse,
		settings.confirm_url,
		settings.nonce,
	] );

	if ( state === 'unavailable' ) {
		return (
			<p className="prwc-payment-unavailable">
				Card payments are temporarily unavailable. Please choose another
				method or try again shortly.
			</p>
		);
	}

	return (
		<div className="prwc-payment-fields">
			{ state === 'loading' ? (
				<p className="prwc-payment-loading">
					Preparing secure payment…
				</p>
			) : null }
			<div ref={ mountPoint } />
		</div>
	);
}

export function PaymentFields( props: PaymentMethodProps ) {
	const routing = useRouting();

	// Injected by WooCommerce when it clones this element. Absent means the
	// blocks contract changed under us; better a notice than a dead form.
	if (
		props.eventRegistration === undefined ||
		props.emitResponse === undefined
	) {
		return (
			<p className="prwc-payment-unavailable">
				Card payments are temporarily unavailable.
			</p>
		);
	}

	if ( routing === null || ! routing.can_pay ) {
		// canMakePayment should already have hidden the method; this is the
		// belt to its braces, for the moment between a cart update landing and
		// the registry re-evaluating.
		return (
			<p className="prwc-payment-unavailable">
				This payment method is not available for your current cart.
			</p>
		);
	}

	// The key is the point: a change of routed account unmounts and remounts
	// everything below, which is the lifecycle Stripe Elements requires when
	// its publishable key changes.
	return (
		<StripeFields
			key={ routing.connection_uuid }
			routing={ routing }
			{ ...( props as InjectedPaymentMethodProps ) }
		/>
	);
}

/**
 * What the merchant sees in the block editor.
 *
 * The editor renders the payment method without the props WooCommerce
 * injects at checkout, and with no cart to route, so the live component
 * would correctly but unhelpfully report itself unavailable. A merchant
 * laying out their checkout page needs to see that a card form goes here,
 * not a warning about their own store.
 *
 * Deliberately inert: no Stripe.js, no network, nothing keyed to an account.
 */
export function PaymentFieldsPreview() {
	return (
		<div className="prwc-payment-fields prwc-payment-preview">
			<p>
				Card details are collected here, through the account your
				routing rules select for each order.
			</p>
		</div>
	);
}
