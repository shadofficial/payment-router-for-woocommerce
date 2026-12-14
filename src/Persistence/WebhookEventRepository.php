<?php
declare( strict_types=1 );

namespace PRWC\Persistence;

use PRWC\Domain\WebhookEvent;
use PRWC\Support\Clock\ClockInterface;

/**
 * Records which webhook deliveries have already been handled.
 *
 * @internal
 */
final class WebhookEventRepository {

	public function __construct(
		private readonly ClockInterface $clock
	) {}

	/**
	 * Claim an event for processing.
	 *
	 * Returns true exactly once per (connection, event id), even when two
	 * deliveries arrive at the same moment on different PHP workers. The
	 * guarantee comes from the UNIQUE index rejecting the second INSERT, not
	 * from a read followed by a write -- which is why this is an insert
	 * attempt rather than an exists() check.
	 *
	 * The caller processes the event only if this returned true.
	 */
	public function claim( string $connectionUuid, WebhookEvent $event ): bool {
		global $wpdb;

		// $wpdb->insert() emits a database error for the duplicate-key
		// rejection, which is the expected path here rather than a fault.
		$previous           = $wpdb->suppress_errors( true );
		$previousShowErrors = $wpdb->hide_errors();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table, deduplication by unique index.
		$inserted = $wpdb->insert(
			TableNames::prefixed( TableNames::WEBHOOK_EVENTS ),
			[
				'connection_uuid'   => $connectionUuid,
				'event_id'          => $event->id(),
				'event_type'        => $event->type()->value,
				'payment_reference' => $event->paymentReference(),
				'received_at'       => gmdate( 'Y-m-d H:i:s', $this->clock->timestamp() ),
			]
		);

		$wpdb->suppress_errors( $previous );
		unset( $previousShowErrors );

		return false !== $inserted && $inserted > 0;
	}

	/**
	 * Whether a delivery has already been seen.
	 *
	 * For reporting and tests. Not used as a guard -- see claim() for why a
	 * check-then-act has a window that a unique index does not.
	 */
	public function seen( string $connectionUuid, string $eventId ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table, no cache to invalidate.
		$found = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE connection_uuid = %s AND event_id = %s',
				TableNames::prefixed( TableNames::WEBHOOK_EVENTS ),
				$connectionUuid,
				$eventId
			)
		);

		return null !== $found;
	}

	/**
	 * Remove deliveries older than the given number of days.
	 *
	 * The table only exists to deduplicate, and a provider does not retry a
	 * delivery for weeks. Keeping every event forever turns a guard into an
	 * unbounded log.
	 *
	 * @return int Rows removed.
	 */
	public function purgeOlderThan( int $days ): int {
		global $wpdb;

		$cutoff = gmdate( 'Y-m-d H:i:s', $this->clock->timestamp() - ( $days * DAY_IN_SECONDS ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- maintenance, nothing to cache.
		$deleted = $wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE received_at < %s',
				TableNames::prefixed( TableNames::WEBHOOK_EVENTS ),
				$cutoff
			)
		);

		return is_int( $deleted ) ? $deleted : 0;
	}
}
