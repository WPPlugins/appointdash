<?php
/**
 * Customer data access.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Database\Repositories;

use AmtekBooking\Database\Repository;
use AmtekBooking\Database\Schema;
use AmtekBooking\Database\Sql;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CustomerRepository extends Repository {

	protected function table(): string {
		return Schema::table_name( 'customers' );
	}

	/**
	 * @return object|null
	 */
	public function find_by_wp_user_id( int $wp_user_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE wp_user_id = %d',
				$this->table(),
				$wp_user_id
			)
		);
	}

	/**
	 * @return object|null
	 */
	public function find_by_email( string $email ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE email = %s',
				$this->table(),
				strtolower( trim( $email ) )
			)
		);
	}

	/**
	 * @param array<string,mixed> $data Customer fields.
	 */
	public function create( array $data ): int {
		$now = $this->now_utc();
		return $this->insert(
			array(
				// A customer need not have a WordPress account. The column is
				// nullable and uniquely indexed, so an absent user must be NULL
				// — storing 0 makes the second account-less customer collide.
				'wp_user_id'     => empty( $data['wp_user_id'] ) ? null : (int) $data['wp_user_id'],
				'first_name'     => (string) $data['first_name'],
				'last_name'      => $data['last_name'] ?? null,
				'email'          => strtolower( trim( (string) $data['email'] ) ),
				'phone'          => $data['phone'] ?? null,
				'address_line_1' => $data['address_line_1'] ?? null,
				'address_line_2' => $data['address_line_2'] ?? null,
				'city'           => $data['city'] ?? null,
				'state'          => $data['state'] ?? null,
				'postal_code'    => $data['postal_code'] ?? null,
				'country'        => $data['country'] ?? null,
				'timezone'       => $data['timezone'] ?? null,
				'status'         => (string) ( $data['status'] ?? 'active' ),
				'notes'          => $data['notes'] ?? null,
				'created_at_utc' => $now,
				'updated_at_utc' => $now,
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * @param array<string,mixed> $data Customer fields.
	 */
	public function update_customer( int $id, array $data ): bool {
		$update = array(
			'first_name'     => (string) $data['first_name'],
			'last_name'      => $data['last_name'] ?? null,
			'email'          => strtolower( trim( (string) $data['email'] ) ),
			'phone'          => $data['phone'] ?? null,
			'address_line_1' => $data['address_line_1'] ?? null,
			'address_line_2' => $data['address_line_2'] ?? null,
			'city'           => $data['city'] ?? null,
			'state'          => $data['state'] ?? null,
			'postal_code'    => $data['postal_code'] ?? null,
			'country'        => $data['country'] ?? null,
			'timezone'       => $data['timezone'] ?? null,
			'status'         => (string) ( $data['status'] ?? 'active' ),
			'updated_at_utc' => $this->now_utc(),
		);
		$format = array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' );

		if ( array_key_exists( 'notes', $data ) ) {
			$update['notes'] = $data['notes'];
			$format[]        = '%s';
		}

		return $this->update( $id, $update, $format );
	}

	/**
	 * @param array<string,mixed> $filters search, status, tag_id, sort_by, order.
	 * @return object[]
	 */
	public function search_and_filter( array $filters ): array {
		global $wpdb;

		// Identifiers are bound as %i in placeholder order, so the table always
		// leads $args and every later clause appends its own values in sequence.
		$sql   = 'SELECT c.* FROM %i c';
		$where = array();
		$args  = array( $this->table() );

		if ( ! empty( $filters['tag_id'] ) ) {
			$sql    .= ' INNER JOIN %i tm ON tm.customer_id = c.id';
			$where[] = 'tm.tag_id = %d';
			$args[]  = Schema::table_name( 'customer_tag_map' );
			$args[]  = (int) $filters['tag_id'];
		}

		if ( ! empty( $filters['status'] ) && in_array( $filters['status'], array( 'active', 'blocked' ), true ) ) {
			$where[] = 'c.status = %s';
			$args[]  = $filters['status'];
		}

		if ( ! empty( $filters['search'] ) ) {
			$search_like = '%' . $wpdb->esc_like( $filters['search'] ) . '%';
			$where[]     = '(c.first_name LIKE %s OR c.last_name LIKE %s OR c.email LIKE %s OR c.phone LIKE %s)';
			$args[]      = $search_like;
			$args[]      = $search_like;
			$args[]      = $search_like;
			$args[]      = $search_like;
		}

		if ( ! empty( $where ) ) {
			$sql .= ' WHERE ' . Sql::and_where( $where );
		}

		$sort_by = $filters['sort_by'] ?? 'created_at_utc';
		$order   = strtoupper( (string) ( $filters['order'] ?? 'DESC' ) );
		if ( ! in_array( $order, array( 'ASC', 'DESC' ), true ) ) {
			$order = 'DESC';
		}

		switch ( $sort_by ) {
			case 'name':
				$sql .= " ORDER BY c.first_name {$order}, c.last_name {$order}";
				break;
			case 'email':
				$sql .= " ORDER BY c.email {$order}";
				break;
			case 'status':
				$sql .= " ORDER BY c.status {$order}, c.first_name ASC";
				break;
			case 'created_at_utc':
			default:
				$sql .= " ORDER BY c.created_at_utc {$order}";
				break;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- $sql is assembled from the fixed clause templates above and prepared on the next line.
		$results = $wpdb->get_results( $wpdb->prepare( $sql, ...$args ) );

		return is_array( $results ) ? $results : array();
	}

	public function count_bookings( int $customer_id ): int {
		global $wpdb;
		$table = Schema::table_name( 'bookings' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE customer_id = %d',
				$table,
				$customer_id
			)
		);
	}

	/**
	 * @param int[] $customer_ids Customer IDs.
	 * @return array<int,int> Booking counts keyed by customer ID.
	 */
	public function get_booking_counts_map( array $customer_ids ): array {
		global $wpdb;

		$customer_ids = array_values( array_filter( array_map( 'absint', $customer_ids ) ) );
		if ( empty( $customer_ids ) ) {
			return array();
		}

		$table        = Schema::table_name( 'bookings' );
		$placeholders = implode( ',', array_fill( 0, count( $customer_ids ), '%d' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $placeholders is a generated list of %d markers matching the bound ID count; the table and every value are bound.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT customer_id, COUNT(*) AS booking_count
				FROM %i
				WHERE customer_id IN ({$placeholders})
				GROUP BY customer_id",
				$table,
				...$customer_ids
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

		$map = array_fill_keys( $customer_ids, 0 );
		if ( ! is_array( $rows ) ) {
			return $map;
		}

		foreach ( $rows as $row ) {
			$map[ (int) $row->customer_id ] = (int) $row->booking_count;
		}

		return $map;
	}

	/**
	 * Permanently delete a customer and all related booking data.
	 */
	public function delete_with_relations( int $customer_id ): bool {
		global $wpdb;

		$customer = $this->find( $customer_id );
		if ( ! $customer ) {
			return false;
		}

		$bookings_table   = Schema::table_name( 'bookings' );
		$status_log_table = Schema::table_name( 'booking_status_log' );
		$email_log_table  = Schema::table_name( 'email_log' );
		$tag_map_table    = Schema::table_name( 'customer_tag_map' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$booking_ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE customer_id = %d',
				$bookings_table,
				$customer_id
			)
		);

		if ( is_array( $booking_ids ) && ! empty( $booking_ids ) ) {
			$booking_ids  = array_map( 'absint', $booking_ids );
			$placeholders = implode( ',', array_fill( 0, count( $booking_ids ), '%d' ) );

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $placeholders is a generated list of %d markers matching the bound ID count; the table and every value are bound.
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM %i WHERE booking_id IN ({$placeholders})",
					$status_log_table,
					...$booking_ids
				)
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $placeholders is a generated list of %d markers matching the bound ID count; the table and every value are bound.
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM %i WHERE booking_id IN ({$placeholders})",
					$email_log_table,
					...$booking_ids
				)
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber


			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->delete( $bookings_table, array( 'customer_id' => $customer_id ), array( '%d' ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( $tag_map_table, array( 'customer_id' => $customer_id ), array( '%d' ) );

		return $this->delete( $customer_id );
	}
}

