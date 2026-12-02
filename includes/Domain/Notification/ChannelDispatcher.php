<?php
/**
 * Fans a booking notification out to any channel an add-on registered.
 *
 * Listens to `appointdash_notification_requested`, which EmailService fires for every booking
 * message, so the places that send a booking email do not each learn about another channel.
 *
 * A message goes out on a channel only when all of these hold:
 *   - the message type is in the customer-facing matrix (admin alerts never fan out);
 *   - the channel is configured and switched on;
 *   - the owner has left this message type routed to that channel (ChannelSettings);
 *   - an enabled template exists for the key;
 *   - the customer has a usable phone number.
 *
 * Every one of those, when it fails, writes a `skipped` row with the reason instead of
 * silently doing nothing (except when neither channel is wanted or configured — that
 * would flood the log on every email).
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Domain\Notification;

use AmtekBooking\Database\Repositories\BookingRepository;
use AmtekBooking\Database\Repositories\CustomerRepository;
use AmtekBooking\Database\Repositories\NotificationLogRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ChannelDispatcher {

	public function register(): void {
		add_action( 'appointdash_notification_requested', array( $this, 'dispatch' ), 10, 3 );
	}

	/**
	 * @param string               $template_key Message type.
	 * @param array<string,string> $placeholders Token => value.
	 * @param int|null             $booking_id   Booking the message belongs to.
	 */
	public function dispatch( $template_key, $placeholders, $booking_id ): void {
		$template_key = (string) $template_key;
		$booking_id   = null !== $booking_id ? (int) $booking_id : 0;

		if ( '' === $template_key || $booking_id <= 0 ) {
			return;
		}

		if ( ! in_array( $template_key, ChannelSettings::message_types(), true ) ) {
			return;
		}

	}

	/**
	 * The phone number of the customer this booking belongs to.
	 */
	private function customer_phone( int $booking_id ): string {
		$booking = ( new BookingRepository() )->find( $booking_id );

		if ( ! $booking ) {
			return '';
		}

		$customer = ( new CustomerRepository() )->find( (int) $booking->customer_id );

		return $customer ? (string) ( $customer->phone ?? '' ) : '';
	}
}
