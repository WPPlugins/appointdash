<?php
/**
 * Availability REST endpoint.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Rest\Controllers;

use AmtekBooking\Core\Capabilities;
use AmtekBooking\Database\Repositories\BookingRepository;
use AmtekBooking\Database\Repositories\CustomerRepository;
use AmtekBooking\Domain\Availability\AvailabilityService;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AvailabilityController extends BaseController {

	public function register(): void {
		register_rest_route(
			$this->namespace(),
			'/availability',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_availability' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	public function get_availability( WP_REST_Request $request ) {
		$service_id  = $this->get_int_param( $request, 'service_id' );
		$staff_id    = $this->get_int_param( $request, 'staff_id' );
		$location_id = $this->get_int_param( $request, 'location_id' );
		$date_from   = $this->get_string_param( $request, 'date_from', $this->get_string_param( $request, 'date' ) );
		$date_to     = $this->get_string_param( $request, 'date_to', $date_from );
		$timezone    = $this->get_string_param( $request, 'timezone', wp_timezone_string() );

		if ( $service_id <= 0 || $staff_id <= 0 || '' === $date_from ) {
			return $this->error( __( 'service_id, staff_id, and date are required.', 'appointdash' ) );
		}

		// Freeing a booking's own slot reveals when it is, so only someone who may
		// change that booking can ask for it. Anyone else gets the plain public slots.
		$exclude_booking_id = $this->get_int_param( $request, 'exclude_booking_id' );
		if ( $exclude_booking_id > 0 && ! $this->can_exclude_booking( $exclude_booking_id ) ) {
			$exclude_booking_id = 0;
		}
		// Opt-in: portal reschedule omits the current start; admin edit keeps it selectable.
		$omit_excluded_start = $exclude_booking_id > 0 && (bool) $this->get_int_param( $request, 'omit_excluded_start' );
		// Admin edit/create may need past slots; never expose this to public callers.
		$allow_past = (bool) $this->get_int_param( $request, 'allow_past' ) && current_user_can( 'appointdash_manage_bookings' );

		$slots = ( new AvailabilityService() )->get_available_slots(
			array(
				'service_id'          => $service_id,
				'staff_id'            => $staff_id,
				'location_id'         => $location_id,
				'date_from'           => $date_from,
				'date_to'             => $date_to,
				'timezone'            => $timezone,
				'exclude_booking_id'  => $exclude_booking_id,
				'omit_excluded_start' => $omit_excluded_start,
				'allow_past'          => $allow_past,
				// A longer choice of the same service needs a longer opening, so the
				// picker has to search at the length the customer actually picked.
				'duration_minutes'    => $this->duration_for( $service_id, $request ),
			)
		);

		return $this->success( array( 'slots' => $slots ) );
	}

	/**
	 * Whether the current user may treat this booking's slot as free.
	 *
	 * Booking managers may for any booking. An agent may for a booking assigned
	 * to them. A customer may for their own booking (portal reschedule).
	 */
	private function can_exclude_booking( int $booking_id ): bool {
		if ( current_user_can( 'appointdash_manage_bookings' ) ) {
			return true;
		}

		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) {
			return false;
		}

		$booking = ( new BookingRepository() )->find( $booking_id );
		if ( ! $booking ) {
			return false;
		}

		if ( current_user_can( 'appointdash_view_own_bookings' ) ) {
			$staff_id = Capabilities::current_staff_id();
			if ( null !== $staff_id && (int) $booking->staff_id === $staff_id ) {
				return true;
			}
		}

		$customer = ( new CustomerRepository() )->find_by_wp_user_id( $user_id );

		return $customer && (int) $booking->customer_id === (int) $customer->id;
	}

	/**
	 * Length to search at: the chosen duration option, else an explicit override,
	 * else zero, which leaves the service's own duration in charge.
	 */
	private function duration_for( int $service_id, WP_REST_Request $request ): int {
		$duration_id = $this->get_int_param( $request, 'duration_id' );


		return max( 0, $this->get_int_param( $request, 'duration_minutes' ) );
	}
}
