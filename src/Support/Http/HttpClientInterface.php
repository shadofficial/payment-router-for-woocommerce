<?php
declare( strict_types=1 );

namespace PRWC\Support\Http;

/**
 * Somewhere to send an HTTP request.
 *
 * @internal
 *
 * Exists because of the layering rule: src/Payments may not reference
 * WordPress, so a provider adapter cannot call wp_remote_post(). That rule
 * looks like bureaucracy until the first time a provider needs testing, at
 * which point the seam is already there.
 *
 * Deliberately not PSR-18. PSR-18 drags in PSR-7 messages and a factory, which
 * would be three dependencies to send a form-encoded POST. If a provider ever
 * needs a real PSR-18 client, it can adapt this.
 */
interface HttpClientInterface {

	/**
	 * Send a form-encoded POST.
	 *
	 * @param string                $url     Absolute URL.
	 * @param array<string, mixed>  $fields  Body, form-encoded by the implementation.
	 * @param array<string, string> $headers Request headers.
	 *
	 * @throws HttpException When the request could not be completed at all.
	 */
	public function post( string $url, array $fields, array $headers = [] ): HttpResponse;

	/**
	 * @param array<string, string> $headers Request headers.
	 *
	 * @throws HttpException When the request could not be completed at all.
	 */
	public function get( string $url, array $headers = [] ): HttpResponse;
}
