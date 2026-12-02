<?php
/**
 * Customer tag data access and tag-map helpers.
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

final class CustomerTagRepository extends Repository {

	protected function table(): string {
		return Schema::table_name( 'customer_tags' );
	}

	private function map_table(): string {
		return Schema::table_name( 'customer_tag_map' );
	}

	/**
	 * @param array<string,mixed> $data Tag fields.
	 */
	public function create( array $data ): int {
		return $this->insert(
			array(
				'name'           => (string) $data['name'],
				'color'          => $data['color'] ?? null,
				'created_at_utc' => $this->now_utc(),
			),
			array( '%s', '%s', '%s' )
		);
	}

	/**
	 * @param array<string,mixed> $data Tag fields.
	 */
	public function update_tag( int $id, array $data ): bool {
		return $this->update(
			$id,
			array(
				'name'  => (string) $data['name'],
				'color' => $data['color'] ?? null,
			),
			array( '%s', '%s' )
		);
	}

	public function name_exists( string $name, int $exclude_id = 0 ): bool {
		global $wpdb;

		$name = trim( $name );
		if ( $exclude_id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
			$found = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT id FROM %i WHERE name = %s AND id != %d LIMIT 1',
					$this->table(),
					$name,
					$exclude_id
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
			$found = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT id FROM %i WHERE name = %s LIMIT 1',
					$this->table(),
					$name
				)
			);
		}

		return ! empty( $found );
	}

	/**
	 * @return object[]
	 */
	public function all_ordered(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$results = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i ORDER BY name ASC', $this->table() )
		);

		return is_array( $results ) ? $results : array();
	}

	/**
	 * @param array<string,mixed> $filters search.
	 * @return object[]
	 */
	public function search_and_filter( array $filters ): array {
		global $wpdb;

		$sql  = 'SELECT * FROM %i';
		$args = array( $this->table() );

		if ( ! empty( $filters['search'] ) ) {
			$sql   .= ' WHERE name LIKE %s';
			$args[] = '%' . $wpdb->esc_like( (string) $filters['search'] ) . '%';
		}

		$sql .= ' ORDER BY name ASC';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- $sql is assembled from the fixed clause templates above and prepared on the next line.
		$results = $wpdb->get_results( $wpdb->prepare( $sql, ...$args ) );

		return is_array( $results ) ? $results : array();
	}

	public function count_customers( int $tag_id ): int {
		global $wpdb;
		$map = $this->map_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE tag_id = %d',
				$map,
				$tag_id
			)
		);
	}

	/**
	 * @param int[] $tag_ids Tag IDs.
	 * @return array<int,int> Customer counts keyed by tag ID.
	 */
	public function get_customer_counts_map( array $tag_ids ): array {
		global $wpdb;

		$tag_ids = array_values( array_filter( array_map( 'absint', $tag_ids ) ) );
		if ( empty( $tag_ids ) ) {
			return array();
		}

		$map          = $this->map_table();
		$placeholders = implode( ',', array_fill( 0, count( $tag_ids ), '%d' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $placeholders is a generated list of %d markers matching the bound ID count; the table and every value are bound.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT tag_id, COUNT(*) AS customer_count
				FROM %i
				WHERE tag_id IN ({$placeholders})
				GROUP BY tag_id",
				$map,
				...$tag_ids
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

		$counts = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$counts[ (int) $row->tag_id ] = (int) $row->customer_count;
			}
		}

		return $counts;
	}

	/**
	 * @return object[]
	 */
	public function get_tags_for_customer( int $customer_id ): array {
		global $wpdb;

		$tags = $this->table();
		$map  = $this->map_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$results = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT t.*
				FROM %i t
				INNER JOIN %i m ON m.tag_id = t.id
				WHERE m.customer_id = %d
				ORDER BY t.name ASC',
				$tags,
				$map,
				$customer_id
			)
		);

		return is_array( $results ) ? $results : array();
	}

	/**
	 * @param int[] $customer_ids Customer IDs.
	 * @return array<int,object[]> Tags keyed by customer ID.
	 */
	public function get_tags_map_for_customers( array $customer_ids ): array {
		global $wpdb;

		$customer_ids = array_values( array_filter( array_map( 'absint', $customer_ids ) ) );
		if ( empty( $customer_ids ) ) {
			return array();
		}

		$tags         = $this->table();
		$map          = $this->map_table();
		$placeholders = implode( ',', array_fill( 0, count( $customer_ids ), '%d' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $placeholders is a generated list of %d markers matching the bound ID count; the table and every value are bound.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT m.customer_id, t.id, t.name, t.color
				FROM %i m
				INNER JOIN %i t ON t.id = m.tag_id
				WHERE m.customer_id IN ({$placeholders})
				ORDER BY t.name ASC",
				$map,
				$tags,
				...$customer_ids
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

		$out = array();
		foreach ( $customer_ids as $id ) {
			$out[ $id ] = array();
		}

		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$cid = (int) $row->customer_id;
				$out[ $cid ][] = (object) array(
					'id'    => (int) $row->id,
					'name'  => (string) $row->name,
					'color' => $row->color,
				);
			}
		}

		return $out;
	}

	/**
	 * Replace a customer's tag assignments.
	 *
	 * @param int[] $tag_ids Tag IDs.
	 */
	public function set_customer_tags( int $customer_id, array $tag_ids ): void {
		global $wpdb;

		$map     = $this->map_table();
		$tag_ids = array_values( array_unique( array_filter( array_map( 'absint', $tag_ids ) ) ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$wpdb->delete( $map, array( 'customer_id' => $customer_id ), array( '%d' ) );

		foreach ( $tag_ids as $tag_id ) {
			if ( ! $this->find( $tag_id ) ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
			$wpdb->insert(
				$map,
				array(
					'customer_id' => $customer_id,
					'tag_id'      => $tag_id,
				),
				array( '%d', '%d' )
			);
		}
	}

	/**
	 * Delete a tag and its map rows.
	 */
	public function delete_tag( int $tag_id ): bool {
		global $wpdb;

		$map = $this->map_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$wpdb->delete( $map, array( 'tag_id' => $tag_id ), array( '%d' ) );

		return $this->delete( $tag_id );
	}
}

