<?php
declare( strict_types=1 );

namespace PRWC\Payments\Stripe;

/**
 * Checks that a webhook really came from Stripe.
 *
 * @internal
 *
 * Stripe signs `timestamp.payload` with the endpoint's signing secret and
 * sends it as:
 *
 *     Stripe-Signature: t=1700000000,v1=<hex>,v1=<hex>
 *
 * Several v1 values can appear during a secret rotation, and any one matching
 * is a pass.
 *
 * Two properties this must have, and both are easy to lose:
 *
 *   1. The signature is computed over the EXACT bytes received. A body that
 *      has been decoded and re-encoded has different bytes -- key order and
 *      whitespace change -- and would never verify.
 *   2. Digests are compared in constant time. A byte-by-byte comparison that
 *      returns early leaks, over enough attempts, how much of a forged
 *      signature was correct.
 */
final class StripeWebhookVerifier {

	/**
	 * How far out of step a delivery may be, in seconds.
	 *
	 * Bounds a replay: an attacker who captures a valid request cannot send it
	 * back indefinitely. Five minutes is Stripe's own recommendation, and is
	 * wide enough for ordinary clock drift between two servers.
	 */
	private const TOLERANCE = 300;

	/**
	 * @param string                $rawBody Unmodified request body.
	 * @param array<string, string> $headers Request headers, lower-cased keys.
	 * @param string                $secret  Endpoint signing secret.
	 * @param int                   $now     Current unix time, injected so this is testable.
	 */
	public function verify( string $rawBody, array $headers, string $secret, int $now ): bool {
		if ( '' === trim( $secret ) ) {
			return false;
		}

		$header = $headers['stripe-signature'] ?? '';

		if ( '' === $header ) {
			return false;
		}

		[ $timestamp, $signatures ] = $this->parse( $header );

		if ( null === $timestamp || [] === $signatures ) {
			return false;
		}

		if ( abs( $now - $timestamp ) > self::TOLERANCE ) {
			return false;
		}

		$expected = hash_hmac( 'sha256', $timestamp . '.' . $rawBody, $secret );

		foreach ( $signatures as $candidate ) {
			// hash_equals, not ===, and the loop does not break early on a
			// mismatch for the same reason.
			if ( hash_equals( $expected, $candidate ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @return array{0: int|null, 1: list<string>}
	 */
	private function parse( string $header ): array {
		$timestamp  = null;
		$signatures = [];

		foreach ( explode( ',', $header ) as $part ) {
			$pair = explode( '=', trim( $part ), 2 );

			if ( 2 !== count( $pair ) ) {
				continue;
			}

			if ( 't' === $pair[0] && 1 === preg_match( '/^\d+$/', $pair[1] ) ) {
				$timestamp = (int) $pair[1];
				continue;
			}

			if ( 'v1' === $pair[0] && '' !== $pair[1] ) {
				$signatures[] = $pair[1];
			}
		}

		return [ $timestamp, $signatures ];
	}
}
