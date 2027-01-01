<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit\Admin;

use PHPUnit\Framework\TestCase;
use PRWC\Admin\ReviewPrompt;

/**
 * When the review request is shown.
 *
 * It must never appear before the plugin has taken a live payment, must
 * respect an admin's answer, and must treat anything unexpected in storage
 * as answered rather than ask again.
 *
 * @covers \PRWC\Admin\ReviewPrompt
 */
final class ReviewPromptTest extends TestCase {

	private const DAY = 86400;
	private const NOW = 1_800_000_000;

	public function test_not_shown_before_a_live_payment(): void {
		$this->assertFalse( ReviewPrompt::due( null, [], self::NOW ) );
	}

	public function test_not_shown_in_the_first_days_after_it(): void {
		$this->assertFalse( ReviewPrompt::due( self::NOW - 2 * self::DAY, [], self::NOW ) );
	}

	public function test_shown_once_it_has_settled(): void {
		$this->assertTrue( ReviewPrompt::due( self::NOW - 3 * self::DAY, [], self::NOW ) );
	}

	public function test_reviewed_ends_it(): void {
		$this->assertFalse( ReviewPrompt::due( self::NOW - 90 * self::DAY, [ 'answer' => 'reviewed' ], self::NOW ) );
	}

	public function test_never_ends_it(): void {
		$this->assertFalse( ReviewPrompt::due( self::NOW - 90 * self::DAY, [ 'answer' => 'never' ], self::NOW ) );
	}

	public function test_later_pauses_it(): void {
		$state = [
			'answer' => 'later',
			'until'  => self::NOW + self::DAY,
		];

		$this->assertFalse( ReviewPrompt::due( self::NOW - 90 * self::DAY, $state, self::NOW ) );
	}

	public function test_later_asks_again_when_the_pause_ends(): void {
		$state = [
			'answer' => 'later',
			'until'  => self::NOW,
		];

		$this->assertTrue( ReviewPrompt::due( self::NOW - 90 * self::DAY, $state, self::NOW ) );
	}

	public function test_a_later_without_a_date_does_not_ask(): void {
		$this->assertFalse( ReviewPrompt::due( self::NOW - 90 * self::DAY, [ 'answer' => 'later' ], self::NOW ) );
	}

	public function test_an_unknown_stored_answer_counts_as_answered(): void {
		$this->assertFalse( ReviewPrompt::due( self::NOW - 90 * self::DAY, [ 'answer' => 'something' ], self::NOW ) );
	}
}
