<?php
/**
 * Reminder email cron handler.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Core;

use AmtekBooking\Database\Repositories\BookingRepository;
use AmtekBooking\Database\Repositories\CustomerRepository;
use AmtekBooking\Database\Repositories\NotificationLogRepository;
use AmtekBooking\Database\Repositories\ServiceRepository;
use AmtekBooking\Database\Repositories\SettingsRepository;
use AmtekBooking\Database\Repositories\StaffRepository;
use AmtekBooking\Domain\Notification\EmailService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Cron {

	public const REMINDER_HOOK = 'appointdash_send_appointment_reminders';


	public function register(): void {
		add_action( self::REMINDER_HOOK, array( $this, 'send_reminders' ) );

		if ( ! wp_next_scheduled( self::REMINDER_HOOK ) ) {
			wp_schedule_event( time(), 'hourly', self::REMINDER_HOOK );
		}


		add_action( 'appointdash_deactivate', array( $this, 'unschedule' ) );
	}

	public function unschedule(): void {
		$hooks = array( self::REMINDER_HOOK );
		foreach ( $hooks as $hook ) {
			$timestamp = wp_next_scheduled( $hook );
			if ( $timestamp ) {
				wp_unschedule_event( $timestamp, $hook );
			}
		}
	}


	public function send_reminders(): void {
		$settings = new SettingsRepository();
		$hours    = (int) $settings->get( 'reminder_hours_before', 24 );
		if ( $hours <= 0 ) {
			return;
		}

		$bookings = ( new BookingRepository() )->get_confirmed_needing_reminder( $hours, 'appointment_reminder' );
		$email    = new EmailService();
		$services = new ServiceRepository();
		$staff    = new StaffRepository();
		$customers = new CustomerRepository();
		$nlog     = new NotificationLogRepository();

		foreach ( $bookings as $booking ) {
			$service  = $services->find( (int) $booking->service_id );
			$member   = $staff->find( (int) $booking->staff_id );
			$customer = $customers->find( (int) $booking->customer_id );

			if ( ! $service || ! $member || ! $customer ) {
				continue;
			}

			$booking_id = (int) $booking->id;

			$email->send_template(
				'appointment_reminder',
				$customer->email,
				$email->booking_placeholders( $booking, $service, $member, $customer ),
				$booking_id
			);

			// Always mark after one attempt so email-off / SMS-skip paths cannot hourly-spam.
			$nlog->mark_reminder_processed( $booking_id, 'appointment_reminder' );
		}
	}
}
