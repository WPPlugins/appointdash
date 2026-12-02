<?php
/**
 * Booking widget appearance helpers (Milestone 08, Phase 8.2).
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Support;

use AmtekBooking\Database\Repositories\SettingsRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Theme color stays in ThemeColor; this owns the booking-flow step order.
 *
 * Location is always first (when the site has locations) and date/time is always
 * last. Admins reorder Service vs Staff — the milestone's "service → staff → time"
 * vs "staff → service → time" cases.
 */
final class WidgetAppearance {

	/**
	 * Steps whose relative order admins can change.
	 *
	 * @var string[]
	 */
	public const SWAPPABLE = array( 'service', 'staff' );

	/**
	 * Full middle-flow order including fixed bookends around the swappable pair.
	 *
	 * @var string[]
	 */
	public const DEFAULT_STEP_ORDER = array( 'location', 'service', 'staff', 'datetime' );

	/**
	 * @return array<string,string>
	 */
	public static function step_labels(): array {
		return array(
			'location' => Labels::singular( 'location' ),
			'service'  => Labels::singular( 'service' ),
			'staff'    => Labels::singular( 'staff' ),
			'datetime' => __( 'Date & time', 'appointdash' ),
		);
	}

	/**
	 * Sanitize a posted/stored step order.
	 *
	 * Always returns location → (service/staff in chosen order) → datetime.
	 *
	 * @param mixed $order Raw order (array or JSON string).
	 * @return string[]
	 */
	public static function normalize_step_order( $order ): array {
		if ( is_string( $order ) ) {
			$decoded = json_decode( $order, true );
			$order   = is_array( $decoded ) ? $decoded : array();
		}

		if ( ! is_array( $order ) ) {
			$order = array();
		}

		$pair = array();
		foreach ( $order as $key ) {
			$key = sanitize_key( (string) $key );
			if ( 'pick' === $key ) {
				$key = 'service';
			}
			if ( in_array( $key, self::SWAPPABLE, true ) && ! in_array( $key, $pair, true ) ) {
				$pair[] = $key;
			}
		}

		foreach ( self::SWAPPABLE as $key ) {
			if ( ! in_array( $key, $pair, true ) ) {
				$pair[] = $key;
			}
		}

		return array_merge( array( 'location' ), $pair, array( 'datetime' ) );
	}

	/**
	 * Saved step order for the booking widget.
	 *
	 * @return string[]
	 */
	public static function current_step_order(): array {
		$settings = new SettingsRepository();

		return self::normalize_step_order( $settings->get( 'widget_step_order', self::DEFAULT_STEP_ORDER ) );
	}
}
