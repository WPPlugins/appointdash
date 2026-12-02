<?php
/**
 * Activity log data access (Milestone 08 Phase 8.7).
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

final class ActivityLogRepository {

	private function table(): string {
		return Schema::table_name( 'activity_log' );
	}

	/**
	 * @param array{actor_user_id?:int,actor_role?:string,action:string,object_type?:string,object_id?:int,summary:string,meta?:array<string,mixed>} $data
	 */
	public function insert( array $data ): int {
		global $wpdb;

		$meta = $data['meta'] ?? null;
		$meta_json = null;
		if ( is_array( $meta ) && ! empty( $meta ) ) {
			$encoded = wp_json_encode( $meta );
			$meta_json = is_string( $encoded ) ? $encoded : null;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			$this->table(),
			array(
				'actor_user_id'  => (int) ( $data['actor_user_id'] ?? 0 ),
				'actor_role'     => (string) ( $data['actor_role'] ?? '' ),
				'action'         => (string) $data['action'],
				'object_type'    => (string) ( $data['object_type'] ?? '' ),
				'object_id'      => (int) ( $data['object_id'] ?? 0 ),
				'summary'        => (string) $data['summary'],
				'meta_json'      => $meta_json,
				'created_at_utc' => DateTimeHelper::now_utc(),
			),
			array( '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
		);

		return (int) $wpdb->insert_id;
	}

	/**
	 * @return object[]
	 */
	public function recent( int $limit = 50, int $offset = 0 ): array {
		global $wpdb;

		$limit  = max( 1, min( 200, $limit ) );
		$offset = max( 0, $offset );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$results = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i ORDER BY created_at_utc DESC, id DESC LIMIT %d OFFSET %d',
				$this->table(),
				$limit,
				$offset
			)
		);

		return is_array( $results ) ? $results : array();
	}

	public function count_all(): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $this->table() ) );
	}
}

