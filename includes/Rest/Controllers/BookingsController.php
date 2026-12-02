<?php
/**
 * Public booking submission REST endpoint.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Rest\Controllers;

use AmtekBooking\Database\Repositories\BookingRepository;
use AmtekBooking\Domain\Booking\BookingService;
use AmtekBooking\Domain\Customer\CustomerService;
use AmtekBooking\Domain\Payment\PaymentService;
use AmtekBooking\Support\SpamGuard;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BookingsController extends BaseController {

	public function register(): void {
		register_rest_route(
			$this->namespace(),
			'/bookings',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'create_booking' ),
				'permission_callback' => array( $this, 'require_logged_in' ),
			)
		);
	}

	public function require_logged_in(): bool {
		return is_user_logged_in();
	}

	public function create_booking( WP_REST_Request $request ) {
		$guard = SpamGuard::assert_allowed( 'booking', $request );
		if ( is_wp_error( $guard ) ) {
			return $this->error( $guard->get_error_message(), (int) ( $guard->get_error_data()['status'] ?? 422 ) );
		}
		SpamGuard::hit( 'booking' );

		$customer = ( new CustomerService() )->get_or_create_for_current_user();
		if ( ! $customer ) {
			return $this->error( __( 'You must be logged in to book.', 'appointdash' ), 401 );
		}

		$service_id = $this->get_int_param( $request, 'service_id' );
		$payments   = PaymentService::make();

		// No hard block when "Require payment when booking" is on but no gateway is available:
		// the setting highlights Pay now, it never removes Pay later, so a booking the customer
		// intends to settle afterwards must still be creatable.

		$payload = array(
			'service_id'        => $service_id,
			'staff_id'          => $this->get_int_param( $request, 'staff_id' ),
			'location_id'       => $this->get_int_param( $request, 'location_id' ),
			'customer_id'       => (int) $customer->id,
			'starts_at_utc'     => $this->get_string_param( $request, 'starts_at_utc' ),
			'customer_timezone' => $this->get_string_param( $request, 'timezone', wp_timezone_string() ),
			'customer_note'     => sanitize_textarea_field( (string) $request->get_param( 'customer_note' ) ),
		);

		// Which length the customer chose, when the service offers more than one. The
		// option is looked up against this service, so a wrong id simply prices nothing.
		$duration_id = $this->get_int_param( $request, 'duration_id' );
		if ( $duration_id > 0 ) {
			$payload['duration_id'] = $duration_id;
		}


		// Places in a group session. Clamped server-side against the service's own
		// limit, so the request only ever asks — it never decides.
		$seats = $this->get_int_param( $request, 'seats' );
		if ( $seats > 1 ) {
			$payload['seats'] = $seats;
		}


		$result = ( BookingService::make() )->create( $payload );

		if ( ! $result['success'] ) {
			return $this->error( implode( ' ', $result['errors'] ?? array() ), 422 );
		}

		$response = array(
			'booking_id' => $result['booking_id'],
			'status'     => $result['status'] ?? 'pending',
		);

		if ( ! empty( $result['warnings'] ) ) {
			$response['warnings'] = (array) $result['warnings'];
		}


		$booking_id = (int) ( $result['booking_id'] ?? 0 );
		if ( $booking_id > 0 ) {
			$booking   = ( new BookingRepository() )->find( $booking_id );
			$remaining = $payments->remaining_balance( $booking_id );
			$gateways  = $payments->available_online_gateways();
			$can_pay   = $remaining > 0.01 && ! empty( $gateways );
			$required  = $payments->is_customer_payment_required();
			$charge    = $can_pay ? $payments->describe_next_charge( $booking_id ) : null;
			$response['payment'] = array(
				'remaining_balance'  => $remaining,
				'price_amount'       => $booking && null !== $booking->price_amount ? (float) $booking->price_amount : null,
				'price_currency'     => $booking ? (string) ( $booking->price_currency ?? '' ) : '',
				'can_pay'            => $can_pay,
				'required'           => $required,
				'must_redirect'      => $required && $can_pay,
				'gateways'           => $gateways,
				'next_charge_amount' => $charge ? $charge['amount'] : null,
				'is_deposit_charge'  => $charge ? $charge['is_deposit'] : false,
				'deposit_available'  => $charge ? $charge['deposit_available'] : false,
			);
		}

		return $this->success( $response, 201 );
	}
}
