<?php
declare( strict_types=1 );

namespace PRWC\Support\Crypto;

use RuntimeException;

/**
 * Raised on any encryption or decryption failure.
 *
 * Messages are written for developers and MUST NOT be surfaced to customers or
 * echoed into a REST response. They never contain key material, plaintext, or
 * ciphertext -- only what went wrong structurally.
 *
 * @internal
 */
final class CryptoException extends RuntimeException {

	public static function badKeyLength( int $actual ): self {
		return new self(
			sprintf( 'Encryption key must be %d bytes, got %d.', SecretStoreInterface::KEY_BYTES, $actual )
		);
	}

	public static function encryptionFailed(): self {
		return new self( 'Encryption failed.' );
	}

	public static function malformedEnvelope( string $reason ): self {
		return new self( sprintf( 'Malformed ciphertext envelope: %s.', $reason ) );
	}

	public static function decryptionFailed(): self {
		// Deliberately indistinguishable from an authentication-tag mismatch.
		// Distinguishing "wrong key" from "tampered data" leaks an oracle.
		return new self( 'Decryption failed: the data could not be authenticated.' );
	}

	public static function missingExtension(): self {
		return new self( 'The OpenSSL extension with AES-256-GCM support is required.' );
	}
}
