<?php
/**
 * Booking status log data access.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Database\Repositories;

use AmtekBooking\Database\Schema;
use AmtekBooking\Support\DateTime as DateTimeHelper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BookingStatusLogRepository {

	private function table(): string {
		return Schema::table_name( 'booking_status_log' );
	}

	public function log( int $booking_id, ?string $old_status, string $new_status, ?int $changed_by = null, ?string $note = null ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			$this->table(),
			array(
				'booking_id'     => $booking_id,
				'old_status'     => $old_status,
				'new_status'     => $new_status,
				'changed_by'     => $changed_by,
				'note'           => $note,
				'created_at_utc' => DateTimeHelper::now_utc(),
			),
			array( '%d', '%s', '%s', '%d', '%s', '%s' )
		);

		return (int) $wpdb->insert_id;
	}

	/**
	 * @return object[]
	 */
	public function get_for_booking( int $booking_id ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$results = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE booking_id = %d ORDER BY created_at_utc ASC',
				$this->table(),
				$booking_id
			)
		);

		return is_array( $results ) ? $results : array();
	}
}

