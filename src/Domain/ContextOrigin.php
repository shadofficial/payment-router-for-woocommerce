<?php
declare( strict_types=1 );

namespace PRWC\Domain;

/**
 * Where a routing context was built from.
 *
 * PUBLIC API.
 *
 * The same rules evaluate against a live cart and against a finished order.
 * The engine does not care which, but conditions and logs do: a cart has no
 * order number, and a provisional decision is allowed to be wrong in a way an
 * authoritative one is not.
 *
 * @api
 */
enum ContextOrigin: string {

	case Cart  = 'cart';
	case Order = 'order';

	/**
	 * Whether a decision from this origin may be used to take money.
	 */
	public function isAuthoritative(): bool {
		return self::Order === $this;
	}
}
