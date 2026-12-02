<?php
/**
 * Multi-channel notification log (Milestone 07, Phase 7.3).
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

final class NotificationLogRepository {

	public const STATUS_SENT    = 'sent';
	public const STATUS_FAILED  = 'failed';
	public const STATUS_SKIPPED = 'skipped';

	private function table(): string {
		return Schema::table_name( 'notification_log' );
	}

	public function log_sent( ?int $booking_id, string $channel, string $template_key, string $recipient, string $provider_message_id = '' ): int {
		return $this->insert( $booking_id, $channel, $template_key, $recipient, self::STATUS_SENT, null, $provider_message_id );
	}

	public function log_failed( ?int $booking_id, string $channel, string $template_key, string $recipient, string $error ): int {
		return $this->insert( $booking_id, $channel, $template_key, $recipient, self::STATUS_FAILED, $error, '' );
	}

	/**
	 * A message the plugin deliberately did not send — channel off, template disabled,
	 * no phone number on file, or a template that is not ready to send. Logged rather
	 * than dropped so an admin asking "why didn't this go out?" gets an answer.
	 */
	public function log_skipped( ?int $booking_id, string $channel, string $template_key, string $recipient, string $reason ): int {
		return $this->insert( $booking_id, $channel, $template_key, $recipient, self::STATUS_SKIPPED, $reason, '' );
	}

	private function insert( ?int $booking_id, string $channel, string $template_key, string $recipient, string $status, ?string $error, string $provider_message_id ): int {
		global $wpdb;

		$now = DateTimeHelper::now_utc();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			$this->table(),
			array(
				'booking_id'          => $booking_id,
				'channel'             => $channel,
				'template_key'        => $template_key,
				'recipient'           => $recipient,
				'status'              => $status,
				'error_message'       => $error,
				'provider_message_id' => '' !== $provider_message_id ? $provider_message_id : null,
				'sent_at_utc'         => self::STATUS_SENT === $status ? $now : null,
				'created_at_utc'      => $now,
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		return (int) $wpdb->insert_id;
	}

	/**
	 * Synthetic channel used as the reminder idempotency marker (Phase 7.3).
	 *
	 * Cron writes one `sent` row here after it has attempted a reminder, whether or
	 * not a message actually delivered. That stops hourly re-fires when
	 * every customer channel is off or skipped, without relying on email_log alone.
	 */
	public const CHANNEL_REMINDER = 'reminder';

	/**
	 * Whether this booking already had this message delivered on this channel — the
	 * duplicate-reminder guard.
	 */
	public function was_sent( int $booking_id, string $channel, string $template_key ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$found = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE booking_id = %d AND channel = %s AND template_key = %s AND status = %s LIMIT 1',
				$this->table(),
				$booking_id,
				$channel,
				$template_key,
				self::STATUS_SENT
			)
		);

		return ! empty( $found );
	}

	/**
	 * Whether a reminder window for this booking has already been processed.
	 */
	public function reminder_was_processed( int $booking_id, string $template_key = 'appointment_reminder' ): bool {
		return $this->was_sent( $booking_id, self::CHANNEL_REMINDER, $template_key );
	}

	/**
	 * Record that Cron has handled the reminder window for this booking.
	 */
	public function mark_reminder_processed( int $booking_id, string $template_key = 'appointment_reminder' ): void {
		if ( $booking_id <= 0 || $this->reminder_was_processed( $booking_id, $template_key ) ) {
			return;
		}

		$this->log_sent( $booking_id, self::CHANNEL_REMINDER, $template_key, '', '' );
	}

	/**
	 * Log rows for one booking, newest first.
	 *
	 * @return object[]
	 */
	public function for_booking( int $booking_id ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE booking_id = %d ORDER BY id DESC',
				$this->table(),
				$booking_id
			)
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Recent log rows across every booking, for the admin log screen.
	 *
	 * @return object[]
	 */
	public function recent( int $limit = 50, string $channel = '' ): array {
		global $wpdb;

		$limit = max( 1, min( 500, $limit ) );

		if ( '' !== $channel ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE channel = %s ORDER BY id DESC LIMIT %d',
					$this->table(),
					$channel,
					$limit
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i ORDER BY id DESC LIMIT %d',
					$this->table(),
					$limit
				)
			);
		}

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Drop the pending-reminder marker for a booking so a reschedule can legitimately
	 * send a fresh reminder for the new time. Phase 7.3 calls this on reschedule.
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

