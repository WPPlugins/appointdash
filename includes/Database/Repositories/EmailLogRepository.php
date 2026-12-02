<?php
/**
 * Email log data access.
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

final class EmailLogRepository {

	private function table(): string {
		return Schema::table_name( 'email_log' );
	}

	public function log_sent( ?int $booking_id, string $template_key, string $recipient_email ): int {
		return $this->insert( $booking_id, $template_key, $recipient_email, 'sent', null );
	}

	public function log_failed( ?int $booking_id, string $template_key, string $recipient_email, string $error ): int {
		return $this->insert( $booking_id, $template_key, $recipient_email, 'failed', $error );
	}

	private function insert( ?int $booking_id, string $template_key, string $recipient_email, string $status, ?string $error ): int {
		global $wpdb;
		$now = DateTimeHelper::now_utc();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			$this->table(),
			array(
				'booking_id'       => $booking_id,
				'template_key'     => $template_key,
				'recipient_email'  => $recipient_email,
				'status'           => $status,
				'error_message'    => $error,
				'sent_at_utc'      => 'sent' === $status ? $now : null,
				'created_at_utc'   => $now,
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		return (int) $wpdb->insert_id;
	}

	public function was_sent( int $booking_id, string $template_key ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$found = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM %i WHERE booking_id = %d AND template_key = %s AND status = 'sent' LIMIT 1",
				$this->table(),
				$booking_id,
				$template_key
			)
		);

		return ! empty( $found );
	}

	/**
	 * Drop reminder (or other) log rows for a booking so a reschedule can send again.
	 */
	public function clear_for_booking( int $booking_id, string $template_key ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete(
			$this->table(),
			array(
				'booking_id'   => $booking_id,
				'template_key' => $template_key,
			),
			array( '%d', '%s' )
		);
	}
}

