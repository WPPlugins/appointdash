<?php
/**
 * Availability exception data access.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Database\Repositories;

use AmtekBooking\Database\Schema;
use AmtekBooking\Database\Sql;
use AmtekBooking\Support\DateTime as DateTimeHelper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AvailabilityExceptionRepository {

	private function table(): string {
		return Schema::table_name( 'availability_exceptions' );
	}

	/**
	 * @return object[]
	 */
	public function get_for_staff( int $staff_id ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE owner_type = 'staff' AND owner_id = %d ORDER BY starts_at_utc DESC",
				$this->table(),
				$staff_id
			)
		);

		return is_array( $results ) ? $results : array();
	}

	/**
	 * @param array<string,mixed> $data Exception fields.
	 */
	public function create( array $data ): int {
		global $wpdb;

		$data['created_at_utc'] = DateTimeHelper::now_utc();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			$this->table(),
			$data,
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s' )
		);

		return (int) $wpdb->insert_id;
	}

	public function delete( int $id, int $staff_id ): bool {
		return $this->delete_for_owner( $id, 'staff', $staff_id );
	}

	public function delete_for_owner( int $id, string $owner_type, int $owner_id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return false !== $wpdb->delete(
			$this->table(),
			array(
				'id'         => $id,
				'owner_type' => $owner_type,
				'owner_id'   => $owner_id,
			),
			array( '%d', '%s', '%d' )
		);
	}

	public function delete_all_for_owner( string $owner_type, int $owner_id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return false !== $wpdb->delete(
			$this->table(),
			array(
				'owner_type' => $owner_type,
				'owner_id'   => $owner_id,
			),
			array( '%s', '%d' )
		);
	}

	/**
	 * @return object[]
	 */
	public function get_global(): array {
		return $this->get_for_owner( 'global', null );
	}

	/**
	 * @return object[]
	 */
	public function get_for_location( int $location_id ): array {
		return $this->get_for_owner( 'location', $location_id );
	}

	/**
	 * @return object[]
	 */
	public function get_for_service( int $service_id ): array {
		return $this->get_for_owner( 'service', $service_id );
	}

	/**
	 * Exceptions overlapping a UTC range for given owner scopes.
	 *
	 * @param array<int,array{owner_type:string,owner_id:?int}> $scopes
	 * @return object[]
	 */
	public function get_overlapping( array $scopes, string $range_start_utc, string $range_end_utc ): array {
		global $wpdb;

		if ( empty( $scopes ) ) {
			return array();
		}

		$conditions = array();
		$args       = array( $this->table(), $range_end_utc, $range_start_utc );

		foreach ( $scopes as $scope ) {
			if ( 'global' === $scope['owner_type'] ) {
				$conditions[] = "(owner_type = 'global' AND owner_id IS NULL)";
			} else {
				$conditions[] = '(owner_type = %s AND owner_id = %d)';
				$args[]       = $scope['owner_type'];
				$args[]       = (int) $scope['owner_id'];
			}
		}

		$sql = 'SELECT * FROM %i
			WHERE starts_at_utc < %s AND ends_at_utc > %s
			AND (' . Sql::or_where( $conditions ) . ')
			ORDER BY starts_at_utc ASC';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom plugin table; $sql uses only %i/%d/%s placeholders and every value is bound in $args.
		$results = $wpdb->get_results( $wpdb->prepare( $sql, ...$args ) );

		return is_array( $results ) ? $results : array();
	}

	/**
	 * Blocked time ranges overlapping a UTC window, for the admin calendar.
	 *
	 * Only `blocked` rows: full-day closures and special hours are managed on
	 * their own screens and would swamp the calendar.
	 *
	 * @param array<string,mixed> $filters Optional staff_id / location_id narrowing.
	 * @return object[]
	 */
	public function get_blocked_in_range( string $range_start_utc, string $range_end_utc, array $filters = array() ): array {
		global $wpdb;

		$sql  = "SELECT * FROM %i
			WHERE exception_type = 'blocked'
			AND starts_at_utc < %s AND ends_at_utc > %s";
		$args = array( $this->table(), $range_end_utc, $range_start_utc );

		$staff_id    = (int) ( $filters['staff_id'] ?? 0 );
		$location_id = (int) ( $filters['location_id'] ?? 0 );

		if ( $staff_id > 0 && $location_id > 0 ) {
			$sql   .= " AND ( ( owner_type = 'staff' AND owner_id = %d ) OR ( owner_type = 'location' AND owner_id = %d ) )";
			$args[] = $staff_id;
			$args[] = $location_id;
		} elseif ( $staff_id > 0 ) {
			$sql   .= " AND owner_type = 'staff' AND owner_id = %d";
			$args[] = $staff_id;
		} elseif ( $location_id > 0 ) {
			$sql   .= " AND owner_type = 'location' AND owner_id = %d";
			$args[] = $location_id;
		}

		$sql .= ' ORDER BY starts_at_utc ASC';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom plugin table; $sql uses only %i/%d/%s placeholders and every value is bound in $args.
		$results = $wpdb->get_results( $wpdb->prepare( $sql, ...$args ) );

		return is_array( $results ) ? $results : array();
	}

	/**
	 * Remove a blocked range by ID regardless of who owns it (admin calendar).
	 */
	public function delete_blocked( int $id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return false !== $wpdb->delete(
			$this->table(),
			array(
				'id'             => $id,
				'exception_type' => 'blocked',
			),
			array( '%d', '%s' )
		);
	}

	public function delete_global( int $id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return false !== $wpdb->delete(
			$this->table(),
			array(
				'id'         => $id,
				'owner_type' => 'global',
			),
			array( '%d', '%s' )
		);
	}

	/**
	 * @return object[]
	 */
	private function get_for_owner( string $owner_type, ?int $owner_id ): array {
		global $wpdb;

		if ( 'global' === $owner_type ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
			$results = $wpdb->get_results(
				$wpdb->prepare( "SELECT * FROM %i WHERE owner_type = 'global' AND owner_id IS NULL ORDER BY starts_at_utc DESC", $this->table() )
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
			$results = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE owner_type = %s AND owner_id = %d ORDER BY starts_at_utc DESC',
					$this->table(),
					$owner_type,
					$owner_id
				)
			);
		}

		return is_array( $results ) ? $results : array();
	}
}

