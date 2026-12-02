<?php
/**
 * Booking data access.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Database\Repositories;

use AmtekBooking\Database\Repository;
use AmtekBooking\Database\Schema;
use AmtekBooking\Database\Sql;
use AmtekBooking\Support\DateTime as DateTimeHelper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BookingRepository extends Repository {

	protected function table(): string {
		return Schema::table_name( 'bookings' );
	}

	/**
	 * @param array<string,mixed> $data Booking fields.
	 */
	public function create( array $data ): int {
		$now = $this->now_utc();
		return $this->insert(
			array(
				'public_uuid'           => (string) $data['public_uuid'],
				'location_id'           => $data['location_id'] ?? null,
				'service_id'            => (int) $data['service_id'],
				'staff_id'              => (int) $data['staff_id'],
				'customer_id'           => (int) $data['customer_id'],
				'status'                => (string) ( $data['status'] ?? 'pending' ),
				'starts_at_utc'         => (string) $data['starts_at_utc'],
				'ends_at_utc'           => (string) $data['ends_at_utc'],
				'customer_timezone'     => $data['customer_timezone'] ?? null,
				'staff_timezone'        => $data['staff_timezone'] ?? null,
				'duration_minutes'      => (int) $data['duration_minutes'],
				'buffer_before_minutes' => (int) ( $data['buffer_before_minutes'] ?? 0 ),
				'buffer_after_minutes'  => (int) ( $data['buffer_after_minutes'] ?? 0 ),
				'price_amount'          => $data['price_amount'] ?? null,
				'price_currency'        => (string) ( $data['price_currency'] ?? 'USD' ),
				'payment_status'        => (string) ( $data['payment_status'] ?? 'unpaid' ),
				'payment_method'        => $data['payment_method'] ?? null,
				'payment_reference'     => $data['payment_reference'] ?? null,
				'seats'                 => max( 1, (int) ( $data['seats'] ?? 1 ) ),
				'customer_note'         => $data['customer_note'] ?? null,
				'admin_note'            => $data['admin_note'] ?? null,
				'approved_at_utc'       => $data['approved_at_utc'] ?? null,
				'approved_by'           => $data['approved_by'] ?? null,
				'created_by'            => $data['created_by'] ?? null,
				'created_at_utc'        => $now,
				'updated_at_utc'        => $now,
			),
			array(
				'%s',
				'%d',
				'%d',
				'%d',
				'%d',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
				'%d',
				'%d',
				'%d',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
				'%d',
				'%s',
				'%s',
				'%s',
				'%d',
				'%d',
				'%s',
				'%s',
			)
		);
	}

	/**
	 * @return object|null
	 */
	public function find_by_uuid( string $uuid ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE public_uuid = %s',
				$this->table(),
				$uuid
			)
		);
	}


	/**
	 * @param array<string,mixed> $filters
	 * @return array{0:string[],1:array<int,mixed>}
	 */
	/**
	 * Clause templates plus their bound values.
	 *
	 * $args is seeded with the table, because every caller's $sql opens with
	 * `FROM %i` — so callers pass this straight to prepare() and must not add
	 * the table again.
	 *
	 * @param array<string,mixed> $filters Filter set.
	 * @return array{0:string[],1:array<int,mixed>}
	 */
	private function build_filter_where( array $filters ): array {
		$where = array();
		$args  = array( $this->table() );

		if ( ! empty( $filters['staff_id'] ) ) {
			$where[] = 'staff_id = %d';
			$args[]  = (int) $filters['staff_id'];
		}

		if ( ! empty( $filters['service_id'] ) ) {
			$where[] = 'service_id = %d';
			$args[]  = (int) $filters['service_id'];
		}

		if ( ! empty( $filters['location_id'] ) ) {
			$where[] = 'location_id = %d';
			$args[]  = (int) $filters['location_id'];
		}

		if ( ! empty( $filters['customer_id'] ) ) {
			$where[] = 'customer_id = %d';
			$args[]  = (int) $filters['customer_id'];
		}

		if ( ! empty( $filters['status'] ) ) {
			if ( 'on_schedule' === (string) $filters['status'] ) {
				$where[] = "status IN ('pending', 'confirmed')";
			} else {
				$where[] = 'status = %s';
				$args[]  = (string) $filters['status'];
			}
		} elseif ( ! empty( $filters['statuses'] ) && is_array( $filters['statuses'] ) ) {
			$statuses = array_values( array_filter( array_map( 'strval', $filters['statuses'] ) ) );
			if ( $statuses ) {
				$placeholders = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );
				$where[]      = "status IN ({$placeholders})";
				foreach ( $statuses as $status ) {
					$args[] = $status;
				}
			}
		} else {
			if ( ! empty( $filters['exclude_archived'] ) ) {
				$where[] = "status != 'archived'";
			}
			if ( ! empty( $filters['exclude_cancelled'] ) ) {
				$where[] = "status != 'cancelled'";
			}
			if ( ! empty( $filters['exclude_rejected'] ) ) {
				$where[] = "status != 'rejected'";
			}
		}

		if ( ! empty( $filters['reschedule_requested'] ) ) {
			$where[] = 'reschedule_requested_at_utc IS NOT NULL';
		}

		$now_utc = DateTimeHelper::now_utc();
		if ( ! empty( $filters['upcoming_only'] ) ) {
			// Still in progress or not yet started.
			$where[] = 'ends_at_utc >= %s';
			$args[]  = $now_utc;
		} elseif ( ! empty( $filters['past_only'] ) ) {
			$where[] = 'ends_at_utc < %s';
			$args[]  = $now_utc;
		}

		if ( ! empty( $filters['date_from'] ) ) {
			$where[] = 'starts_at_utc >= %s';
			$args[]  = DateTimeHelper::local_to_utc( $filters['date_from'] . ' 00:00:00', (string) ( $filters['timezone'] ?? 'UTC' ) );
		}

		if ( ! empty( $filters['date_to'] ) ) {
			$where[] = 'starts_at_utc <= %s';
			$args[]  = DateTimeHelper::local_to_utc( $filters['date_to'] . ' 23:59:59', (string) ( $filters['timezone'] ?? 'UTC' ) );
		}

		return array( $where, $args );
	}

	/**
	 * @param array<string,mixed> $filters
	 */
	public function count_filtered( array $filters ): int {
		global $wpdb;

		list( $where, $args ) = $this->build_filter_where( $filters );

		$sql = 'SELECT COUNT(*) FROM %i';
		if ( ! empty( $where ) ) {
			$sql .= ' WHERE ' . Sql::and_where( $where );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- $sql is assembled from the fixed clause templates above and prepared on the next line.
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, ...$args ) );
	}

	/**
	 * @param array<string,mixed> $filters
	 * @return object[]
	 */
	public function search_and_filter( array $filters ): array {
		global $wpdb;

		list( $where, $args ) = $this->build_filter_where( $filters );

		$sql = 'SELECT * FROM %i';
		if ( ! empty( $where ) ) {
			$sql .= ' WHERE ' . Sql::and_where( $where );
		}

		$order = ( ! empty( $filters['order'] ) && 'desc' === strtolower( (string) $filters['order'] ) ) ? 'DESC' : 'ASC';
		$sql  .= " ORDER BY starts_at_utc {$order}";

		$per_page = isset( $filters['per_page'] ) ? max( 0, (int) $filters['per_page'] ) : 0;
		$page     = isset( $filters['page'] ) ? max( 1, (int) $filters['page'] ) : 1;
		if ( $per_page > 0 ) {
			$offset = ( $page - 1 ) * $per_page;
			$sql   .= ' LIMIT %d OFFSET %d';
			$args[] = $per_page;
			$args[] = $offset;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- $sql is assembled from the fixed clause templates above and prepared on the next line.
		$results = $wpdb->get_results( $wpdb->prepare( $sql, ...$args ) );

		return is_array( $results ) ? $results : array();
	}

	/**
	 * Active bookings for a staff member in a UTC range.
	 *
	 * @return object[]
	 */
	public function get_active_for_staff_in_range( int $staff_id, string $starts_at_utc, string $ends_at_utc ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i
				WHERE staff_id = %d
				AND status IN ('pending', 'confirmed')
				AND starts_at_utc < %s
				AND ends_at_utc > %s
				ORDER BY starts_at_utc ASC",
				$this->table(),
				$staff_id,
				$ends_at_utc,
				$starts_at_utc
			)
		);

		return is_array( $results ) ? $results : array();
	}

	/**
	 * Attendee roster for one group slot: every active booking sharing the exact
	 * service / staff / start / end, oldest first.
	 *
	 * @return object[]
	 */
	public function get_group_slot_bookings( int $service_id, int $staff_id, string $starts_at_utc, string $ends_at_utc ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i
				WHERE service_id = %d
				AND staff_id = %d
				AND starts_at_utc = %s
				AND ends_at_utc = %s
				AND status IN ('pending', 'confirmed')
				ORDER BY created_at_utc ASC, id ASC",
				$this->table(),
				$service_id,
				$staff_id,
				$starts_at_utc,
				$ends_at_utc
			)
		);

		return is_array( $results ) ? $results : array();
	}

	/**
	 * Places this customer already holds in the given group slot.
	 */
	public function customer_group_slot_seats( int $customer_id, int $service_id, int $staff_id, string $starts_at_utc, string $ends_at_utc, int $exclude_booking_id = 0 ): int {
		global $wpdb;

		$sql  = "SELECT COALESCE(SUM(seats), 0) FROM %i
			WHERE customer_id = %d
			AND service_id = %d
			AND staff_id = %d
			AND starts_at_utc = %s
			AND ends_at_utc = %s
			AND status IN ('pending', 'confirmed')";
		$args = array( $this->table(), $customer_id, $service_id, $staff_id, $starts_at_utc, $ends_at_utc );

		if ( $exclude_booking_id > 0 ) {
			$sql   .= ' AND id != %d';
			$args[] = $exclude_booking_id;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom plugin table; $sql uses only %i/%d/%s placeholders and every value is bound in $args.
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, ...$args ) );
	}

	/**
	 * Whether a staff slot conflicts with existing bookings (including buffers).
	 */
	public function has_conflict(
		int $staff_id,
		string $starts_at_utc,
		string $ends_at_utc,
		int $buffer_before,
		int $buffer_after,
		int $exclude_booking_id = 0
	): bool {
		global $wpdb;

		$blocked_start = DateTimeHelper::modify_utc( $starts_at_utc, -$buffer_before );
		$blocked_end   = DateTimeHelper::modify_utc( $ends_at_utc, $buffer_after );

		$sql  = "SELECT id FROM %i
			WHERE staff_id = %d
			AND status IN ('pending', 'confirmed')
			AND DATE_SUB(starts_at_utc, INTERVAL buffer_before_minutes MINUTE) < %s
			AND DATE_ADD(ends_at_utc, INTERVAL buffer_after_minutes MINUTE) > %s";
		$args = array( $this->table(), $staff_id, $blocked_end, $blocked_start );

		if ( $exclude_booking_id > 0 ) {
			$sql   .= ' AND id != %d';
			$args[] = $exclude_booking_id;
		}

		$sql .= ' LIMIT 1';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom plugin table; $sql uses only %i/%d/%s placeholders and every value is bound in $args.
		$found = $wpdb->get_var( $wpdb->prepare( $sql, ...$args ) );

		return ! empty( $found );
	}

	/**
	 * @param array<string,mixed> $data Fields to update.
	 */
	public function update_booking( int $id, array $data ): bool {
		$data['updated_at_utc'] = $this->now_utc();
		$format                 = array();

		$allowed = array(
			'status'                    => '%s',
			'starts_at_utc'             => '%s',
			'ends_at_utc'               => '%s',
			'location_id'               => '%d',
			'service_id'                => '%d',
			'staff_id'                  => '%d',
			'customer_id'               => '%d',
			'customer_note'             => '%s',
			'admin_note'                => '%s',
			'cancellation_reason'       => '%s',
			'reschedule_requested_at_utc' => '%s',
			'proposed_starts_at_utc'      => '%s',
			'proposed_ends_at_utc'        => '%s',
			'cancelled_at_utc'          => '%s',
			'cancelled_by'              => '%d',
			'approved_at_utc'           => '%s',
			'approved_by'               => '%d',
			'payment_status'            => '%s',
			'payment_method'            => '%s',
			'payment_reference'         => '%s',
			'seats'                     => '%d',
			'duration_minutes'          => '%d',
			'updated_at_utc'            => '%s',
		);

		$update = array();
		foreach ( $allowed as $key => $fmt ) {
			if ( array_key_exists( $key, $data ) ) {
				$update[ $key ] = $data[ $key ];
				$format[]       = $fmt;
			}
		}

		if ( empty( $update ) ) {
			return false;
		}

		return $this->update( $id, $update, $format );
	}

	/**
	 * Count bookings by status.
	 *
	 * @param array<string,mixed> $filters Optional staff_id filter.
	 */
	public function count_by_status( string $status, array $filters = array() ): int {
		global $wpdb;

		$sql  = 'SELECT COUNT(*) FROM %i WHERE status = %s';
		$args = array( $this->table(), $status );

		if ( ! empty( $filters['staff_id'] ) ) {
			$sql   .= ' AND staff_id = %d';
			$args[] = (int) $filters['staff_id'];
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom plugin table; $sql uses only %i/%d/%s placeholders and every value is bound in $args.
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, ...$args ) );
	}

	/**
	 * Count bookings with an open customer reschedule request.
	 *
	 * @param array<string,mixed> $filters Optional staff_id filter.
	 */
	public function count_reschedule_requested( array $filters = array() ): int {
		global $wpdb;

		$sql  = "SELECT COUNT(*) FROM %i WHERE reschedule_requested_at_utc IS NOT NULL AND status IN ('pending', 'confirmed')";
		$args = array( $this->table() );

		if ( ! empty( $filters['staff_id'] ) ) {
			$sql   .= ' AND staff_id = %d';
			$args[] = (int) $filters['staff_id'];
		}

		if ( empty( $args ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- $sql is assembled from the fixed clause templates above and prepared on the next line.
			return (int) $wpdb->get_var( $wpdb->prepare( $sql, ...$args ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom plugin table; $sql uses only %i/%d/%s placeholders and every value is bound in $args.
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, ...$args ) );
	}

	/**
	 * Bookings starting within a UTC range.
	 *
	 * @param array<string,mixed> $filters Optional staff_id / status filters.
	 * @return object[]
	 */
	public function get_in_range( string $starts_at_utc, string $ends_at_utc, array $filters = array() ): array {
		global $wpdb;

		$sql  = 'SELECT * FROM %i WHERE starts_at_utc >= %s AND starts_at_utc <= %s';
		$args = array( $this->table(), $starts_at_utc, $ends_at_utc );

		if ( ! empty( $filters['staff_id'] ) ) {
			$sql   .= ' AND staff_id = %d';
			$args[] = (int) $filters['staff_id'];
		}

		if ( ! empty( $filters['service_id'] ) ) {
			$sql   .= ' AND service_id = %d';
			$args[] = (int) $filters['service_id'];
		}

		if ( ! empty( $filters['location_id'] ) ) {
			$sql   .= ' AND location_id = %d';
			$args[] = (int) $filters['location_id'];
		}

		if ( ! empty( $filters['status'] ) ) {
			$sql   .= ' AND status = %s';
			$args[] = (string) $filters['status'];
		} elseif ( ! empty( $filters['statuses'] ) && is_array( $filters['statuses'] ) ) {
			$placeholders = implode( ', ', array_fill( 0, count( $filters['statuses'] ), '%s' ) );
			$sql         .= " AND status IN ({$placeholders})";
			foreach ( $filters['statuses'] as $status ) {
				$args[] = (string) $status;
			}
		}

		$sql .= ' ORDER BY starts_at_utc ASC';

		if ( ! empty( $filters['limit'] ) ) {
			$sql   .= ' LIMIT %d';
			$args[] = (int) $filters['limit'];
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom plugin table; $sql uses only %i/%d/%s placeholders and every value is bound in $args.
		$results = $wpdb->get_results( $wpdb->prepare( $sql, ...$args ) );

		return is_array( $results ) ? $results : array();
	}

	/**
	 * Confirmed future bookings needing reminders.
	 *
	 * @return object[]
	 */
	public function get_confirmed_needing_reminder( int $hours_before, string $template_key ): array {
		global $wpdb;

		$bookings_table = $this->table();
		// Phase 7.3: Cron writes a channel=reminder marker after each attempt so SMS/WA
		// alone (or every channel off) cannot re-fire every hour via email_log alone.
		$log_table      = Schema::table_name( 'notification_log' );
		$now            = DateTimeHelper::now_utc();
		$window_start   = DateTimeHelper::modify_utc( $now, ( $hours_before * 60 ) - 30 );
		$window_end     = DateTimeHelper::modify_utc( $now, ( $hours_before * 60 ) + 30 );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT b.* FROM %i b
				LEFT JOIN %i rl
					ON rl.booking_id = b.id
					AND rl.template_key = %s
					AND rl.channel = %s
					AND rl.status = 'sent'
				WHERE b.status = 'confirmed'
				AND b.starts_at_utc > %s
				AND b.starts_at_utc BETWEEN %s AND %s
				AND rl.id IS NULL",
				$bookings_table,
				$log_table,
				$template_key,
				NotificationLogRepository::CHANNEL_REMINDER,
				$now,
				$window_start,
				$window_end
			)
		);

		return is_array( $results ) ? $results : array();
	}
}

