<?php
/**
 * Service data access.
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

final class ServiceRepository extends Repository {

	protected function table(): string {
		return Schema::table_name( 'services' );
	}

	/**
	 * @param array<string,mixed> $data Service fields.
	 */
	public function create( array $data ): int {

		$now = $this->now_utc();
		return $this->insert(
			array(
				'name'                  => (string) $data['name'],
				'slug'                  => (string) $data['slug'],
				'description'           => $data['description'] ?? null,
				'photo_id'              => ! empty( $data['photo_id'] ) ? (int) $data['photo_id'] : null,
				'duration_minutes'      => (int) $data['duration_minutes'],
				'buffer_before_minutes' => (int) ( $data['buffer_before_minutes'] ?? 0 ),
				'buffer_after_minutes'  => (int) ( $data['buffer_after_minutes'] ?? 0 ),
				'slot_interval_minutes' => (int) $data['slot_interval_minutes'],
				'price_amount'          => $data['price_amount'] ?? null,
				'price_currency'        => (string) ( $data['price_currency'] ?? 'USD' ),
				'deposit_type'          => (string) ( $data['deposit_type'] ?? 'none' ),
				'deposit_value'         => (float) ( $data['deposit_value'] ?? 0 ),
				'capacity'              => $this->sanitize_capacity( $data['capacity'] ?? 1 ),
				'max_per_booking'       => $this->sanitize_max_per_booking( $data, $data['capacity'] ?? 1 ),
				'is_virtual'            => ! empty( $data['is_virtual'] ) ? 1 : 0,
				'status'                => (string) ( $data['status'] ?? 'active' ),
				'sort_order'            => (int) ( $data['sort_order'] ?? 0 ),
				'created_at_utc'        => $now,
				'updated_at_utc'        => $now,
			),
			array(
				'%s',
				'%s',
				'%s',
				'%d',
				'%d',
				'%d',
				'%d',
				'%d',
				'%s',
				'%s',
				'%s',
				'%f',
				'%d',
				'%d',
				'%d',
				'%s',
				'%d',
				'%s',
				'%s',
			)
		);
	}

	/**
	 * @param array<string,mixed> $data Service fields.
	 */
	public function update_service( int $id, array $data ): bool {
		return $this->update(
			$id,
			array(
				'name'                  => (string) $data['name'],
				'slug'                  => (string) $data['slug'],
				'description'           => $data['description'] ?? null,
				'photo_id'              => ! empty( $data['photo_id'] ) ? (int) $data['photo_id'] : null,
				'duration_minutes'      => (int) $data['duration_minutes'],
				'buffer_before_minutes' => (int) ( $data['buffer_before_minutes'] ?? 0 ),
				'buffer_after_minutes'  => (int) ( $data['buffer_after_minutes'] ?? 0 ),
				'slot_interval_minutes' => (int) $data['slot_interval_minutes'],
				'price_amount'          => $data['price_amount'] ?? null,
				'price_currency'        => (string) ( $data['price_currency'] ?? 'USD' ),
				'deposit_type'          => (string) ( $data['deposit_type'] ?? 'none' ),
				'deposit_value'         => (float) ( $data['deposit_value'] ?? 0 ),
				'capacity'              => $this->sanitize_capacity( $data['capacity'] ?? 1 ),
				'max_per_booking'       => $this->sanitize_max_per_booking( $data, $data['capacity'] ?? 1 ),
				'is_virtual'            => ! empty( $data['is_virtual'] ) ? 1 : 0,
				'status'                => (string) ( $data['status'] ?? 'active' ),
				'sort_order'            => (int) ( $data['sort_order'] ?? 0 ),
				'updated_at_utc'        => $this->now_utc(),
			),
			array(
				'%s',
				'%s',
				'%s',
				'%d',
				'%d',
				'%d',
				'%d',
				'%d',
				'%s',
				'%s',
				'%s',
				'%f',
				'%d',
				'%d',
				'%d',
				'%s',
				'%d',
				'%s',
			)
		);
	}

	/**
	 * How many customers one time slot of this service can hold. At least 1.
	 *
	 * @param mixed $value Submitted capacity.
	 */
	private function sanitize_capacity( $value ): int {
		return max( 1, (int) $value );
	}

	/**
	 * Places one customer may take in a single booking of this service.
	 *
	 * Clamped to the slot capacity — a party can never be larger than the session.
	 *
	 * @param array<string,mixed> $data     Service fields.
	 * @param mixed               $capacity Submitted capacity.
	 */
	private function sanitize_max_per_booking( array $data, $capacity ): int {
		$places = $this->sanitize_capacity( $capacity );

		if ( $places < 2 ) {
			return 1;
		}

		return max( 1, min( $places, (int) ( $data['max_per_booking'] ?? 1 ) ) );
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

	public function has_bookings( int $service_id ): bool {
		global $wpdb;
		$table = Schema::table_name( 'bookings' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$count = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE service_id = %d',
				$table,
				$service_id
			)
		);

		return $count > 0;
	}

	public function set_inactive( int $service_id ): bool {
		return $this->update(
			$service_id,
			array(
				'status'         => 'inactive',
				'updated_at_utc' => $this->now_utc(),
			),
			array( '%s', '%s' )
		);
	}

	/**
	 * @return int[]
	 */
	public function get_staff_ids( int $service_id ): array {
		global $wpdb;
		$table = Schema::table_name( 'staff_services' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT staff_id FROM %i WHERE service_id = %d AND status = 'active'",
				$table,
				$service_id
			)
		);

		return array_map( 'intval', $ids ?: array() );
	}

	/**
	 * @param int[] $staff_ids Staff IDs to assign.
	 */
	public function sync_staff( int $service_id, array $staff_ids ): void {
		global $wpdb;
		$table = Schema::table_name( 'staff_services' );
		$now   = $this->now_utc();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$wpdb->delete( $table, array( 'service_id' => $service_id ), array( '%d' ) );

		foreach ( $staff_ids as $staff_id ) {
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

	/**
	 * Search, filter, and sort services.
	 *
	 * @param array<string,mixed> $filters
	 * @return object[]
	 */
	public function search_and_filter( array $filters ): array {
		global $wpdb;

		$sql = 'SELECT * FROM %i';
		$where = array();
		$args = array( $this->table() );

		// Filter by status
		if ( ! empty( $filters['status'] ) && in_array( $filters['status'], array( 'active', 'inactive' ), true ) ) {
			$where[] = "status = %s";
			$args[] = $filters['status'];
		}


		// Filter by search query (name or slug)
		if ( ! empty( $filters['search'] ) ) {
			$search_like = '%' . $wpdb->esc_like( $filters['search'] ) . '%';
			$where[] = "(name LIKE %s OR slug LIKE %s)";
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
				$sql .= " ORDER BY name {$order}";
				break;
			case 'duration':
				$sql .= " ORDER BY duration_minutes {$order}, name ASC";
				break;
			case 'price':
				$sql .= " ORDER BY price_amount {$order}, name ASC";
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

