<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use PRWC\Contracts\ConnectionDirectoryInterface;
use PRWC\Domain\TraceEntry;
use PRWC\Domain\TraceOutcome;
use PRWC\Persistence\ConnectionRepository;

/**
 * The two extension points the free plugin ships but does not itself use.
 *
 * Nothing in this plugin calls TraceEntry::forExtension() or type-hints
 * ConnectionDirectoryInterface. They exist so that an add-on which overrides a
 * routing decision can see the merchant's accounts and then say what it did --
 * and they are here rather than in the add-on because PRWC\Contracts freezes at
 * 1.0, and a seam that is missing then cannot be added without breaking every
 * add-on already written against it.
 *
 * An unused seam is exactly the kind of code a later cleanup deletes as dead.
 * This test is the note explaining why it must not be.
 *
 * @covers \PRWC\Domain\TraceEntry
 */
final class AddonSeamsTest extends TestCase {

	public function test_an_extension_entry_names_its_source(): void {
		$entry = TraceEntry::forExtension( 'Weighted Routing', TraceOutcome::Matched, 'sent to Account B (30%)' );

		self::assertSame( 'Weighted Routing', $entry->ruleLabel() );
		self::assertSame( 'sent to Account B (30%)', $entry->detail() );
		self::assertSame( TraceOutcome::Matched, $entry->outcome() );
	}

	/**
	 * An add-on's entry did not come from a rule, so it has no rule uuid. The
	 * simulator keys its rendering off the label, which is why the label is
	 * the part that must be populated.
	 */
	public function test_an_extension_entry_has_no_rule_uuid(): void {
		$entry = TraceEntry::forExtension( 'Weighted Routing', TraceOutcome::Matched );

		self::assertNull( $entry->ruleUuid() );
	}

	/**
	 * Called mid-checkout. A careless add-on passing an empty label is not a
	 * reason to throw, because the throw would land in the middle of someone's
	 * payment -- so it degrades to a usable label instead.
	 */
	public function test_a_blank_source_falls_back_rather_than_throwing(): void {
		$entry = TraceEntry::forExtension( '   ', TraceOutcome::NotMatched );

		self::assertSame( 'extension', $entry->ruleLabel() );
	}

	/**
	 * The trace is serialised into the simulator's REST response, so the array
	 * shape is as public as the methods are.
	 */
	public function test_an_extension_entry_serialises_like_any_other(): void {
		$entry = TraceEntry::forExtension( 'Weighted Routing', TraceOutcome::Matched, 'why' );

		self::assertSame(
			[
				'detail'     => 'why',
				'outcome'    => 'matched',
				'rule_label' => 'Weighted Routing',
				'rule_uuid'  => null,
			],
			$entry->toArray()
		);
	}

	public function test_the_repository_satisfies_the_public_directory_contract(): void {
		self::assertTrue(
			is_a( ConnectionRepository::class, ConnectionDirectoryInterface::class, true ),
			'Add-ons receive the repository typed as ConnectionDirectoryInterface.'
		);
	}

	/**
	 * The directory is handed to third-party code, and it is read-only on
	 * purpose: an add-on able to write here could point a payment at an account
	 * the merchant never approved. Adding a method to this interface would also
	 * break every add-on implementing it, per the rules in the Contracts
	 * README, so the surface is pinned rather than merely documented.
	 */
	public function test_the_directory_stays_read_only(): void {
		$methods = array_map(
			static fn ( $method ): string => $method->getName(),
			( new ReflectionClass( ConnectionDirectoryInterface::class ) )->getMethods()
		);

		sort( $methods );

		self::assertSame( [ 'all', 'findByUuid' ], $methods );
	}
}
