<?php
/**
 * Location data access.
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

final class LocationRepository extends Repository {

	protected function table(): string {
		return Schema::table_name( 'locations' );
	}

	/**
	 * @param array<string,mixed> $data Location fields.
	 */
	public function create( array $data ): int {

		$now = $this->now_utc();
		return $this->insert(
			array(
				'name'           => (string) $data['name'],
				'slug'           => (string) $data['slug'],
				'address_line_1' => $data['address_line_1'] ?? null,
				'address_line_2' => $data['address_line_2'] ?? null,
				'city'           => $data['city'] ?? null,
				'state'          => $data['state'] ?? null,
				'postal_code'    => $data['postal_code'] ?? null,
				'country'        => $data['country'] ?? null,
				'timezone'       => $data['timezone'] ?? null,
				'status'         => (string) ( $data['status'] ?? 'active' ),
				'sort_order'     => (int) ( $data['sort_order'] ?? 0 ),
				'created_at_utc' => $now,
				'updated_at_utc' => $now,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
		);
	}

	/**
	 * @param array<string,mixed> $data Location fields.
	 */
	public function update_location( int $id, array $data ): bool {
		return $this->update(
			$id,
			array(
				'name'           => (string) $data['name'],
				'slug'           => (string) $data['slug'],
				'address_line_1' => $data['address_line_1'] ?? null,
				'address_line_2' => $data['address_line_2'] ?? null,
				'city'           => $data['city'] ?? null,
				'state'          => $data['state'] ?? null,
				'postal_code'    => $data['postal_code'] ?? null,
				'country'        => $data['country'] ?? null,
				'timezone'       => $data['timezone'] ?? null,
				'status'         => (string) ( $data['status'] ?? 'active' ),
				'sort_order'     => (int) ( $data['sort_order'] ?? 0 ),
				'updated_at_utc' => $this->now_utc(),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s' )
		);
	}

	public function slug_exists( string $slug, int $exclude_id = 0 ): bool {
		global $wpdb;

		if ( $exclude_id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
			$found = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT id FROM %i WHERE slug = %s AND id != %d LIMIT 1',
					$this->table(),
					$slug,
					$exclude_id
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
			$found = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT id FROM %i WHERE slug = %s LIMIT 1',
					$this->table(),
					$slug
				)
			);
		}

		return ! empty( $found );
	}

	public function has_bookings( int $location_id ): bool {
		global $wpdb;
		$table = Schema::table_name( 'bookings' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$count = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE location_id = %d',
				$table,
				$location_id
			)
		);

		return $count > 0;
	}

	public function set_inactive( int $location_id ): bool {
		return $this->update(
			$location_id,
			array(
				'status'         => 'inactive',
				'updated_at_utc' => $this->now_utc(),
			),
			array( '%s', '%s' )
		);
	}

	public function delete_with_relations( int $location_id ): bool {
		global $wpdb;

		$hours_table      = Schema::table_name( 'working_hours' );
		$exceptions_table = Schema::table_name( 'availability_exceptions' );
		$staff_table      = Schema::table_name( 'location_staff' );
		$services_table   = Schema::table_name( 'location_services' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete(
			$hours_table,
			array(
				'owner_type' => 'location',
				'owner_id'   => $location_id,
			),
			array( '%s', '%d' )
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete(
			$exceptions_table,
			array(
				'owner_type' => 'location',
				'owner_id'   => $location_id,
			),
			array( '%s', '%d' )
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( $staff_table, array( 'location_id' => $location_id ), array( '%d' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( $services_table, array( 'location_id' => $location_id ), array( '%d' ) );

		return $this->delete( $location_id );
	}

	/**
	 * @return int[]
	 */
	public function get_staff_ids( int $location_id ): array {
		global $wpdb;
		$table = Schema::table_name( 'location_staff' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT staff_id FROM %i WHERE location_id = %d',
				$table,
				$location_id
			)
		);

		return array_map( 'intval', $ids ?: array() );
	}

	/**
	 * @return int[]
	 */
	public function get_service_ids( int $location_id ): array {
		global $wpdb;
		$table = Schema::table_name( 'location_services' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT service_id FROM %i WHERE location_id = %d',
				$table,
				$location_id
			)
		);

		return array_map( 'intval', $ids ?: array() );
	}

	/**
	 * @param int[] $staff_ids Staff IDs to assign.
	 */
	public function sync_staff( int $location_id, array $staff_ids ): void {
		global $wpdb;
		$table = Schema::table_name( 'location_staff' );
		$now   = $this->now_utc();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( $table, array( 'location_id' => $location_id ), array( '%d' ) );

		foreach ( $staff_ids as $staff_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->insert(
				$table,
				array(
					'location_id'    => $location_id,
					'staff_id'       => $staff_id,
					'created_at_utc' => $now,
					'updated_at_utc' => $now,
				),
				array( '%d', '%d', '%s', '%s' )
			);
		}
	}

	/**
	 * @param int[] $service_ids Service IDs to assign.
	 */
	public function sync_services( int $location_id, array $service_ids ): void {
		global $wpdb;
		$table = Schema::table_name( 'location_services' );
		$now   = $this->now_utc();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( $table, array( 'location_id' => $location_id ), array( '%d' ) );

		foreach ( $service_ids as $service_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->insert(
				$table,
				array(
					'location_id'    => $location_id,
					'service_id'     => $service_id,
					'created_at_utc' => $now,
					'updated_at_utc' => $now,
				),
				array( '%d', '%d', '%s', '%s' )
			);
		}
	}

	/**
	 * Search, filter, and sort locations.
	 *
	 * @param array<string,mixed> $filters
	 * @return object[]
	 */
	public function search_and_filter( array $filters ): array {
		global $wpdb;

		$sql   = 'SELECT * FROM %i';
		$where = array();
		$args  = array( $this->table() );

		if ( ! empty( $filters['status'] ) && in_array( $filters['status'], array( 'active', 'inactive' ), true ) ) {
			$where[] = 'status = %s';
			$args[]  = $filters['status'];
		}

		if ( ! empty( $filters['search'] ) ) {
			$search_like = '%' . $wpdb->esc_like( $filters['search'] ) . '%';
			$where[]     = '(name LIKE %s OR slug LIKE %s OR city LIKE %s)';
			$args[]      = $search_like;
			$args[]      = $search_like;
			$args[]      = $search_like;
		}

		if ( ! empty( $where ) ) {
			$sql .= ' WHERE ' . Sql::and_where( $where );
		}

		$sort_by = $filters['sort_by'] ?? 'sort_order';
		$order   = strtoupper( $filters['order'] ?? 'ASC' );
		if ( ! in_array( $order, array( 'ASC', 'DESC' ), true ) ) {
			$order = 'ASC';
		}

		switch ( $sort_by ) {
			case 'name':
				$sql .= " ORDER BY name {$order}";
				break;
			case 'status':
				$sql .= " ORDER BY status {$order}, name ASC";
				break;
			case 'sort_order':
			default:
				$sql .= " ORDER BY sort_order {$order}, name ASC";
				break;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- $sql is assembled from the fixed clause templates above and prepared on the next line.
		$results = $wpdb->get_results( $wpdb->prepare( $sql, ...$args ) );

		return is_array( $results ) ? $results : array();
	}
}

