<?php
/**
 * Email sending service.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Domain\Notification;

use AmtekBooking\Database\Repositories\EmailLogRepository;
use AmtekBooking\Database\Repositories\NotificationLogRepository;
use AmtekBooking\Database\Repositories\SettingsRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

final class EmailService {

	private EmailTemplateRenderer $renderer;
	private EmailLogRepository $log;
	private NotificationLogRepository $notification_log;
	private SettingsRepository $settings;

	public function __construct() {
		$this->renderer         = new EmailTemplateRenderer();
		$this->log              = new EmailLogRepository();
		$this->notification_log = new NotificationLogRepository();
		$this->settings         = new SettingsRepository();
	}

	/**
	 * @param array<string,string> $placeholders
	 */
	public function send_template( string $template_key, string $to_email, array $placeholders, ?int $booking_id = null ): bool {
		/**
		 * Every booking notification in the plugin passes through here, so this is where
		 * the other channels are told about it. It fires before the email template is
		 * looked up on purpose: an owner who disables the email copy for a message but
		 * leaves SMS on should still get the text message.
		 *
		 * Channels decide for themselves whether they handle this message type —
		 * SmsNotifier, for instance, only sends the keys that have an SMS template.
		 *
		 * @param string               $template_key Message type.
		 * @param array<string,string> $placeholders Token => value.
		 * @param int|null             $booking_id   Booking the message belongs to.
		 * @param string               $to_email     Email recipient (identifies admin vs customer messages).
		 */
		do_action( 'appointdash_notification_requested', $template_key, $placeholders, $booking_id, $to_email );

		// The owner can route a message type away from email entirely (Phase 7.2).
		// Admin alerts are never in the matrix, so they always send.
		if ( ! ( new ChannelSettings() )->is_enabled( $template_key, ChannelSettings::CHANNEL_EMAIL ) ) {
			$this->notification_log->log_skipped(
				$booking_id,
				ChannelSettings::CHANNEL_EMAIL,
				$template_key,
				$to_email,
				__( 'Email channel is turned off for this message.', 'appointdash' )
			);

			return false;
		}

		$rendered = $this->renderer->render( $template_key, $placeholders );
		if ( ! $rendered ) {
			$this->notification_log->log_skipped(
				$booking_id,
				ChannelSettings::CHANNEL_EMAIL,
				$template_key,
				$to_email,
				__( 'No email template for this message.', 'appointdash' )
			);

			return false;
		}

		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		$from    = $this->settings->get( 'business_email', get_option( 'admin_email' ) );
		if ( $from ) {
			$business = $this->settings->get( 'business_name', get_bloginfo( 'name' ) );
			$headers[] = 'From: ' . $business . ' <' . $from . '>';
		}

		$sent = wp_mail( $to_email, $rendered['subject'], wpautop( $rendered['body'] ), $headers );

		if ( $sent ) {
			$this->log->log_sent( $booking_id, $template_key, $to_email );
			$this->notification_log->log_sent( $booking_id, ChannelSettings::CHANNEL_EMAIL, $template_key, $to_email );
		} else {
			$this->log->log_failed( $booking_id, $template_key, $to_email, 'wp_mail returned false' );
			$this->notification_log->log_failed(
				$booking_id,
				ChannelSettings::CHANNEL_EMAIL,
				$template_key,
				$to_email,
				'wp_mail returned false'
			);
		}

		return $sent;
	}

	/**
	 * Build standard booking placeholders.
	 *
	 * Includes both short names ({service}, {date}) and installer aliases
	 * ({service_name}, {appointment_date}) so default and edited templates resolve.
	 *
	 * @return array<string,string>
	 */
	public function booking_placeholders( object $booking, object $service, object $staff, object $customer ): array {
		$tz           = $booking->customer_timezone ?: $this->settings->get( 'default_timezone', 'UTC' );
		$local        = \AmtekBooking\Support\DateTime::utc_to_local( $booking->starts_at_utc, $tz );
		$date         = substr( $local, 0, 10 );
		$time         = \AmtekBooking\Support\DateTime::format_local_time( $local );
		$customer_name = trim( $customer->first_name . ' ' . ( $customer->last_name ?? '' ) );
		$service_name  = (string) $service->name;
		$staff_name    = (string) $staff->display_name;
		$business_name = (string) $this->settings->get( 'business_name', get_bloginfo( 'name' ) );

		$meeting_link = '';

		return array(
			'customer_name'     => $customer_name,
			'service'           => $service_name,
			'service_name'      => $service_name,
			'staff'             => $staff_name,
			'staff_name'        => $staff_name,
			'date'              => $date,
			'time'              => $time,
			'appointment_date'  => $date,
			'appointment_time'  => $time,
			'business_name'     => $business_name,
			'meeting_link'      => $meeting_link,
			'series_note'       => '',
		);
	}

	/**
	 * Placeholders for reschedule request emails (includes current + proposed times).
	 *
	 * @return array<string,string>
	 */
	public function reschedule_placeholders( object $booking, object $service, object $staff, object $customer, string $proposed_starts_utc ): array {
		$placeholders = $this->booking_placeholders( $booking, $service, $staff, $customer );
		$tz           = $booking->customer_timezone ?: $this->settings->get( 'default_timezone', 'UTC' );
		$new_local    = \AmtekBooking\Support\DateTime::utc_to_local( $proposed_starts_utc, $tz );
		$new_date     = substr( $new_local, 0, 10 );
		$new_time     = \AmtekBooking\Support\DateTime::format_local_time( $new_local );

		$placeholders['new_date'] = $new_date;
		$placeholders['new_time'] = $new_time;
		$placeholders['old_date'] = $placeholders['date'];
		$placeholders['old_time'] = $placeholders['time'];

		return $placeholders;
	}
}
