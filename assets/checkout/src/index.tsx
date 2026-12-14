/**
 * Registers the router's payment method with the block checkout.
 *
 * Two responsibilities, both driven by `extensions.prwc` on the cart:
 *
 *   1. canMakePayment returns false when nothing can route, so an uncovered
 *      cart hides the payment method instead of failing at the end of
 *      checkout.
 *   2. The payment fields re-mount when connection_uuid changes, because the
 *      publishable key belongs to a specific account and Stripe Elements binds
 *      to it at mount time. A cart edit that re-routes to a different account
 *      must not leave Elements pointing at the old one.
 */

import { registerPaymentMethod } from '@woocommerce/blocks-registry';
import { getSetting } from '@woocommerce/settings';
import { decodeEntities } from '@wordpress/html-entities';
import { routingFrom } from './types';
import { PaymentFields, PaymentFieldsPreview } from './PaymentFields';

const PAYMENT_METHOD_NAME = 'prwc_router';

interface MethodSettings {
	title?: string;
	description?: string;
	supports?: string[];
}

const settings = getSetting( 'prwc_router_data', {} ) as MethodSettings;

const Label = () => <span>{ decodeEntities( settings.title ?? 'Card' ) }</span>;

registerPaymentMethod( {
	name: PAYMENT_METHOD_NAME,
	label: <Label />,
	ariaLabel: decodeEntities( settings.title ?? 'Card' ),
	content: <PaymentFields />,
	// The editor has no cart and injects none of the checkout props, so it
	// gets a static preview rather than the live form.
	edit: <PaymentFieldsPreview />,

	/**
	 * Hide the method when the cart cannot be routed.
	 *
	 * Returning false here is the difference between a customer seeing no card
	 * option and a customer filling in their card, pressing Pay, and being
	 * told no. The server would refuse either way -- PaymentCoordinator fails
	 * closed -- but only one of those is a checkout.
	 * @param root0
	 * @param root0.cart
	 */
	canMakePayment: ( { cart }: { cart?: unknown } ) => {
		const routing = routingFrom( cart );

		return routing !== null && routing.can_pay === true;
	},

	supports: {
		features: settings.supports ?? [ 'products' ],
	},
} );
