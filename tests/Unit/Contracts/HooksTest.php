<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit\Contracts;

use PHPUnit\Framework\TestCase;
use PRWC\Contracts\Hooks;
use ReflectionClass;

/**
 * Every hook name this plugin fires is prefixed, and stays prefixed.
 *
 * This test exists because PHPCS cannot do its job here.
 * WordPress.NamingConventions.PrefixAllGlobals checks hook names, but only
 * when the name is a literal string at the call site. Every call in this
 * plugin passes a Hooks:: constant instead, which the sniff cannot resolve, so
 * it reports DynamicHooknameFound and checks nothing. Those call sites carry a
 * phpcs:ignore pointing back here.
 *
 * Passing constants is the right call — a typo in an add-on becomes a fatal
 * "undefined constant" instead of a filter that silently never runs — but it
 * costs the sniff's coverage, and an ignore that hands back coverage without
 * replacing it is just a blind spot with a comment on it. So the check moves
 * here, where it can actually read the values.
 *
 * Reflection rather than a hand-written list: a list would have to be updated
 * by the same person who just added the hook, which is exactly when it would
 * be forgotten.
 *
 * @covers \PRWC\Contracts\Hooks
 */
final class HooksTest extends TestCase {

	private const PREFIX = 'prwc_';

	/**
	 * @return array<string, array{string, mixed}>
	 */
	public static function hookProvider(): array {
		$cases = [];

		foreach ( ( new ReflectionClass( Hooks::class ) )->getConstants() as $name => $value ) {
			$cases[ $name ] = [ $name, $value ];
		}

		return $cases;
	}

	/**
	 * @dataProvider hookProvider
	 */
	public function test_hook_name_is_a_prefixed_string( string $name, mixed $value ): void {
		$this->assertIsString( $value, "Hooks::{$name} must be a string." );

		$this->assertStringStartsWith(
			self::PREFIX,
			$value,
			"Hooks::{$name} is '{$value}', which does not start with '" . self::PREFIX . "'. "
				. 'Hook names are global: an unprefixed one can collide with another plugin.'
		);

		$this->assertSame(
			strtolower( $value ),
			$value,
			"Hooks::{$name} must be lowercase; WordPress hook names are case-sensitive."
		);
	}

	/**
	 * The class must actually expose hooks, or the test above proves nothing.
	 *
	 * Without this, deleting every constant would leave a green suite: the data
	 * provider would yield no cases and PHPUnit would report success.
	 */
	public function test_every_hook_is_covered(): void {
		$this->assertNotEmpty( self::hookProvider(), 'Hooks exposes no constants.' );
	}

	/**
	 * No two hooks may share a name.
	 *
	 * A duplicate means one extension point silently fires the other's
	 * callbacks, which is the kind of thing that is only noticed in production.
	 */
	public function test_hook_names_are_unique(): void {
		$values = array_values( ( new ReflectionClass( Hooks::class ) )->getConstants() );

		$this->assertSame(
			array_values( array_unique( $values ) ),
			$values,
			'Two hook constants share the same name.'
		);
	}
}
