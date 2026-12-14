/**
 * Asks the server to settle an order the browser has just authenticated.
 *
 * The browser knowing that 3-D Secure succeeded is not the same as the store
 * knowing the order was paid. This hands the question to the server, which
 * asks the provider; see PRWC\Rest\CheckoutController.
 *
 * Authorised by the order key rather than a capability, because the person
 * paying is usually a guest. The key is already in the URL they are about to
 * be redirected to.
 */

export interface ConfirmOutcome {
	paid: boolean;
	status: string;
}

export async function confirmOrder(
	endpoint: string,
	nonce: string,
	orderId: string,
	orderKey: string
): Promise< ConfirmOutcome | null > {
	if ( endpoint === '' || orderId === '' || orderKey === '' ) {
		return null;
	}

	try {
		const response = await fetch( endpoint, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': nonce,
			},
			body: JSON.stringify( {
				order_id: Number( orderId ),
				order_key: orderKey,
			} ),
		} );

		if ( ! response.ok ) {
			return null;
		}

		const body = ( await response.json() ) as Partial< ConfirmOutcome >;

		return {
			paid: body.paid === true,
			status: typeof body.status === 'string' ? body.status : 'unknown',
		};
	} catch {
		// Unreachable is not the same as unpaid. The webhook is the other way
		// this order settles, so a failed confirmation must not fail a
		// payment that may well have gone through.
		return null;
	}
}
