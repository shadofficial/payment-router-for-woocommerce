<?php
declare( strict_types=1 );

namespace PRWC\Platform\WordPress\Checkout;

use WC_Order;

/**
 * Settles an order whose customer was sent away to pay and has come back.
 *
 * @internal
 *
 * Card payments finish inside the checkout: 3-D Secure runs in a modal, the
 * onCheckoutSuccess observer waits for it, and the browser asks the server to
 * confirm before it redirects. Nothing leaves the page.
 *
 * Redirect methods do not work that way. iDEAL, Bancontact, Klarna, Alipay
 * and the rest send the customer to their bank or provider, which means the
 * checkout script is gone -- the observer never resolves and the confirm call
 * it would have made never happens. The order sits pending until a webhook
 * arrives, which on a firewalled or local site may be never, and in the usual
 * case is still some seconds after the customer is already looking at the
 * order-received page wondering whether they paid.
 *
 * So the return itself is the trigger. Asking the provider at this moment is
 * the same question the browser would have asked, posed by the one party that
 * is definitely present.
 *
 * Nothing here trusts the request. Stripe appends payment_intent and
 * redirect_status to the return URL, and both are ignored: the reference comes
 * from order meta and the verdict comes from the provider. A customer who
 * edits redirect_status=succeeded into their own URL changes nothing.
 */
final class ReturnConfirmation {

	public function __construct(
		private readonly PaymentConfirmer $confirmer
	) {}

	public function register(): void {
		add_action( 'woocommerce_thankyou', [ $this, 'confirm' ] );
	}

	/**
	 * @param mixed $orderId Order the customer has returned to.
	 */
	public function confirm( $orderId ): void {
		$order = wc_get_order( $orderId );

		if ( ! $order instanceof WC_Order ) {
			return;
		}

		// Only this gateway's orders. Another gateway's pending order is not
		// ours to ask about, and we hold no credentials for it.
		if ( RouterGateway::GATEWAY_ID !== $order->get_payment_method() ) {
			return;
		}

		// Already settled, by the checkout's own confirm call or by a webhook
		// that arrived first. Returning here keeps a refreshed order-received
		// page from making a provider call per page view.
		if ( $order->is_paid() ) {
			return;
		}

		// PaymentConfirmer is idempotent and fails safe: an unreachable
		// provider leaves the order pending for the webhook rather than
		// failing a payment that may well have gone through.
		$this->confirmer->confirm( $order );
	}
}
