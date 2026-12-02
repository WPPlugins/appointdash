<?php
/**
 * Staff data access.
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

final class StaffRepository extends Repository {

	protected function table(): string {
		return Schema::table_name( 'staff' );
	}

	/**
	 * @return object[]
	 */
	public function all_active_first(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$results = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i ORDER BY sort_order ASC, display_name ASC', $this->table() )
		);

		return is_array( $results ) ? $results : array();
	}

	/**
	 * Search, filter, and sort staff.
	 *
	 * @param array<string,mixed> $filters
	 * @return object[]
	 */
	public function search_and_filter( array $filters ): array {
		global $wpdb;

		// Identifiers are bound as %i in placeholder order, so the table always
		// leads $args and every later clause appends its own values in sequence.
		$sql = 'SELECT s.* FROM %i s';
		$where = array();
		$args = array( $this->table() );

		// Filter by service: we need a join
		if ( ! empty( $filters['service_id'] ) ) {
			$sql .= ' INNER JOIN %i ss ON s.id = ss.staff_id';
			$where[] = "ss.service_id = %d AND ss.status = 'active'";
			$args[] = Schema::table_name( 'staff_services' );
			$args[] = $filters['service_id'];
		}

		// Filter by status
		if ( ! empty( $filters['status'] ) && in_array( $filters['status'], array( 'active', 'inactive' ), true ) ) {
			$where[] = "s.status = %s";
			$args[] = $filters['status'];
		}

		// Filter by search query (display_name or email)
		if ( ! empty( $filters['search'] ) ) {
			$search_like = '%' . $wpdb->esc_like( $filters['search'] ) . '%';
			$where[] = "(s.display_name LIKE %s OR s.email LIKE %s)";
			$args[] = $search_like;
			$args[] = $search_like;
		}

		if ( ! empty( $where ) ) {
			$sql .= ' WHERE ' . Sql::and_where( $where );
		}

		// Sort
		$sort_by = $filters['sort_by'] ?? 'sort_order';
		$order = strtoupper( $filters['order'] ?? 'ASC' );
		if ( ! in_array( $order, array( 'ASC', 'DESC' ), true ) ) {
			$order = 'ASC';
		}

		switch ( $sort_by ) {
			case 'name':
				$sql .= " ORDER BY s.display_name {$order}";
				break;
			case 'email':
				$sql .= " ORDER BY s.email {$order}";
				break;
			case 'status':
				$sql .= " ORDER BY s.status {$order}, s.display_name ASC";
				break;
			case 'sort_order':
			default:
				$sql .= " ORDER BY s.sort_order {$order}, s.display_name ASC";
				break;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- $sql is assembled from the fixed clause templates above and prepared on the next line.
		$results = $wpdb->get_results( $wpdb->prepare( $sql, ...$args ) );

		return is_array( $results ) ? $results : array();
	}

	/**
	 * Whether another staff record already uses this email (case-insensitive).
	 */
	public function email_in_use( string $email, int $exclude_staff_id = 0 ): bool {
		global $wpdb;

		$email = strtolower( trim( $email ) );
		if ( '' === $email ) {
			return false;
		}

		$sql  = 'SELECT id FROM %i WHERE LOWER(email) = %s';
		$args = array( $this->table(), $email );

		if ( $exclude_staff_id > 0 ) {
			$sql   .= ' AND id != %d';
			$args[] = $exclude_staff_id;
		}

		$sql .= ' LIMIT 1';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- $sql is assembled from the fixed clause templates above and prepared on the next line.
		$found = $wpdb->get_var( $wpdb->prepare( $sql, ...$args ) );

		return null !== $found;
	}

	/**
	 * @param int[] $staff_ids Staff IDs.
	 * @return array<int,string[]> Service names keyed by staff ID.
	 */
	public function get_service_names_map( array $staff_ids ): array {
		global $wpdb;

		$staff_ids = array_values( array_filter( array_map( 'absint', $staff_ids ) ) );
		if ( empty( $staff_ids ) ) {
			return array();
		}

		$join_table     = Schema::table_name( 'staff_services' );
		$services_table = Schema::table_name( 'services' );
		$placeholders   = implode( ',', array_fill( 0, count( $staff_ids ), '%d' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $placeholders is a generated list of %d markers matching the bound ID count; the table and every value are bound.
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ss.staff_id, s.name
				FROM %i ss
				INNER JOIN %i s ON s.id = ss.service_id
				WHERE ss.staff_id IN ({$placeholders}) AND ss.status = 'active'
				ORDER BY s.name ASC",
				$join_table,
				$services_table,
				...$staff_ids
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

		$map = array();
		foreach ( is_array( $results ) ? $results : array() as $row ) {
			$map[ (int) $row->staff_id ][] = (string) $row->name;
		}

		return $map;
	}

	/**
	 * @param array<string,mixed> $data Staff fields.
	 */
	public function create( array $data ): int {

		$now = $this->now_utc();
		return $this->insert(
			array(
				'wp_user_id'     => $data['wp_user_id'] ?? null,
				'display_name'   => (string) $data['display_name'],
				'email'          => $data['email'] ?? null,
				'phone'          => $data['phone'] ?? null,
				'photo_id'       => $data['photo_id'] ?? null,
				'bio'            => $data['bio'] ?? null,
				'status'         => (string) ( $data['status'] ?? 'active' ),
				'sort_order'     => (int) ( $data['sort_order'] ?? 0 ),
				'created_at_utc' => $now,
				'updated_at_utc' => $now,
			),
			array( '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%d', '%s', '%s' )
		);
	}

	/**
	 * @param array<string,mixed> $data Staff fields.
	 */
	public function update_staff( int $id, array $data ): bool {
		return $this->update(
			$id,
			array(
				'wp_user_id'     => $data['wp_user_id'] ?? null,
				'display_name'   => (string) $data['display_name'],
				'email'          => $data['email'] ?? null,
				'phone'          => $data['phone'] ?? null,
				'photo_id'       => $data['photo_id'] ?? null,
				'bio'            => $data['bio'] ?? null,
				'status'         => (string) ( $data['status'] ?? 'active' ),
				'sort_order'     => (int) ( $data['sort_order'] ?? 0 ),
				'updated_at_utc' => $this->now_utc(),
			),
			array( '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%d', '%s' )
		);
	}

	public function has_bookings( int $staff_id ): bool {
		global $wpdb;
		$table = Schema::table_name( 'bookings' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$count = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE staff_id = %d',
				$table,
				$staff_id
			)
		);

		return $count > 0;
	}

	public function set_inactive( int $staff_id ): bool {
		return $this->update(
			$staff_id,
			array(
				'status'         => 'inactive',
				'updated_at_utc' => $this->now_utc(),
			),
			array( '%s', '%s' )
		);
	}

	/**
	 * @return object|null
	 */
	public function find_by_wp_user_id( int $wp_user_id ) {
		global $wpdb;

		if ( $wp_user_id <= 0 ) {
			return null;
		}

		// Prefer active profiles when a login was incorrectly linked to more than one staff row.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM %i
				WHERE wp_user_id = %d
				ORDER BY CASE WHEN status = 'active' THEN 0 ELSE 1 END, id ASC
				LIMIT 1",
				$this->table(),
				$wp_user_id
			)
		);
	}

	/**
	 * Staff row already using this WordPress user (excluding one staff id).
	 *
	 * @return object|null
	 */
	public function find_other_by_wp_user_id( int $wp_user_id, int $exclude_staff_id = 0 ) {
		global $wpdb;

		if ( $wp_user_id <= 0 ) {
			return null;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE wp_user_id = %d AND id != %d ORDER BY id ASC LIMIT 1',
				$this->table(),
				$wp_user_id,
				$exclude_staff_id
			)
		);
	}

	/**
	 * Map of WordPress user ID => staff display name for already-linked logins.
	 *
	 * @param int $exclude_staff_id Current staff being edited (their link stays available).
	 * @return array<int,string>
	 */
	public function get_linked_wp_user_labels( int $exclude_staff_id = 0 ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT wp_user_id, id, display_name FROM %i
				WHERE wp_user_id IS NOT NULL AND wp_user_id > 0 AND id != %d',
				$this->table(),
				$exclude_staff_id
			)
		);

		$out = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$uid = (int) $row->wp_user_id;
			if ( $uid > 0 && ! isset( $out[ $uid ] ) ) {
				$out[ $uid ] = sprintf(
					/* translators: 1: staff display name, 2: staff id */
					__( '%1$s (#%2$d)', 'appointdash' ),
					(string) $row->display_name,
					(int) $row->id
				);
			}
		}

		return $out;
	}

	/**
	 * Whether another staff row already uses this WordPress user id.
	 */
	public function wp_user_id_in_use( int $wp_user_id, int $exclude_staff_id = 0 ): bool {
		return null !== $this->find_other_by_wp_user_id( $wp_user_id, $exclude_staff_id );
	}

	/**
	 * @return int[]
	 */
	public function get_service_ids( int $staff_id ): array {
		global $wpdb;
		$table = Schema::table_name( 'staff_services' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT service_id FROM %i WHERE staff_id = %d AND status = 'active'",
				$table,
				$staff_id
			)
		);

		return array_map( 'intval', $ids ?: array() );
	}

	/**
	 * @param int[] $service_ids Service IDs to assign.
	 */
	public function sync_services( int $staff_id, array $service_ids ): void {
		global $wpdb;
		$table = Schema::table_name( 'staff_services' );
		$now   = $this->now_utc();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$wpdb->delete( $table, array( 'staff_id' => $staff_id ), array( '%d' ) );

		foreach ( $service_ids as $service_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->insert(
				$table,
				array(
					'staff_id'       => $staff_id,
					'service_id'     => $service_id,
					'status'         => 'active',
					'created_at_utc' => $now,
					'updated_at_utc' => $now,
				),
				array( '%d', '%d', '%s', '%s', '%s' )
			);
		}
	}
}

