<?php
declare( strict_types=1 );

namespace PRWC\Contracts;

use PRWC\Domain\WebhookEvent;

/**
 * A provider that sends asynchronous notifications.
 *
 * PUBLIC API, separate from PaymentProviderInterface for the same reason
 * SupportsRefunds is.
 *
 * @api
 */
interface SupportsWebhooks {

	/**
	 * Verify that a payload really came from the provider.
	 *
	 * Given the RAW request body, before any parsing. Signatures are computed
	 * over exact bytes, and a body that has been JSON-decoded and re-encoded
	 * is no longer those bytes -- key order and whitespace both change. A
	 * verifier handed parsed input cannot do its job.
	 *
	 * Implementations must compare digests in constant time.
	 *
	 * @param string                $rawBody    Unmodified request body.
	 * @param array<string, string> $headers    Request headers, lower-cased keys.
	 * @param string                $secret     This connection's webhook signing secret.
	 */
	public function verifyWebhook( string $rawBody, array $headers, string $secret ): bool;

	/**
	 * Interpret a verified payload.
	 *
	 * Called only after verifyWebhook() has returned true.
	 *
	 * @param array<string, mixed> $payload Decoded, verified body.
	 *
	 * @return WebhookEvent|null Null when the event is one this provider does
	 *                           not act on, which is most of them.
	 */
	public function interpretWebhook( array $payload ): ?WebhookEvent;
}
