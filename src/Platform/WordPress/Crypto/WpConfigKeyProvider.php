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

namespace PRWC\Platform\WordPress\Crypto;

use PRWC\Support\Crypto\CryptoException;
use PRWC\Support\Crypto\KeyProviderInterface;
use PRWC\Support\Crypto\SecretStoreInterface;

/**
 * Resolves the credential encryption key from wp-config.php.
 *
 * Preferred source is a dedicated constant:
 *
 *     define( 'PRWC_ENCRYPTION_KEY', '<base64 of 32 random bytes>' );
 *
 * It lives in wp-config.php specifically so that it is NOT in the database.
 * The threat being defended against is a database dump -- via SQL injection in
 * an unrelated plugin, a leaked backup, or a compromised phpMyAdmin -- which is
 * by a wide margin the most common way WordPress sites leak data. A key stored
 * in wp_options would be included in that dump and would protect nothing.
 *
 * Fallback derives a key from WordPress's own salts using HKDF-SHA256. This
 * keeps the plugin working on a site that has not been configured, but it is
 * strictly worse: administrators are routinely advised to rotate salts, and
 * doing so would make every stored credential permanently undecryptable.
 * isDedicated() reports which path was taken so the admin layer can say so.
 *
 * @internal
 */
final class WpConfigKeyProvider implements KeyProviderInterface {

	/**
	 * Constant holding a base64-encoded 32-byte key.
	 */
	public const KEY_CONSTANT = 'PRWC_ENCRYPTION_KEY';

	/**
	 * HKDF context string. Changing it invalidates every derived key, so it is
	 * versioned and must never be edited in place.
	 */
	private const DERIVATION_INFO = 'prwc:credential-encryption:v1';

	/**
	 * WordPress salts used as derivation input, in order.
	 */
	private const SALT_CONSTANTS = [ 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY' ];

	private ?string $cachedKey = null;

	private bool $dedicated = false;

	public function key(): string {
		if ( null !== $this->cachedKey ) {
			return $this->cachedKey;
		}

		$explicit = $this->explicitKey();

		if ( null !== $explicit ) {
			$this->dedicated = true;
			$this->cachedKey = $explicit;

			return $this->cachedKey;
		}

		$this->dedicated = false;
		$this->cachedKey = $this->derivedKey();

		return $this->cachedKey;
	}

	public function isDedicated(): bool {
		// Resolving populates the flag; callers may ask in either order.
		$this->key();

		return $this->dedicated;
	}

	/**
	 * Read and validate the dedicated constant.
	 *
	 * A malformed constant is treated as a hard error rather than silently
	 * falling back, because silently using a different key than the
	 * administrator configured would decrypt nothing they previously stored.
	 *
	 * @return string|null Raw key bytes, or null when the constant is absent.
	 *
	 * @throws CryptoException When the constant is present but unusable.
	 */
	private function explicitKey(): ?string {
		if ( ! defined( self::KEY_CONSTANT ) ) {
			return null;
		}

		$raw = constant( self::KEY_CONSTANT );

		if ( ! is_string( $raw ) || '' === $raw ) {
			throw new CryptoException(
				sprintf( '%s is defined but is not a non-empty string.', self::KEY_CONSTANT )
			);
		}

		// The key constant is written base64 so it survives wp-config.php as a
		// printable string. Strict mode is on, so anything malformed fails below
		// rather than silently decoding to garbage that would then be used as an
		// encryption key.
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- see above.
		$decoded = base64_decode( $raw, true );

		if ( false === $decoded ) {
			throw new CryptoException(
				sprintf( '%s is not valid base64.', self::KEY_CONSTANT )
			);
		}

		if ( SecretStoreInterface::KEY_BYTES !== strlen( $decoded ) ) {
			throw new CryptoException(
				sprintf(
					'%s must decode to exactly %d bytes, got %d. Generate one with: php -r "echo base64_encode(random_bytes(32));"',
					self::KEY_CONSTANT,
					SecretStoreInterface::KEY_BYTES,
					strlen( $decoded )
				)
			);
		}

		return $decoded;
	}

	/**
	 * Derive a key from WordPress salts.
	 *
	 * @throws CryptoException When the salts are missing or left at defaults.
	 */
	private function derivedKey(): string {
		$material = '';

		foreach ( self::SALT_CONSTANTS as $constant ) {
			if ( ! defined( $constant ) ) {
				continue;
			}

			$value = constant( $constant );

			// A fresh wp-config.php ships these as the literal placeholder
			// text. Deriving from it would give every such site an identical
			// key, which is worse than refusing.
			if ( ! is_string( $value ) || '' === $value || str_contains( $value, 'put your unique phrase here' ) ) {
				continue;
			}

			$material .= $value;
		}

		if ( strlen( $material ) < 64 ) {
			throw new CryptoException(
				sprintf(
					'Cannot derive an encryption key: WordPress salts are missing or unset. Define %s in wp-config.php.',
					self::KEY_CONSTANT
				)
			);
		}

		$salt = defined( 'NONCE_SALT' ) && is_string( constant( 'NONCE_SALT' ) )
			? (string) constant( 'NONCE_SALT' )
			: '';

		return hash_hkdf( 'sha256', $material, SecretStoreInterface::KEY_BYTES, self::DERIVATION_INFO, $salt );
	}
}

// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
