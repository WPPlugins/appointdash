<?php
/**
 * Email template data access.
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

final class EmailTemplateRepository {

	private function table(): string {
		return Schema::table_name( 'email_templates' );
	}

	/**
	 * @return object[]
	 */
	public function all(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$results = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i ORDER BY template_key ASC', $this->table() )
		);

		return is_array( $results ) ? $results : array();
	}

	/**
	 * @return object|null
	 */
	public function find_by_key( string $template_key ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE template_key = %s',
				$this->table(),
				$template_key
			)
		);
	}

	public function update_template( string $template_key, string $subject, string $body, bool $is_enabled ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return false !== $wpdb->update(
			$this->table(),
			array(
				'subject'        => $subject,
				'body'           => $body,
				'is_enabled'     => $is_enabled ? 1 : 0,
				'updated_at_utc' => DateTimeHelper::now_utc(),
			),
			array( 'template_key' => $template_key ),
			array( '%s', '%s', '%d', '%s' ),
			array( '%s' )
		);
	}
}

