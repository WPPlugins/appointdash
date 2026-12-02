<?php
/**
 * CSV import job logging.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Database\Repositories;

use AmtekBooking\Database\Repository;
use AmtekBooking\Database\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ImportJobRepository extends Repository {

	protected function table(): string {
		return Schema::table_name( 'import_jobs' );
	}

	/**
	 * @param array<string,mixed> $data Job fields.
	 */
	public function create( array $data ): int {
		return $this->insert(
			array(
				'import_type'     => (string) $data['import_type'],
				'filename'        => $data['filename'] ?? null,
				'status'          => (string) ( $data['status'] ?? 'completed' ),
				'total_rows'      => (int) ( $data['total_rows'] ?? 0 ),
				'successful_rows' => (int) ( $data['successful_rows'] ?? 0 ),
				'failed_rows'     => (int) ( $data['failed_rows'] ?? 0 ),
				'error_log'       => isset( $data['error_log'] ) ? wp_json_encode( $data['error_log'] ) : null,
				'created_by'      => (int) ( $data['created_by'] ?? get_current_user_id() ),
				'created_at_utc'  => $this->now_utc(),
			),
			array( '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%d', '%s' )
		);
	}

	/**
	 * @return object[]
	 */
	public function recent( int $limit = 20 ): array {
		global $wpdb;

		$limit = max( 1, min( 100, $limit ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$results = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i ORDER BY id DESC LIMIT %d',
				$this->table(),
				$limit
			)
		);

		return is_array( $results ) ? $results : array();
	}
}

