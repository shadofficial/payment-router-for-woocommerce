<?php
declare( strict_types=1 );

namespace WPR\Domain;

/**
 * Outcome of a payment attempt.
 *
 * PUBLIC API.
 *
 * @api
 */
enum PaymentStatus: string {

	case Succeeded = 'succeeded';

	/**
	 * Awaiting the customer: authentication, a redirect, an offline transfer.
	 */
	case Pending = 'pending';

	case Failed = 'failed';
}
