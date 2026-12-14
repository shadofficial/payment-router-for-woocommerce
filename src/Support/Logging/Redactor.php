<?php
declare( strict_types=1 );

namespace PRWC\Support\Logging;

/**
 * Strips secrets and personal data out of log context.
 *
 * This class is the single enforcement point for two rules that the rest of the
 * codebase is otherwise free to forget:
 *
 *   1. Never log credentials, signatures, or card data.
 *   2. Never log personal data.
 *
 * It is applied by Logger to every context array, unconditionally. Call sites
 * are not trusted to redact, and must not try: a developer adding a debug line
 * at 2am is exactly the situation this exists for. Over-redaction is the
 * intended failure mode.
 *
 * Redaction is by key name AND by value shape, because a secret passed under an
 * innocuous key ('data', 'body') is still a secret.
 *
 * @internal
 */
final class Redactor {

	public const PLACEHOLDER = '[redacted]';

	/**
	 * Maximum nesting depth to walk. Beyond it, the branch is replaced wholesale.
	 */
	private const MAX_DEPTH = 8;

	/**
	 * Case-insensitive substrings; any key containing one is redacted.
	 *
	 * @var list<string>
	 */
	private const SENSITIVE_KEY_PARTS = [
		// Credentials and signing material.
		'secret',
		'password',
		'passwd',
		'token',
		'api_key',
		'apikey',
		'authorization',
		'signature',
		'credential',
		'private_key',
		'bearer',
		'nonce',
		'salt',

		// Card data. Should never reach us -- we are never in scope for raw
		// PAN -- but if a provider error payload echoes it back, it stops here.
		'cvv',
		'cvc',
		'card_number',
		'cardnumber',
		'security_code',

		// Personal data.
		'email',
		'phone',
		'first_name',
		'last_name',
		'full_name',
		'address',
		'address_1',
		'address_2',
		'postcode',
		'postal_code',
		'ip_address',
		'remote_addr',
		'user_agent',
		'tax_id',
	];

	/**
	 * Keys redacted only on an exact (case-insensitive) match.
	 *
	 * These are short words that appear inside perfectly ordinary key names --
	 * "pan" inside "company" and "panel", "vat" inside "private", "zip" inside
	 * "zipped" -- so matching them as substrings would shred useful logs while
	 * protecting nothing extra.
	 *
	 * @var list<string>
	 */
	private const SENSITIVE_KEY_EXACT = [
		'pan',
		'vat',
		'zip',
		'auth',
		'ip',
		'name',
	];

	/**
	 * Value patterns that are secret regardless of the key they appear under.
	 *
	 * @var list<string>
	 */
	private const SENSITIVE_VALUE_PATTERNS = [
		'/\b[sr]k_(?:live|test)_[A-Za-z0-9]{10,}/',   // Stripe secret & restricted keys.
		'/\bwhsec_[A-Za-z0-9+\/=_-]{10,}/',           // Stripe webhook signing secrets.
		'/\bBearer\s+[A-Za-z0-9._~+\/-]{10,}=*/i',    // Authorization header values.
		'/\beyJ[A-Za-z0-9._-]{20,}/',                 // JWTs.
		'/-----BEGIN [A-Z ]*PRIVATE KEY-----/',       // PEM private keys.
	];

	/**
	 * Redact a context array.
	 *
	 * @param array<array-key, mixed> $context Arbitrary log context.
	 *
	 * @return array<array-key, mixed> Same shape, sensitive values replaced.
	 */
	public function redact( array $context ): array {
		/** @var array<array-key, mixed> $result */
		$result = $this->walk( $context, 0 );

		return $result;
	}

	/**
	 * Redact a single string value.
	 *
	 * Exposed so that message bodies -- not just context -- can be cleaned.
	 */
	public function redactString( string $value ): string {
		foreach ( self::SENSITIVE_VALUE_PATTERNS as $pattern ) {
			$value = (string) preg_replace( $pattern, self::PLACEHOLDER, $value );
		}

		return $this->maskPans( $value );
	}

	/**
	 * Whether a key name is considered sensitive.
	 */
	public function isSensitiveKey( string $key ): bool {
		$normalised = strtolower( $key );

		if ( in_array( $normalised, self::SENSITIVE_KEY_EXACT, true ) ) {
			return true;
		}

		foreach ( self::SENSITIVE_KEY_PARTS as $part ) {
			if ( str_contains( $normalised, $part ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param mixed $value Value to clean.
	 * @param int   $depth Current nesting depth.
	 */
	private function walk( mixed $value, int $depth ): mixed {
		if ( $depth > self::MAX_DEPTH ) {
			return '[truncated: max depth]';
		}

		if ( is_array( $value ) ) {
			$clean = [];

			foreach ( $value as $key => $item ) {
				if ( is_string( $key ) && $this->isSensitiveKey( $key ) ) {
					$clean[ $key ] = self::PLACEHOLDER;
					continue;
				}

				$clean[ $key ] = $this->walk( $item, $depth + 1 );
			}

			return $clean;
		}

		if ( is_string( $value ) ) {
			return $this->redactString( $value );
		}

		if ( is_scalar( $value ) || null === $value ) {
			return $value;
		}

		// Objects are never serialised into logs. Their internals are unknown
		// and may hold credentials; the class name is the useful part anyway.
		return sprintf( '[object %s]', get_debug_type( $value ) );
	}

	/**
	 * Mask anything that looks like a payment card number.
	 *
	 * A Luhn check gates the replacement so that order numbers, timestamps and
	 * other long digit runs survive -- an unconditional 13-19 digit rule would
	 * shred ordinary logs.
	 */
	private function maskPans( string $value ): string {
		return (string) preg_replace_callback(
			'/\b(?:\d[ -]?){12,18}\d\b/',
			static function ( array $matches ): string {
				$digits = preg_replace( '/\D/', '', $matches[0] ) ?? '';

				if ( strlen( $digits ) < 13 || strlen( $digits ) > 19 ) {
					return $matches[0];
				}

				// Luhn.
				$sum    = 0;
				$double = false;

				for ( $i = strlen( $digits ) - 1; $i >= 0; $i-- ) {
					$digit = (int) $digits[ $i ];

					if ( $double ) {
						$digit *= 2;

						if ( $digit > 9 ) {
							$digit -= 9;
						}
					}

					$sum   += $digit;
					$double = ! $double;
				}

				return 0 === $sum % 10 ? self::PLACEHOLDER : $matches[0];
			},
			$value
		);
	}
}
