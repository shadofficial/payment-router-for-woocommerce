/**
 * The `extensions.prwc` payload the Store API adds to every cart response.
 *
 * Mirrors CartExtension::schema(). Everything here is public to anyone who can
 * see their own cart: the connection uuid is an opaque identifier, and
 * provider data comes from describe(), which is handed public configuration
 * only. There is no field here that could carry a secret.
 */
export interface RoutingExtension {
	can_pay: boolean;
	reason: string;
	connection_uuid: string;
	context_hash: string;
	provider: {
		provider?: string;
		label?: string;
		publishable_key?: string;
		/** The set of methods chosen for this account; empty for its default. */
		payment_method_configuration?: string;
		account_label?: string;
	};
}

export interface CartLike {
	extensions?: {
		prwc?: RoutingExtension;
	};
}

/**
 * Narrow the registry's `unknown` cart into the shape this bundle expects.
 *
 * The registry cannot know our extension's type, so it hands over `unknown`.
 * Casting would be shorter and would also mean a malformed payload reached
 * canMakePayment as a half-valid object. Checking each field means a cart
 * response we do not recognise reads as "cannot pay", which is the safe
 * direction: the method hides rather than offering a payment the server will
 * refuse.
 *
 * @param cart Cart object from the blocks registry.
 * @return The routing payload, or null when it is absent or malformed.
 */
export function routingFrom( cart: unknown ): RoutingExtension | null {
	if ( typeof cart !== 'object' || cart === null ) {
		return null;
	}

	const extensions = ( cart as CartLike ).extensions;

	if ( typeof extensions !== 'object' || extensions === null ) {
		return null;
	}

	const routing = extensions.prwc;

	if ( typeof routing !== 'object' || routing === null ) {
		return null;
	}

	if ( typeof routing.can_pay !== 'boolean' ) {
		return null;
	}

	return routing;
}

/**
 * The subset of PaymentMethodInterface this bundle uses.
 *
 * WooCommerce clones the registered `content` element with a large bag of
 * props. Only what is actually read is declared here -- a fuller set would be
 * guesswork about an API this code does not call, and would go stale silently.
 */

export interface EmitResponse {
	responseTypes: {
		SUCCESS: string;
		ERROR: string;
		FAIL: string;
	};
	noticeContexts: Record< string, string >;
}

export interface ObserverResponse {
	type: string;
	message?: string;
	meta?: { paymentMethodData?: Record< string, string > };
}

export interface CheckoutSuccessPayload {
	processingResponse?: {
		paymentStatus?: string;
		paymentDetails?: unknown;
	};
}

/**
 * Note that everything here is optional.
 *
 * WooCommerce injects these by cloning the registered element, so at the
 * point this bundle writes `<PaymentFields />` none of them exist yet and
 * TypeScript is right to say so. Declaring them optional keeps that honest:
 * the component checks for them once and renders an unavailable notice if
 * they are missing, so a change to the blocks contract degrades into a
 * visible message rather than a white screen where the card form should be.
 */
export interface PaymentMethodProps {
	billing?: {
		cartTotal?: { value?: number };
		currency?: { code?: string };
	};
	emitResponse?: EmitResponse;
	eventRegistration?: {
		/** Each returns its own unsubscribe function. */
		onPaymentSetup: (
			observer: () => Promise< ObserverResponse >
		) => () => void;
		onCheckoutSuccess: (
			observer: (
				payload: CheckoutSuccessPayload
			) => Promise< ObserverResponse | boolean >
		) => () => void;
	};
}

/** The same props once WooCommerce has actually supplied them. */
export interface InjectedPaymentMethodProps extends PaymentMethodProps {
	emitResponse: EmitResponse;
	eventRegistration: NonNullable< PaymentMethodProps[ 'eventRegistration' ] >;
}
