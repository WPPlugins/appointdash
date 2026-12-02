<?php
/**
 * Staff break data access.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Database\Repositories;

use AmtekBooking\Database\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BreakRepository {

	private function table(): string {
		return Schema::table_name( 'breaks' );
	}

	/**
	 * @return object[]
	 */
	public function get_for_staff( int $staff_id ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$results = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE staff_id = %d ORDER BY weekday ASC, start_time ASC',
				$this->table(),
				$staff_id
			)
		);

		return is_array( $results ) ? $results : array();
	}

	/**
	 * @param array<int,array{weekday:int,start_time:string,end_time:string,is_active:bool}> $rows Rows to save.
	 */
	public function replace_for_staff( int $staff_id, array $rows ): void {
		global $wpdb;
		$table = $this->table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( $table, array( 'staff_id' => $staff_id ), array( '%d' ) );

		foreach ( $rows as $row ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->insert(
				$table,
				array(
					'staff_id'   => $staff_id,
					'weekday'    => $row['weekday'],
					'start_time' => $row['start_time'],
					'end_time'   => $row['end_time'],
					'is_active'  => $row['is_active'] ? 1 : 0,
				),
				array( '%d', '%d', '%s', '%s', '%d' )
			);
		}
	}
}

