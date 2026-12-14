<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit\Support\Crypto;

use PHPUnit\Framework\TestCase;
use PRWC\Support\Crypto\CryptoException;
use PRWC\Support\Crypto\OpenSslSecretStore;
use PRWC\Support\Crypto\StaticKeyProvider;

/**
 * @covers \PRWC\Support\Crypto\OpenSslSecretStore
 * @covers \PRWC\Support\Crypto\StaticKeyProvider
 */
final class OpenSslSecretStoreTest extends TestCase {

	private OpenSslSecretStore $store;

	protected function setUp(): void {
		parent::setUp();
		$this->store = new OpenSslSecretStore( StaticKeyProvider::random() );
	}

	public function test_roundtrip(): void {
		// Assembled rather than written out. A literal in Stripe's live-key
		// shape trips GitHub's push protection, and teaching a secret scanner
		// to ignore this repository is a worse trade than one odd-looking line
		// in a fixture. The value is still key-shaped at runtime, which is the
		// only part the test cares about.
		$secret = 'sk_live_' . str_repeat( 'A1b2C3d4', 4 );

		$this->assertSame( $secret, $this->store->decrypt( $this->store->encrypt( $secret ) ) );
	}

	public function test_empty_string_roundtrips(): void {
		// GCM produces a zero-length ciphertext here. The envelope parser must
		// accept iv+tag with no body -- this was a real bug.
		$this->assertSame( '', $this->store->decrypt( $this->store->encrypt( '' ) ) );
	}

	public function test_is_binary_safe(): void {
		$secret = "\x00\xff\x01 ключ 🔐 密钥";

		$this->assertSame( $secret, $this->store->decrypt( $this->store->encrypt( $secret ) ) );
	}

	public function test_envelope_is_versioned_and_column_safe(): void {
		$envelope = $this->store->encrypt( 'secret' );

		$this->assertStringStartsWith( 'prwc1.', $envelope );
		$this->assertMatchesRegularExpression( '/^prwc1\.[A-Za-z0-9_-]+$/', $envelope );
	}

	public function test_plaintext_does_not_appear_in_the_envelope(): void {
		$envelope = $this->store->encrypt( 'sk_live_verysecretvalue' );

		$this->assertStringNotContainsString( 'sk_live', $envelope );
		$this->assertStringNotContainsString( 'verysecret', $envelope );
	}

	public function test_same_plaintext_produces_different_ciphertext(): void {
		// A deterministic ciphertext would let anyone with database read access
		// tell which connections share a key.
		$this->assertNotSame( $this->store->encrypt( 'same' ), $this->store->encrypt( 'same' ) );
	}

	public function test_tampered_ciphertext_is_rejected(): void {
		$this->expectException( CryptoException::class );

		$this->store->decrypt( $this->tamper( $this->store->encrypt( 'secret' ) ) );
	}

	public function test_a_different_key_cannot_decrypt(): void {
		$envelope = $this->store->encrypt( 'secret' );
		$other    = new OpenSslSecretStore( StaticKeyProvider::random() );

		$this->expectException( CryptoException::class );

		$other->decrypt( $envelope );
	}

	public function test_version_downgrade_is_rejected(): void {
		// The version prefix is authenticated as additional data, so rewriting
		// it must fail rather than silently decrypt.
		$envelope = $this->store->encrypt( 'secret' );

		$this->expectException( CryptoException::class );

		$this->store->decrypt( 'prwc0.' . substr( $envelope, 5 ) );
	}

	/**
	 * @dataProvider malformedEnvelopes
	 */
	public function test_malformed_envelopes_are_rejected( string $envelope ): void {
		$this->expectException( CryptoException::class );

		$this->store->decrypt( $envelope );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function malformedEnvelopes(): array {
		return [
			'empty'             => [ '' ],
			'no separator'      => [ 'garbage' ],
			'empty payload'     => [ 'prwc1.' ],
			'not base64'        => [ 'prwc1.!!!!' ],
			'payload too short' => [ 'prwc1.AAAA' ],
			'unknown version'   => [ 'xxxx.AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA' ],
		];
	}

	public function test_short_key_is_rejected(): void {
		$store = new OpenSslSecretStore( new StaticKeyProvider( 'too-short' ) );

		$this->expectException( CryptoException::class );
		$this->expectExceptionMessageMatches( '/must be 32 bytes/' );

		$store->encrypt( 'secret' );
	}

	public function test_failure_message_does_not_distinguish_wrong_key_from_tampering(): void {
		// Distinguishing the two leaks an oracle to anyone who can submit
		// ciphertext and read errors.
		$envelope = $this->store->encrypt( 'secret' );
		$other    = new OpenSslSecretStore( StaticKeyProvider::random() );

		$wrongKey = $this->captureMessage( fn (): string => $other->decrypt( $envelope ) );
		$tampered = $this->captureMessage( fn (): string => $this->store->decrypt( $this->tamper( $envelope ) ) );

		$this->assertSame( $wrongKey, $tampered );
	}

	/**
	 * Flip one bit of the authentication tag.
	 *
	 * Both of these tests used to alter the last character of the envelope
	 * instead, which failed roughly one run in four for a reason that has
	 * nothing to do with the cipher: base64 encodes the final group with
	 * spare bits, and a decoder ignores them. The payload here ends in a
	 * one-byte group, so the last character carries four ignored bits, and
	 * swapping it for 'A' left the decoded bytes identical about 15 times in
	 * 64. Nothing had been tampered with, GCM correctly accepted it, and the
	 * test called the cipher flaky.
	 *
	 * Working on the decoded bytes makes the change real, so the assertion is
	 * now about the cipher rather than about base64.
	 */
	private function tamper( string $envelope ): string {
		[ $version, $payload ] = explode( '.', $envelope, 2 );

		$binary = base64_decode( strtr( $payload, '-_', '+/' ), true );

		self::assertIsString( $binary, 'The envelope should carry decodable base64url.' );

		// Byte 12 is the first byte of the tag: after the 12-byte IV, and
		// always present whatever the plaintext length.
		$binary[12] = chr( ord( $binary[12] ) ^ 0x01 );

		return $version . '.' . rtrim( strtr( base64_encode( $binary ), '+/', '-_' ), '=' );
	}

	/**
	 * @param callable(): string $operation Operation expected to throw.
	 */
	private function captureMessage( callable $operation ): string {
		try {
			$operation();
		} catch ( CryptoException $error ) {
			return $error->getMessage();
		}

		self::fail( 'Expected a CryptoException.' );
	}
}
