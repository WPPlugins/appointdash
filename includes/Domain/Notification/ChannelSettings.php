<?php
/**
 * Per-message-type channel toggles (Milestone 07, Phase 7.2).
 *
 * A site owner decides, for each kind of message, which channels carry it.
 * Stored as one nested array under the `notification_channels` setting.
 *
 * Only customer-facing message types appear in the matrix. Admin alerts
 * (admin_new_booking, admin_reschedule_request, booking_cancelled_admin) are not
 * togglable and always send by email: they are how the business finds out anything
 * happened.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Domain\Notification;

use AmtekBooking\Database\Repositories\SettingsRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ChannelSettings {

	public const CHANNEL_EMAIL = 'email';

	private const SETTING = 'notification_channels';

	private SettingsRepository $settings;

	public function __construct( ?SettingsRepository $settings = null ) {
		$this->settings = $settings ?? new SettingsRepository();
	}

	/**
	 * The message types the owner can route, in display order.
	 *
	 * @return string[]
	 */
	public static function message_types(): array {
		return array(
			'booking_received',
			'booking_approved',
			'booking_rejected',
			'booking_cancelled_customer',
			'booking_rescheduled',
			'appointment_reminder',
		);
	}

	/**
	 * @return string[]
	 */
	public static function channels(): array {
		/**
		 * Channels a notification can be delivered on.
		 *
		 * This plugin sends email; an add-on that can deliver another way adds
		 * its channel key here and the settings matrix grows a column for it.
		 *
		 * @param string[] $channels Channel keys.
		 */
		$channels = (array) apply_filters( 'appointdash_notification_channels', array( self::CHANNEL_EMAIL ) );

		return array_values( array_unique( array_filter( array_map( 'strval', $channels ) ) ) );
	}

	/**
	 * Channels that have been stored at some point, including ones whose
	 * add-on is not active right now. Used when saving so a column that is not
	 * on screen keeps whatever it already had.
	 *
	 * @return string[]
	 */
	public static function known_channels(): array {
		$known = (array) apply_filters( 'appointdash_notification_known_channels', array( self::CHANNEL_EMAIL ) );

		return array_values(
			array_unique(
				array_filter(
					array_map( 'strval', array_merge( self::channels(), $known ) )
				)
			)
		);
	}

	/**
	 * Email on. An add-on can add a default for a channel it delivers.
	 *
	 * @return array<string,array<string,int>>
	 */
	public static function defaults(): array {
		$defaults = array();

		foreach ( self::message_types() as $type ) {
			$defaults[ $type ] = (array) apply_filters(
				'appointdash_notification_channel_defaults',
				array(
					self::CHANNEL_EMAIL => 1,
				),
				$type
			);
		}

		return $defaults;
	}

	/**
	 * The full matrix, with any missing entry filled from the defaults.
	 *
	 * @return array<string,array<string,int>>
	 */
	public function all(): array {
		$stored = $this->settings->get( self::SETTING, array() );

		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$matrix = array();

		foreach ( self::defaults() as $type => $channels ) {
			foreach ( $channels as $channel => $default ) {
				$matrix[ $type ][ $channel ] = isset( $stored[ $type ][ $channel ] )
					? (int) (bool) $stored[ $type ][ $channel ]
					: (int) $default;
			}
		}

		return $matrix;
	}

	/**
	 * Whether this message type may go out on this channel.
	 *
	 * A message type that is not in the matrix at all — every admin alert — is always
	 * allowed, so adding a new internal notification never needs a settings migration
	 * to start working.
	 */
	public function is_enabled( string $template_key, string $channel ): bool {
		if ( ! in_array( $channel, self::channels(), true ) ) {
			return false;
		}

		if ( ! in_array( $template_key, self::message_types(), true ) ) {
			return true;
		}

		$matrix = $this->all();

		return ! empty( $matrix[ $template_key ][ $channel ] );
	}

	/**
	 * Persist a posted matrix, keeping only known types and channels.
	 *
	 * @param array<string,mixed> $posted Raw $_POST fragment.
	 */
	public function save( array $posted ): void {
		$existing = $this->all();
		$clean    = array();

		$on_screen = self::channels();

		foreach ( self::message_types() as $type ) {
			foreach ( self::known_channels() as $channel ) {
				// A column that was not on screen keeps whatever it already had,
				// so turning an add-on off and on again does not lose the setting.
				if ( ! in_array( $channel, $on_screen, true ) ) {
					$clean[ $type ][ $channel ] = (int) ( $existing[ $type ][ $channel ] ?? 0 );
					continue;
				}

				$clean[ $type ][ $channel ] = empty( $posted[ $type ][ $channel ] ) ? 0 : 1;
			}
		}

		$this->settings->save( array( self::SETTING => $clean ) );
	}
}
