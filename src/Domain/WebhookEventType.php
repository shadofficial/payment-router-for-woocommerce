<?php
declare( strict_types=1 );

namespace PRWC\Domain;

/**
 * The provider notifications this plugin acts on.
 *
 * PUBLIC API.
 *
 * Deliberately short. Every entry here is something that changes an order's
 * state; a provider's other events are interpreted as null and ignored, which
 * is the correct response to the overwhelming majority of them.
 *
 * @api
 */
enum WebhookEventType: string {

	/**
	 * The money arrived. For a payment that was pending -- 3-D Secure, a
	 * redirect, a slow method -- this is what completes the order.
	 */
	case PaymentSucceeded = 'payment_succeeded';

	case PaymentFailed = 'payment_failed';

	/**
	 * Refunded at the provider rather than through WooCommerce, which happens
	 * whenever a merchant uses the provider's own dashboard.
	 */
	case RefundSucceeded = 'refund_succeeded';

	/**
	 * The customer disputed the charge. Does not change the order by itself --
	 * that is a decision for the merchant -- but it must be visible on it.
	 */
	case DisputeOpened = 'dispute_opened';
}
