<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit;

use PHPUnit\Framework\TestCase;
use PRWC\Tests\Architecture\DependencyChecker;

/**
 * The layering rules, asserted.
 *
 * This is the test that keeps the architecture from eroding. A plan in a
 * document describes intent; this describes what is true.
 *
 * @covers \PRWC\Tests\Architecture\DependencyChecker
 */
final class ArchitectureTest extends TestCase {

	public function test_layering_rules_hold(): void {
		$violations = ( new DependencyChecker() )->check( PRWC_TESTS_ROOT );

		$this->assertSame(
			[],
			$violations,
			"Architecture violations:\n  - " . implode( "\n  - ", $violations )
		);
	}

	/**
	 * The checker must actually be capable of failing.
	 *
	 * A guard that cannot fail is worse than no guard: it reports green while
	 * protecting nothing.
	 */
	public function test_checker_detects_a_planted_violation(): void {
		$sandbox = sys_get_temp_dir() . '/prwc-arch-' . bin2hex( random_bytes( 6 ) );

		mkdir( $sandbox . '/src/Domain', 0777, true );
		file_put_contents(
			$sandbox . '/src/Domain/Offender.php',
			"<?php\nnamespace PRWC\\Domain;\nfinal class Offender { public function x() { return get_option('a'); } }\n"
		);

		$violations = ( new DependencyChecker() )->check( $sandbox );

		unlink( $sandbox . '/src/Domain/Offender.php' );
		rmdir( $sandbox . '/src/Domain' );
		rmdir( $sandbox . '/src' );
		rmdir( $sandbox );

		$this->assertNotSame( [], $violations, 'DependencyChecker failed to flag a WordPress call in Domain.' );
		$this->assertStringContainsString( 'get_option', $violations[0] );
	}
}
