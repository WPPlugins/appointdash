<?php
/**
 * Records admin / manager / agent actions (Milestone 08 Phase 8.7).
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Domain\Activity;

use AmtekBooking\Core\Capabilities;
use AmtekBooking\Database\Repositories\ActivityLogRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ActivityLogger {

	public function register(): void {
		add_action( 'appointdash_after_booking_created', array( $this, 'on_booking_created' ), 20, 2 );
		add_action( 'appointdash_after_booking_confirmed', array( $this, 'on_booking_confirmed' ), 20, 1 );
		add_action( 'appointdash_after_booking_cancelled', array( $this, 'on_booking_cancelled' ), 20, 1 );
		add_action( 'appointdash_after_booking_rejected', array( $this, 'on_booking_rejected' ), 20, 1 );
		add_action( 'appointdash_after_booking_archived', array( $this, 'on_booking_archived' ), 20, 1 );
		add_action( 'appointdash_after_booking_updated', array( $this, 'on_booking_updated' ), 20, 2 );
		add_action( 'appointdash_activity_log', array( $this, 'on_generic' ), 10, 1 );
	}

	/**
	 * @param array{action:string,object_type?:string,object_id?:int,summary:string,meta?:array<string,mixed>,actor_user_id?:int} $payload
	 */
	public function on_generic( array $payload ): void {
		if ( empty( $payload['action'] ) || empty( $payload['summary'] ) ) {
			return;
		}
		$this->write(
			(string) $payload['action'],
			(string) ( $payload['object_type'] ?? '' ),
			(int) ( $payload['object_id'] ?? 0 ),
			(string) $payload['summary'],
			is_array( $payload['meta'] ?? null ) ? $payload['meta'] : array(),
			isset( $payload['actor_user_id'] ) ? (int) $payload['actor_user_id'] : null
		);
	}

	/**
	 * @param array<string,mixed> $booking_data
	 */
	public function on_booking_created( int $booking_id, array $booking_data = array() ): void {
		$this->write(
			'booking.created',
			'booking',
			$booking_id,
			sprintf(
				/* translators: %d: booking ID */
				__( 'Booking #%d created', 'appointdash' ),
				$booking_id
			),
			array(
				'status'     => (string) ( $booking_data['status'] ?? '' ),
				'service_id' => (int) ( $booking_data['service_id'] ?? 0 ),
				'staff_id'   => (int) ( $booking_data['staff_id'] ?? 0 ),
			)
		);
	}

	public function on_booking_confirmed( int $booking_id ): void {
		$this->write(
			'booking.confirmed',
			'booking',
			$booking_id,
			sprintf(
				/* translators: %d: booking ID */
				__( 'Booking #%d confirmed', 'appointdash' ),
				$booking_id
			)
		);
	}

	public function on_booking_cancelled( int $booking_id ): void {
		$this->write(
			'booking.cancelled',
			'booking',
			$booking_id,
			sprintf(
				/* translators: %d: booking ID */
				__( 'Booking #%d cancelled', 'appointdash' ),
				$booking_id
			)
		);
	}

	public function on_booking_rejected( int $booking_id ): void {
		$this->write(
			'booking.rejected',
			'booking',
			$booking_id,
			sprintf(
				/* translators: %d: booking ID */
				__( 'Booking #%d rejected', 'appointdash' ),
				$booking_id
			)
		);
	}

	public function on_booking_archived( int $booking_id ): void {
		$this->write(
			'booking.archived',
			'booking',
			$booking_id,
			sprintf(
				/* translators: %d: booking ID */
				__( 'Booking #%d archived', 'appointdash' ),
				$booking_id
			)
		);
	}

	public function on_booking_updated( int $booking_id, string $old_status = '' ): void {
		$this->write(
			'booking.updated',
			'booking',
			$booking_id,
			sprintf(
				/* translators: %d: booking ID */
				__( 'Booking #%d updated', 'appointdash' ),
				$booking_id
			),
			array( 'old_status' => $old_status )
		);
	}

	/**
	 * @param array<string,mixed> $meta
	 */
	private function write(
		string $action,
		string $object_type,
		int $object_id,
		string $summary,
		array $meta = array(),
		?int $actor_user_id = null
	): void {
		$user_id = null !== $actor_user_id ? $actor_user_id : get_current_user_id();
		( new ActivityLogRepository() )->insert(
			array(
				'actor_user_id' => $user_id,
				'actor_role'    => self::role_label( $user_id ),
				'action'        => $action,
				'object_type'   => $object_type,
				'object_id'     => $object_id,
				'summary'       => $summary,
				'meta'          => $meta,
			)
		);
	}

	private static function role_label( int $user_id ): string {
		if ( $user_id <= 0 ) {
			return 'system';
		}

		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return 'unknown';
		}

		$roles = (array) $user->roles;
		if ( in_array( 'administrator', $roles, true ) ) {
			return 'administrator';
		}
		if ( in_array( Capabilities::MANAGER_ROLE, $roles, true ) ) {
			return 'manager';
		}
		if ( in_array( Capabilities::STAFF_ROLE, $roles, true ) ) {
			return 'agent';
		}

		return (string) ( $roles[0] ?? 'user' );
	}
}
