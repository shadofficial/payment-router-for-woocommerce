<?php
declare( strict_types=1 );

namespace PRWC\Support\Http;

use RuntimeException;

/**
 * The request did not complete.
 *
 * @internal
 *
 * Transport failures only -- DNS, TLS, timeout, a connection refused. An HTTP
 * 402 from a payment provider is a perfectly successful request that happens
 * to say no, and is returned as a response rather than thrown.
 */
final class HttpException extends RuntimeException {

	public static function transport( string $reason ): self {
		return new self( sprintf( 'The request could not be completed: %s', $reason ) );
	}
}
