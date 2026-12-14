<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit\Support;

use PHPUnit\Framework\TestCase;
use stdClass;
use PRWC\Support\Container;
use PRWC\Support\Exception\ServiceNotFoundException;

/**
 * @covers \PRWC\Support\Container
 */
final class ContainerTest extends TestCase {

	public function test_resolves_a_registered_factory(): void {
		$container = new Container();
		$container->set( 'thing', static fn (): string => 'value' );

		$this->assertSame( 'value', $container->get( 'thing' ) );
	}

	public function test_resolves_once_and_caches(): void {
		$container = new Container();
		$calls     = 0;

		$container->set(
			'thing',
			static function () use ( &$calls ): stdClass {
				++$calls;
				return new stdClass();
			}
		);

		$first  = $container->get( 'thing' );
		$second = $container->get( 'thing' );

		$this->assertSame( $first, $second, 'Services must be singletons within a request.' );
		$this->assertSame( 1, $calls, 'Factory must run exactly once.' );
	}

	public function test_factory_receives_the_container(): void {
		$container = new Container();
		$container->set( 'inner', static fn (): string => 'resolved' );
		$container->set( 'outer', static fn ( Container $c ): string => 'got:' . $c->get( 'inner' ) );

		$this->assertSame( 'got:resolved', $container->get( 'outer' ) );
	}

	public function test_re_registering_replaces_and_invalidates(): void {
		$container = new Container();
		$container->set( 'thing', static fn (): string => 'first' );
		$this->assertSame( 'first', $container->get( 'thing' ) );

		$container->set( 'thing', static fn (): string => 'second' );

		$this->assertSame(
			'second',
			$container->get( 'thing' ),
			'Re-registering must discard the cached instance, or tests cannot substitute services.'
		);
	}

	public function test_instance_registration(): void {
		$container = new Container();
		$object    = new stdClass();
		$container->instance( 'thing', $object );

		$this->assertSame( $object, $container->get( 'thing' ) );
		$this->assertTrue( $container->has( 'thing' ) );
	}

	public function test_has_reports_accurately(): void {
		$container = new Container();

		$this->assertFalse( $container->has( 'absent' ) );

		$container->set( 'present', static fn (): int => 1 );

		$this->assertTrue( $container->has( 'present' ) );
	}

	public function test_unknown_service_throws(): void {
		$this->expectException( ServiceNotFoundException::class );
		$this->expectExceptionMessage( 'No service registered for "nope".' );

		( new Container() )->get( 'nope' );
	}

	public function test_circular_definition_throws_rather_than_recursing(): void {
		$container = new Container();
		$container->set( 'a', static fn ( Container $c ): mixed => $c->get( 'b' ) );
		$container->set( 'b', static fn ( Container $c ): mixed => $c->get( 'a' ) );

		$this->expectException( ServiceNotFoundException::class );
		$this->expectExceptionMessageMatches( '/Circular service definition/' );

		$container->get( 'a' );
	}

	public function test_failed_resolution_does_not_leave_the_container_locked(): void {
		$container = new Container();
		$container->set(
			'boom',
			static function (): never {
				throw new \RuntimeException( 'kaboom' );
			}
		);

		try {
			$container->get( 'boom' );
		} catch ( \RuntimeException $e ) {
			unset( $e );
		}

		// A second attempt must report the original failure, not a bogus
		// "circular definition" left over from the first.
		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessage( 'kaboom' );

		$container->get( 'boom' );
	}

	public function test_typed_returns_the_instance(): void {
		$container = new Container();
		$container->set( stdClass::class, static fn (): stdClass => new stdClass() );

		$this->assertInstanceOf( stdClass::class, $container->typed( stdClass::class ) );
	}

	public function test_typed_rejects_a_mismatched_service(): void {
		$container = new Container();
		$container->set( stdClass::class, static fn (): string => 'not an object' );

		$this->expectException( ServiceNotFoundException::class );
		$this->expectExceptionMessageMatches( '/is not an instance of it/' );

		$container->typed( stdClass::class );
	}
}
