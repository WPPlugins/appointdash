<?php
/**
 * Payment transaction data access.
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

final class PaymentRepository extends Repository {

	/**
	 * What a payment row is paying for. `booking` keeps booking_id populated.
	 */
	public const CONTEXT_BOOKING = 'booking';

	protected function table(): string {
		return Schema::table_name( 'payments' );
	}

	/**
	 * @param array<string,mixed> $data Payment fields.
	 */
	public function create( array $data ): int {
		$now = $this->now_utc();

		return $this->insert(
			array(
				'booking_id'           => (int) ( $data['booking_id'] ?? 0 ),
				'parent_payment_id'    => $data['parent_payment_id'] ?? null,
				'context_type'         => (string) ( $data['context_type'] ?? self::CONTEXT_BOOKING ),
				'context_id'           => (int) ( $data['context_id'] ?? ( $data['booking_id'] ?? 0 ) ),
				'gateway'              => (string) $data['gateway'],
				'type'                 => (string) ( $data['type'] ?? 'payment' ),
				'status'               => (string) ( $data['status'] ?? 'pending' ),
				'amount'               => (float) $data['amount'],
				'currency'             => (string) ( $data['currency'] ?? 'USD' ),
				'external_id'          => $data['external_id'] ?? null,
				'external_customer_id' => $data['external_customer_id'] ?? null,
				'checkout_url'         => $data['checkout_url'] ?? null,
				'meta'                 => isset( $data['meta'] ) ? wp_json_encode( $data['meta'] ) : null,
				'created_by'           => $data['created_by'] ?? null,
				'created_at_utc'       => $now,
				'updated_at_utc'       => $now,
			),
			array( '%d', '%d', '%s', '%d', '%s', '%s', '%s', '%f', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
		);
	}

	/**
	 * @param array<string,mixed> $data Fields to update (status/external_id/checkout_url/meta).
	 */
	public function update_payment( int $id, array $data ): bool {
		$columns = array();
		$values  = array();
		$formats = array();

		$map = array(
			'status'               => '%s',
			'external_id'          => '%s',
			'external_customer_id' => '%s',
			'checkout_url'         => '%s',
			'amount'               => '%f',
		);

		foreach ( $map as $key => $format ) {
			if ( array_key_exists( $key, $data ) ) {
				$columns[ $key ] = $data[ $key ];
				$formats[]       = $format;
			}
		}

		if ( array_key_exists( 'meta', $data ) ) {
			$columns['meta'] = wp_json_encode( $data['meta'] );
			$formats[]       = '%s';
		}

		if ( empty( $columns ) ) {
			return false;
		}

		$columns['updated_at_utc'] = $this->now_utc();
		$formats[]                 = '%s';

		return $this->update( $id, $columns, $formats );
	}

	/**
	 * @return object[]
	 */
	public function for_booking( int $booking_id ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$results = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE booking_id = %d ORDER BY id ASC',
				$this->table(),
				$booking_id
			)
		);

		return is_array( $results ) ? $results : array();
	}


	/**
	 * @return object|null
	 */
	public function find_by_external_id( string $gateway, string $external_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE gateway = %s AND external_id = %s LIMIT 1',
				$this->table(),
				$gateway,
				$external_id
			)
		);
	}

	/**
	 * Find a payment whose stored meta references this gateway payment intent/charge id
	 * (used by webhook handlers that only receive the intent id, not our internal payment id).
	 *
	 * @return object|null
	 */
	public function find_by_meta_payment_intent( string $gateway, string $payment_intent_id ) {
		global $wpdb;

		if ( '' === $payment_intent_id ) {
			return null;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE gateway = %s AND meta LIKE %s ORDER BY id DESC LIMIT 1',
				$this->table(),
				$gateway,
				'%' . $wpdb->esc_like( $payment_intent_id ) . '%'
			)
		);
	}

	/**
	 * Sum of successfully captured payment/deposit/balance amounts for a booking (excludes refund-type rows).
	 *
	 * Includes rows later marked 'refunded'/'partially_refunded' — that status only records that a
	 * subsequent refund happened against this capture; the amount was still captured. The actual
	 * refunded amount is tracked separately by refund-type rows and subtracted via refunded_total().
	 */
	public function paid_total( int $booking_id ): float {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$total = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT SUM(amount) FROM %i
				WHERE booking_id = %d AND type != 'refund'
				AND status IN ('succeeded', 'refunded', 'partially_refunded')",
				$this->table(),
				$booking_id
			)
		);

		return null !== $total ? (float) $total : 0.0;
	}

	/**
	 * Sum of succeeded refund amounts for a booking.
	 */
	public function refunded_total( int $booking_id ): float {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$total = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT SUM(amount) FROM %i
				WHERE booking_id = %d AND status = 'succeeded' AND type = 'refund'",
				$this->table(),
				$booking_id
			)
		);

		return null !== $total ? (float) $total : 0.0;
	}
}

