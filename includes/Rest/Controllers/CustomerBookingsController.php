<?php
/**
 * Customer portal booking REST endpoints.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Rest\Controllers;

use AmtekBooking\Database\Repositories\BookingRepository;
use AmtekBooking\Database\Repositories\CustomerRepository;
use AmtekBooking\Database\Repositories\LocationRepository;
use AmtekBooking\Database\Repositories\ServiceRepository;
use AmtekBooking\Database\Repositories\StaffRepository;
use AmtekBooking\Domain\Booking\BookingService;
use AmtekBooking\Domain\Payment\PaymentService;
use AmtekBooking\Support\DateTime as DateTimeHelper;
use AmtekBooking\Support\SpamGuard;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CustomerBookingsController extends BaseController {

	public function register(): void {
		register_rest_route(
			$this->namespace(),
			'/customer/bookings',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'list_bookings' ),
				'permission_callback' => array( $this, 'require_logged_in' ),
			)
		);

		register_rest_route(
			$this->namespace(),
			'/customer/bookings/(?P<id>\d+)/cancel',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'cancel_booking' ),
				'permission_callback' => array( $this, 'require_logged_in' ),
			)
		);

		register_rest_route(
			$this->namespace(),
			'/customer/bookings/(?P<id>\d+)/request-reschedule',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'request_reschedule' ),
				'permission_callback' => array( $this, 'require_logged_in' ),
			)
		);
	}

	public function require_logged_in(): bool {
		return is_user_logged_in();
	}

	protected function get_customer_booking( int $booking_id ): ?object {
		$customer = ( new CustomerRepository() )->find_by_wp_user_id( get_current_user_id() );
		if ( ! $customer ) {
			return null;
		}

		$booking = ( new BookingRepository() )->find( $booking_id );
		if ( ! $booking || (int) $booking->customer_id !== (int) $customer->id ) {
			return null;
		}

		// Archived bookings are admin-only history; hide from the customer portal.
		if ( 'archived' === (string) $booking->status ) {
			return null;
		}

		return $booking;
	}

	public function list_bookings( WP_REST_Request $request ) {
		$customer = ( new CustomerRepository() )->find_by_wp_user_id( get_current_user_id() );
		if ( ! $customer ) {
			return $this->success( array( 'upcoming' => array(), 'past' => array() ) );
		}

		$bookings = ( new BookingRepository() )->search_and_filter(
			array(
				'customer_id'       => (int) $customer->id,
				'exclude_archived'  => true,
			)
		);
		$services = new ServiceRepository();
		$staff     = new StaffRepository();
		$locations = new LocationRepository();
		$payments  = PaymentService::make();
		$gateways = $payments->available_online_gateways();
		$now      = DateTimeHelper::now_utc();

		$upcoming = array();
		$past     = array();

		foreach ( $bookings as $booking ) {
			$service = $services->find( (int) $booking->service_id );
			$member  = $staff->find( (int) $booking->staff_id );
			$tz      = $booking->customer_timezone ?: wp_timezone_string();
			$local   = DateTimeHelper::utc_to_local( $booking->starts_at_utc, $tz );

			$proposed_date = '';
			$proposed_time = '';
			if ( ! empty( $booking->proposed_starts_at_utc ) ) {
				$proposed_local = DateTimeHelper::utc_to_local( (string) $booking->proposed_starts_at_utc, $tz );
				$proposed_date  = substr( $proposed_local, 0, 10 );
				$proposed_time  = DateTimeHelper::format_local_time( $proposed_local );
			}

			$remaining = $payments->remaining_balance( (int) $booking->id );
			$can_pay   = $remaining > 0.01
				&& ! empty( $gateways )
				&& in_array( (string) $booking->status, array( 'pending', 'confirmed' ), true );
			$payment_required = $payments->is_customer_payment_required();
			$next_charge       = $can_pay ? $payments->describe_next_charge( (int) $booking->id ) : null;

			// Everything the portal's Details view shows, so it never has to guess or
			// make a second round trip per booking.

			$location = ! empty( $booking->location_id ) ? $locations->find( (int) $booking->location_id ) : null;
			$ends_local = DateTimeHelper::utc_to_local( (string) $booking->ends_at_utc, $tz );

			$item = array(
				'id'                   => (int) $booking->id,
				'reference'            => strtoupper( substr( (string) $booking->public_uuid, 0, 8 ) ),
				'location_name'        => $location ? (string) $location->name : '',
				'end_time'             => DateTimeHelper::format_local_time( $ends_local ),
				'duration_minutes'     => (int) $booking->duration_minutes,
				'seats'                => max( 1, (int) ( $booking->seats ?? 1 ) ),
				'customer_note'        => (string) ( $booking->customer_note ?? '' ),
				'public_uuid'          => (string) $booking->public_uuid,
				'status'               => (string) $booking->status,
				'payment_status'       => (string) ( $booking->payment_status ?? '' ),
				'price_amount'         => null !== $booking->price_amount ? (float) $booking->price_amount : null,
				'price_currency'       => (string) ( $booking->price_currency ?? '' ),
				'remaining_balance'    => $remaining,
				'can_pay'              => $can_pay,
				'payment_required'     => $payment_required && $can_pay,
				'payment_gateways'     => $can_pay ? $gateways : array(),
				// Next click charges this amount; when deposit_available, a "pay in full instead"
				// option (see /pay's "full" param) should also be offered next to it.
				'next_charge_amount'   => $next_charge ? $next_charge['amount'] : null,
				'is_deposit_charge'    => $next_charge ? $next_charge['is_deposit'] : false,
				'deposit_available'    => $next_charge ? $next_charge['deposit_available'] : false,
				'service_id'           => (int) $booking->service_id,
				'staff_id'             => (int) $booking->staff_id,
				'location_id'          => (int) ( $booking->location_id ?? 0 ),
				'service_name'         => $service ? (string) $service->name : '',
				'staff_name'           => $member ? (string) $member->display_name : '',
				'date'                 => substr( $local, 0, 10 ),
				'time'                 => DateTimeHelper::format_local_time( $local ),
				'starts_at_utc'        => (string) $booking->starts_at_utc,
				'customer_timezone'    => (string) $tz,
				'reschedule_requested' => ! empty( $booking->reschedule_requested_at_utc ),
				'proposed_date'        => $proposed_date,
				'proposed_time'        => $proposed_time,
			);

			if ( $booking->starts_at_utc >= $now && in_array( $booking->status, array( 'pending', 'confirmed' ), true ) ) {
				$upcoming[] = $item;
			} else {
				$past[] = $item;
			}
		}

		// Soonest upcoming first so "Your next appointment" is the earliest slot.
		usort(
			$upcoming,
			static function ( array $a, array $b ): int {
				return strcmp( (string) $a['starts_at_utc'], (string) $b['starts_at_utc'] );
			}
		);

		// Most recent past first.
		usort(
			$past,
			static function ( array $a, array $b ): int {
				return strcmp( (string) $b['starts_at_utc'], (string) $a['starts_at_utc'] );
			}
		);

		return $this->success( array( 'upcoming' => $upcoming, 'past' => $past ) );
	}

	public function cancel_booking( WP_REST_Request $request ) {
		$booking_id = (int) $request->get_param( 'id' );
		$booking    = $this->get_customer_booking( $booking_id );

		if ( ! $booking ) {
			return $this->error( __( 'Booking not found.', 'appointdash' ), 404 );
		}

		$result = ( BookingService::make() )->cancel(
			$booking_id,
			get_current_user_id(),
			sanitize_textarea_field( (string) $request->get_param( 'reason' ) ),
			true
		);

		if ( ! $result['success'] ) {
			return $this->error( implode( ' ', $result['errors'] ?? array() ), 422 );
		}

		return $this->success( array( 'cancelled' => true ) );
	}


	public function request_reschedule( WP_REST_Request $request ) {
		$guard = SpamGuard::assert_allowed( 'reschedule', $request );
		if ( is_wp_error( $guard ) ) {
			return $this->error( $guard->get_error_message(), (int) ( $guard->get_error_data()['status'] ?? 422 ) );
		}
		SpamGuard::hit( 'reschedule' );

		$booking_id = (int) $request->get_param( 'id' );
		$booking    = $this->get_customer_booking( $booking_id );

		if ( ! $booking ) {
			return $this->error( __( 'Booking not found.', 'appointdash' ), 404 );
		}

		$starts_at_utc = sanitize_text_field( (string) $request->get_param( 'starts_at_utc' ) );
		$result        = ( BookingService::make() )->request_reschedule( $booking_id, $starts_at_utc );

		if ( ! $result['success'] ) {
			return $this->error( implode( ' ', $result['errors'] ?? array() ), 422 );
		}

		return $this->success(
			array(
				'requested'     => true,
				'auto_approved' => ! empty( $result['auto_approved'] ),
			)
		);
	}
}
