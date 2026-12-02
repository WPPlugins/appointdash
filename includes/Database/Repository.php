<?php
/**
 * Base repository for custom table access.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Database;

use AmtekBooking\Support\DateTime as DateTimeHelper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared CRUD helpers for plugin tables.
 */
abstract class Repository {

	abstract protected function table(): string;

	protected function now_utc(): string {
		return DateTimeHelper::now_utc();
	}

	/**
	 * @return object|null
	 */
	public function find( int $id ) {
		global $wpdb;

		$table = $this->table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE id = %d',
				$table,
				$id
			)
		);
	}

	/**
	 * @return object[]
	 */
	public function all( string $order_by = 'sort_order ASC, id ASC' ): array {
		global $wpdb;

		$allowed = array( 'sort_order ASC, id ASC', 'name ASC', 'display_name ASC', 'id DESC' );
		if ( ! in_array( $order_by, $allowed, true ) ) {
			$order_by = 'id ASC';
		}

		$table = $this->table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $order_by is checked against a fixed allow-list; the table and every value are bound.
		$results = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i ORDER BY {$order_by}", $table ) );

		return is_array( $results ) ? $results : array();
	}

	/**
	 * @param array<string,mixed> $data Column => value.
	 * @param array<int,string>   $format wpdb formats.
	 */
	public function insert( array $data, array $format ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert( $this->table(), $data, $format );

		return (int) $wpdb->insert_id;
	}

	/**
	 * @param array<string,mixed> $data Column => value.
	 * @param array<int,string>   $format wpdb formats.
	 */
	public function update( int $id, array $data, array $format ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return false !== $wpdb->update(
			$this->table(),
			$data,
			array( 'id' => $id ),
			$format,
			array( '%d' )
		);
	}

	public function delete( int $id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return false !== $wpdb->delete(
			$this->table(),
			array( 'id' => $id ),
			array( '%d' )
		);
	}

	public function count_where( string $column, int $value ): int {
		global $wpdb;

		$allowed = array( 'staff_id', 'service_id', 'customer_id' );
		if ( ! in_array( $column, $allowed, true ) ) {
			return 0;
		}

		$table = $this->table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE %i = %d',
				$table,
				$column,
				$value
			)
		);
	}

	/**
	 * Total rows in the table (used by Free-tier count limits).
	 */
	public function count_all(): int {
		global $wpdb;

		$table = $this->table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
	}
}

