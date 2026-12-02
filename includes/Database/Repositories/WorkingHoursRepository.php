<?php
/**
 * Working hours data access.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Database\Repositories;

use AmtekBooking\Database\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WorkingHoursRepository {

	private function table(): string {
		return Schema::table_name( 'working_hours' );
	}

	/**
	 * @return object[]
	 */
	public function get_for_staff( int $staff_id ): array {
		return $this->get_for_owner( 'staff', $staff_id );
	}

	/**
	 * Replace all working hours for a staff member.
	 *
	 * @param array<int,array{weekday:int,start_time:string,end_time:string,is_active:bool}> $rows Rows to save.
	 */
	public function replace_for_staff( int $staff_id, array $rows, string $timezone ): void {
		$this->replace_for_owner( 'staff', $staff_id, $rows, $timezone );
	}

	/**
	 * @return object[]
	 */
	public function get_for_location( int $location_id ): array {
		return $this->get_for_owner( 'location', $location_id );
	}

	/**
	 * Replace all working hours for a location.
	 *
	 * @param array<int,array{weekday:int,start_time:string,end_time:string,is_active:bool}> $rows Rows to save.
	 */
	public function replace_for_location( int $location_id, array $rows, string $timezone ): void {
		$this->replace_for_owner( 'location', $location_id, $rows, $timezone );
	}

	/**
	 * Hours a service itself is offered, independent of who provides it.
	 *
	 * Empty means "no restriction" — the service inherits whatever the staff
	 * member and location are open for, which is how every service behaved
	 * before service schedules existed.
	 *
	 * @return object[]
	 */
	public function get_for_service( int $service_id ): array {
		return $this->get_for_owner( 'service', $service_id );
	}

	/**
	 * Replace a service's own schedule. Passing no rows clears the restriction.
	 *
	 * @param array<int,array{weekday:int,start_time:string,end_time:string,is_active:bool}> $rows Rows to save.
	 */
	public function replace_for_service( int $service_id, array $rows, string $timezone ): void {
		$this->replace_for_owner( 'service', $service_id, $rows, $timezone );
	}

	/**
	 * @return object[]
	 */
	private function get_for_owner( string $owner_type, int $owner_id ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$results = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE owner_type = %s AND owner_id = %d ORDER BY weekday ASC, start_time ASC',
				$this->table(),
				$owner_type,
				$owner_id
			)
		);

		return is_array( $results ) ? $results : array();
	}

	/**
	 * @param array<int,array{weekday:int,start_time:string,end_time:string,is_active:bool}> $rows Rows to save.
	 */
	private function replace_for_owner( string $owner_type, int $owner_id, array $rows, string $timezone ): void {
		global $wpdb;
		$table = $this->table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete(
			$table,
			array(
				'owner_type' => $owner_type,
				'owner_id'   => $owner_id,
			),
			array( '%s', '%d' )
		);

		foreach ( $rows as $row ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->insert(
				$table,
				array(
					'owner_type' => $owner_type,
					'owner_id'   => $owner_id,
					'weekday'    => $row['weekday'],
					'start_time' => $row['start_time'],
					'end_time'   => $row['end_time'],
					'timezone'   => $timezone,
					'is_active'  => $row['is_active'] ? 1 : 0,
				),
				array( '%s', '%d', '%d', '%s', '%s', '%s', '%d' )
			);
		}
	}
}

