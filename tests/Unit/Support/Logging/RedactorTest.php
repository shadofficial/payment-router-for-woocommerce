<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit\Support\Logging;

use PHPUnit\Framework\TestCase;
use stdClass;
use PRWC\Support\Logging\Redactor;

/**
 * The redactor is the single enforcement point for "never log secrets or
 * personal data". These tests are the specification of that rule.
 *
 * @covers \PRWC\Support\Logging\Redactor
 */
final class RedactorTest extends TestCase {

	private Redactor $redactor;

	protected function setUp(): void {
		parent::setUp();
		$this->redactor = new Redactor();
	}

	/**
	 * @dataProvider sensitiveKeys
	 */
	public function test_sensitive_keys_are_redacted( string $key ): void {
		$result = $this->redactor->redact( [ $key => 'sensitive-value' ] );

		$this->assertSame( Redactor::PLACEHOLDER, $result[ $key ] );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function sensitiveKeys(): array {
		$keys = [
			'api_key',
			'secret_key',
			'webhook_secret',
			'Authorization',
			'password',
			'access_token',
			'signature',
			'client_secret',
			'private_key',
			'cvv',
			'cvc',
			'card_number',
			'email',
			'billing_address',
			'phone',
			'postcode',
			'ip',
			'pan',
			'auth',
		];

		return array_combine( $keys, array_map( static fn ( string $k ): array => [ $k ], $keys ) );
	}

	/**
	 * Over-redaction makes logs useless, which makes people turn them off.
	 *
	 * @dataProvider benignKeys
	 */
	public function test_benign_keys_survive( string $key ): void {
		$result = $this->redactor->redact( [ $key => 'keep-me' ] );

		$this->assertSame( 'keep-me', $result[ $key ] );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function benignKeys(): array {
		$keys = [
			'company',
			'panel',
			'private',
			'zipped',
			'order_id',
			'currency',
			'country',
			'amount',
			'connection_id',
			'rule_id',
			'status',
			'provider',
			'correlation_id',
		];

		return array_combine( $keys, array_map( static fn ( string $k ): array => [ $k ], $keys ) );
	}

	/**
	 * A secret under an innocuous key is still a secret.
	 *
	 * @dataProvider sensitiveValues
	 */
	public function test_sensitive_values_are_redacted_regardless_of_key( string $value ): void {
		$result = $this->redactor->redact( [ 'note' => "prefix {$value} suffix" ] );

		$this->assertStringNotContainsString( substr( $value, 0, 12 ), (string) $result['note'] );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function sensitiveValues(): array {
		return [
			'stripe secret key'      => [ 'sk_live_51AbcDEFghiJKLmnoPQRstu' ],
			'stripe test key'        => [ 'sk_test_51AbcDEFghiJKLmnoPQRstu' ],
			'stripe restricted key'  => [ 'rk_live_51AbcDEFghiJKLmnoPQRstu' ],
			'webhook signing secret' => [ 'whsec_AbcDEFghiJKLmnoPQRstuVWX' ],
			'bearer token'           => [ 'Bearer abcdefghijklmnop1234' ],
			'jwt'                    => [ 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.abcdef' ],
		];
	}

	public function test_card_numbers_are_masked(): void {
		$result = $this->redactor->redact( [ 'note' => 'card 4242424242424242 declined' ] );

		$this->assertStringContainsString( Redactor::PLACEHOLDER, (string) $result['note'] );
		$this->assertStringNotContainsString( '4242424242424242', (string) $result['note'] );
	}

	public function test_long_non_card_numbers_survive(): void {
		// A Luhn check gates masking, so order references and timestamps are
		// not shredded. Without it, ordinary logs become unreadable.
		$result = $this->redactor->redact( [ 'note' => 'order 1234567890123456 ref' ] );

		$this->assertStringContainsString( '1234567890123456', (string) $result['note'] );
	}

	public function test_integers_are_untouched(): void {
		$result = $this->redactor->redact(
			[
				'amount_minor' => 499900,
				'order_id'     => 4821,
			]
		);

		$this->assertSame( 499900, $result['amount_minor'] );
		$this->assertSame( 4821, $result['order_id'] );
	}

	public function test_nested_structures_are_walked(): void {
		$result = $this->redactor->redact(
			[
				'connection' => [
					'label'       => 'Stripe India',
					'credentials' => [ 'secret_key' => 'sk_live_x' ],
				],
			]
		);

		$this->assertSame( Redactor::PLACEHOLDER, $result['connection']['credentials'] );
		$this->assertSame( 'Stripe India', $result['connection']['label'] );
	}

	public function test_objects_are_never_serialised(): void {
		// An unknown object may hold credentials in a private property.
		$result = $this->redactor->redact( [ 'payload' => new stdClass() ] );

		$this->assertSame( '[object stdClass]', $result['payload'] );
	}

	public function test_deep_nesting_is_truncated(): void {
		$deep = 'leaf';

		for ( $i = 0; $i < 12; $i++ ) {
			$deep = [ 'n' => $deep ];
		}

		$this->assertStringContainsString(
			'max depth',
			print_r( $this->redactor->redact( [ 'root' => $deep ] ), true )
		);
	}

	public function test_scalars_pass_through(): void {
		$result = $this->redactor->redact(
			[
				'nothing' => null,
				'flag'    => true,
				'ratio'   => 1.5,
			]
		);

		$this->assertNull( $result['nothing'] );
		$this->assertTrue( $result['flag'] );
		$this->assertSame( 1.5, $result['ratio'] );
	}

	public function test_key_matching_is_case_insensitive(): void {
		$result = $this->redactor->redact(
			[
				'API_KEY' => 'x',
				'Secret'  => 'y',
			]
		);

		$this->assertSame( Redactor::PLACEHOLDER, $result['API_KEY'] );
		$this->assertSame( Redactor::PLACEHOLDER, $result['Secret'] );
	}
}
