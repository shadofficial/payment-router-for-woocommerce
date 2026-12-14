<?php
declare( strict_types=1 );
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- these
// messages are developer-facing and never reach a response body. The REST layer
// catches domain exceptions and rethrows with literal-only text, and storage
// failures return a generic string, so no value taken from a request is ever
// echoed back; see Rest\InvalidRequestException and the controllers'
// storageError(). What the messages do reach is the log, where esc_html()
// would turn every quote and arrow into an entity and make the record harder
// to read than the failure it describes.

namespace PRWC\Platform\WordPress\Http;

use WP_Error;
use PRWC\Support\Http\HttpClientInterface;
use PRWC\Support\Http\HttpException;
use PRWC\Support\Http\HttpResponse;

/**
 * HTTP through WordPress.
 *
 * @internal
 *
 * Uses wp_remote_* rather than curl directly so that a site's configured
 * proxy, its filters and its blocked-host rules all still apply. A plugin that
 * bypasses the HTTP API is a plugin that stops working behind a corporate
 * proxy for reasons nobody can find.
 *
 * A short timeout on purpose. This runs inside a checkout request with a
 * customer waiting; a provider that has not answered in fifteen seconds is not
 * about to.
 */
final class WordPressHttpClient implements HttpClientInterface {

	private const TIMEOUT = 15;

	/**
	 * @param array<string, mixed>  $fields  Body fields.
	 * @param array<string, string> $headers Request headers.
	 *
	 * @throws HttpException When the request could not be completed.
	 */
	public function post( string $url, array $fields, array $headers = [] ): HttpResponse {
		return $this->send(
			$url,
			[
				'method'  => 'POST',
				'headers' => $headers,
				// Form-encoded rather than JSON: Stripe's API takes
				// application/x-www-form-urlencoded, and build_query handles
				// the nested bracket syntax it expects.
				'body'    => $fields,
			]
		);
	}

	/**
	 * @param array<string, string> $headers Request headers.
	 *
	 * @throws HttpException When the request could not be completed.
	 */
	public function get( string $url, array $headers = [] ): HttpResponse {
		return $this->send(
			$url,
			[
				'method'  => 'GET',
				'headers' => $headers,
			]
		);
	}

	/**
	 * @param array<string, mixed> $args wp_remote_request arguments.
	 *
	 * @throws HttpException When the request could not be completed.
	 */
	private function send( string $url, array $args ): HttpResponse {
		$args['timeout']     = self::TIMEOUT;
		$args['redirection'] = 0;

		$response = wp_remote_request( $url, $args );

		if ( $response instanceof WP_Error ) {
			// The WP_Error message names the host and the transport failure.
			// Safe to surface internally; the caller decides what reaches a
			// customer.
			throw HttpException::transport( $response->get_error_message() );
		}

		// wp_remote_retrieve_headers() returns a case-insensitive dictionary
		// for a real response and a plain array for some transports and for a
		// cached or filtered one. Assuming the dictionary is a fatal on the
		// paths that return the array.
		$rawHeaders = wp_remote_retrieve_headers( $response );

		if ( is_object( $rawHeaders ) && method_exists( $rawHeaders, 'getAll' ) ) {
			$rawHeaders = $rawHeaders->getAll();
		}

		$headers = [];

		if ( is_array( $rawHeaders ) ) {
			foreach ( $rawHeaders as $name => $value ) {
				$headers[ strtolower( (string) $name ) ] = is_array( $value )
					? (string) reset( $value )
					: (string) $value;
			}
		}

		return new HttpResponse(
			(int) wp_remote_retrieve_response_code( $response ),
			(string) wp_remote_retrieve_body( $response ),
			$headers
		);
	}
}

// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
