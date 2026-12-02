<?php
/**
 * Customer payment checkout REST endpoints (Milestone 05 Pay now).
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Rest\Controllers;

use AmtekBooking\Database\Repositories\BookingRepository;
use AmtekBooking\Database\Repositories\CustomerRepository;
use AmtekBooking\Domain\Payment\PaymentService;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CustomerPaymentsController extends BaseController {

	public function register(): void {
		register_rest_route(
			$this->namespace(),
			'/customer/bookings/(?P<id>\d+)/pay',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'start_pay' ),
				'permission_callback' => array( $this, 'require_logged_in' ),
			)
		);
	}

	public function require_logged_in(): bool {
		return is_user_logged_in();
	}

	public function start_pay( WP_REST_Request $request ) {
		$booking_id = (int) $request->get_param( 'id' );
		$customer   = ( new CustomerRepository() )->find_by_wp_user_id( get_current_user_id() );
		if ( ! $customer ) {
			return $this->error( __( 'Customer profile not found.', 'appointdash' ), 404 );
		}

		$booking = ( new BookingRepository() )->find( $booking_id );
		if ( ! $booking || (int) $booking->customer_id !== (int) $customer->id || 'archived' === (string) $booking->status ) {
			return $this->error( __( 'Booking not found.', 'appointdash' ), 404 );
		}

		if ( ! in_array( (string) $booking->status, array( 'pending', 'confirmed' ), true ) ) {
			return $this->error( __( 'This booking cannot be paid.', 'appointdash' ), 422 );
		}

		$payments = PaymentService::make();
		$gateways = $payments->available_online_gateways();
		if ( empty( $gateways ) ) {
			return $this->error( __( 'Online payments are not available right now.', 'appointdash' ), 422 );
		}

		$gateway_id = sanitize_key( (string) $request->get_param( 'gateway' ) );
		if ( '' === $gateway_id ) {
			$gateway_id = (string) $gateways[0]['id'];
		}

		$allowed = false;
		foreach ( $gateways as $gw ) {
			if ( $gw['id'] === $gateway_id ) {
				$allowed = true;
				break;
			}
		}
		if ( ! $allowed ) {
			return $this->error( __( 'That payment method is not available.', 'appointdash' ), 422 );
		}

		try {
			$result = $payments->start_booking_checkout(
				$booking_id,
				$gateway_id,
				array(
					'created_by' => get_current_user_id(),
					'full'       => (bool) $request->get_param( 'full' ),
				)
			);
		} catch ( \Throwable $e ) {
			return $this->error( $e->getMessage(), 422 );
		}

		if ( empty( $result['checkout_url'] ) ) {
			// Include the gateway's own reason ("You did not provide an API key", "Amount must
			// convert to at least 50 cents", …) — without it a misconfigured gateway is
			// indistinguishable from a transient failure for both the customer and the admin.
			$reason  = trim( (string) ( $result['error'] ?? '' ) );
			$message = __( 'Could not start checkout. Please try again or contact the business.', 'appointdash' );
			if ( '' !== $reason ) {
				$message .= ' (' . $reason . ')';
			}

			return $this->error( $message, 422 );
		}

		return $this->success(
			array(
				'checkout_url' => (string) $result['checkout_url'],
				'payment_id'   => (int) ( $result['payment_id'] ?? 0 ),
				'gateway'      => $gateway_id,
			)
		);
	}
}
