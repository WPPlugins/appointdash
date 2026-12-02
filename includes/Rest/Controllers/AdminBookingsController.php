<?php
/**
 * Admin booking management REST endpoints.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Rest\Controllers;

use AmtekBooking\Database\Repositories\BookingRepository;
use AmtekBooking\Database\Repositories\CustomerRepository;
use AmtekBooking\Database\Repositories\ServiceRepository;
use AmtekBooking\Database\Repositories\StaffRepository;
use AmtekBooking\Domain\Booking\BookingService;
use AmtekBooking\Support\DateTime as DateTimeHelper;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AdminBookingsController extends BaseController {

	public function register(): void {
		$routes = array(
			array( 'bookings/(?P<id>\d+)/approve', 'approve', 'POST' ),
			array( 'bookings/(?P<id>\d+)/reject', 'reject', 'POST' ),
			array( 'bookings/(?P<id>\d+)', 'delete_booking', 'DELETE' ),
		);

		foreach ( $routes as $route ) {
			register_rest_route(
				$this->namespace(),
				'/admin/' . $route[0],
				array(
					'methods'             => $route[2],
					'callback'            => array( $this, $route[1] ),
					'permission_callback' => array( $this, 'can_manage_bookings' ),
				)
			);
		}
	}

	public function can_manage_bookings(): bool {
		return current_user_can( 'appointdash_manage_bookings' ) || current_user_can( 'appointdash_view_own_bookings' );
	}

	private function get_scoped_booking( int $booking_id ): ?object {
		$booking = ( new BookingRepository() )->find( $booking_id );
		if ( ! $booking ) {
			return null;
		}

		if ( current_user_can( 'appointdash_manage_bookings' ) ) {
			return $booking;
		}

		if ( current_user_can( 'appointdash_view_own_bookings' ) ) {
			$staff = ( new StaffRepository() )->find_by_wp_user_id( get_current_user_id() );
			if ( $staff && (int) $booking->staff_id === (int) $staff->id ) {
				return $booking;
			}
		}

		return null;
	}

	public function approve( WP_REST_Request $request ) {
		if ( ! current_user_can( 'appointdash_manage_bookings' ) ) {
			return $this->error( __( 'Permission denied.', 'appointdash' ), 403 );
		}

		$booking_id = (int) $request->get_param( 'id' );
		$result     = ( BookingService::make() )->approve( $booking_id, get_current_user_id() );

		if ( ! $result['success'] ) {
			return $this->error( implode( ' ', $result['errors'] ?? array() ), 422 );
		}

		return $this->success( array( 'approved' => true ) );
	}

	public function reject( WP_REST_Request $request ) {
		if ( ! current_user_can( 'appointdash_manage_bookings' ) ) {
			return $this->error( __( 'Permission denied.', 'appointdash' ), 403 );
		}

		$booking_id = (int) $request->get_param( 'id' );
		$result     = ( BookingService::make() )->reject(
			$booking_id,
			get_current_user_id(),
			sanitize_textarea_field( (string) $request->get_param( 'note' ) )
		);

		if ( ! $result['success'] ) {
			return $this->error( implode( ' ', $result['errors'] ?? array() ), 422 );
		}

		return $this->success( array( 'rejected' => true ) );
	}

	public function delete_booking( WP_REST_Request $request ) {
		if ( ! current_user_can( 'appointdash_manage_bookings' ) ) {
			return $this->error( __( 'Permission denied.', 'appointdash' ), 403 );
		}

		$booking_id = (int) $request->get_param( 'id' );
		$result     = ( BookingService::make() )->archive( $booking_id, get_current_user_id() );

		if ( ! $result['success'] ) {
			return $this->error( implode( ' ', $result['errors'] ?? array() ), 422 );
		}

		return $this->success( array( 'archived' => true ) );
	}
}
