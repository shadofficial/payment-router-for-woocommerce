<?php
declare( strict_types=1 );

namespace PRWC\Admin;

use WC_Order;
use PRWC\Contracts\Hooks;
use PRWC\Platform\WordPress\Checkout\PaymentCoordinator;

/**
 * The request for a WordPress.org review on the home screen.
 *
 * @internal
 *
 * Asked only once the plugin has proved itself: a few days after the first
 * live payment it routed. A test payment proves nothing to the merchant, so
 * it does not count. Each admin answers for themselves; "reviewed" and
 * "never" end it for that admin, and "later" pauses it.
 */
final class ReviewPrompt {

	public const REVIEW_URL = 'https://wordpress.org/support/plugin/payment-router-for-woocommerce/reviews/#new-post';

	/**
	 * When the first live routed payment was taken, as a Unix time.
	 */
	public const OPTION_FIRST_LIVE = 'prwc_first_live_payment_at';

	/**
	 * Each admin's answer, in their user meta.
	 */
	public const USER_META = 'prwc_review_prompt';

	public const ANSWER_REVIEWED = 'reviewed';
	public const ANSWER_LATER    = 'later';
	public const ANSWER_NEVER    = 'never';

	/**
	 * @var list<string>
	 */
	public const ANSWERS = [ self::ANSWER_REVIEWED, self::ANSWER_LATER, self::ANSWER_NEVER ];

	private const DAY = 86400;

	/**
	 * Days between the first live payment and the first ask.
	 */
	private const SETTLE_DAYS = 3;

	/**
	 * Days "later" pauses it for.
	 */
	private const LATER_DAYS = 30;

	public function register(): void {
		add_action( Hooks::PAYMENT_COMPLETED, [ $this, 'recordPayment' ], 10, 1 );
	}

	/**
	 * Note the first live payment. Idempotent, as the hook may repeat.
	 *
	 * @internal Public only because it is a hook callback.
	 *
	 * @param mixed $order The paid order.
	 */
	public function recordPayment( mixed $order ): void {
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		if ( 'live' !== (string) $order->get_meta( PaymentCoordinator::META_MODE ) ) {
			return;
		}

		if ( false !== get_option( self::OPTION_FIRST_LIVE ) ) {
			return;
		}

		add_option( self::OPTION_FIRST_LIVE, time(), '', false );
	}

	public function shouldShow( int $userId ): bool {
		if ( $userId <= 0 ) {
			return false;
		}

		$first = get_option( self::OPTION_FIRST_LIVE );
		$state = get_user_meta( $userId, self::USER_META, true );

		return self::due(
			is_numeric( $first ) ? (int) $first : null,
			is_array( $state ) ? $state : [],
			time()
		);
	}

	/**
	 * Store an admin's answer.
	 *
	 * @param int    $userId The admin answering.
	 * @param string $answer One of self::ANSWERS.
	 *
	 * @return bool Whether the answer is stored.
	 */
	public function answer( int $userId, string $answer ): bool {
		if ( $userId <= 0 || ! in_array( $answer, self::ANSWERS, true ) ) {
			return false;
		}

		$state = self::ANSWER_LATER === $answer
			? [
				'answer' => $answer,
				'until'  => time() + self::LATER_DAYS * self::DAY,
			]
			: [ 'answer' => $answer ];

		update_user_meta( $userId, self::USER_META, $state );

		// update_user_meta() also returns false when the value was already
		// stored, so read it back rather than trusting its result.
		return get_user_meta( $userId, self::USER_META, true ) === $state;
	}

	/**
	 * Whether to ask now.
	 *
	 * @param int|null             $firstLiveAt When the first live payment was taken, or null.
	 * @param array<string, mixed> $state       The admin's stored answer.
	 * @param int                  $now         The current Unix time.
	 */
	public static function due( ?int $firstLiveAt, array $state, int $now ): bool {
		if ( null === $firstLiveAt || $now - $firstLiveAt < self::SETTLE_DAYS * self::DAY ) {
			return false;
		}

		$answer = $state['answer'] ?? null;

		if ( self::ANSWER_LATER === $answer ) {
			$until = $state['until'] ?? null;

			return is_int( $until ) && $now >= $until;
		}

		// Any other stored answer, known or not, means the admin has answered.
		return null === $answer;
	}
}
