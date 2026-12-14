<?php
declare( strict_types=1 );

namespace PRWC\Rest;

use InvalidArgumentException;

/**
 * A request body could not be turned into something the domain accepts.
 *
 * @internal
 *
 * Carries a code as well as a message so the controller can return a stable
 * machine-readable error. The message is written for a developer reading an
 * API response, not for a customer, and never echoes the offending value back
 * -- an error response that reflects input is a reflected-XSS shape even when
 * the body is JSON.
 */
final class InvalidRequestException extends InvalidArgumentException {

	private function __construct(
		private readonly string $errorCode,
		string $message
	) {
		parent::__construct( $message );
	}

	public static function badField( string $field, string $expected ): self {
		return new self(
			'prwc_invalid_' . $field,
			sprintf( 'The "%s" field must be %s.', $field, $expected )
		);
	}

	public static function missingField( string $field ): self {
		return new self( 'prwc_missing_' . $field, sprintf( 'The "%s" field is required.', $field ) );
	}

	public function errorCode(): string {
		return $this->errorCode;
	}
}
