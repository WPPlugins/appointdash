<?php
/**
 * UTC and local datetime helpers.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Converts between UTC storage and display timezones.
 */
final class DateTime {

	public static function now_utc(): string {
		return gmdate( 'Y-m-d H:i:s' );
	}

	/**
	 * Add (or subtract) minutes from a UTC datetime string without depending on PHP's default timezone.
	 */
	public static function modify_utc( string $utc, int $minutes ): string {
		try {
			$dt = new \DateTimeImmutable( $utc, new \DateTimeZone( 'UTC' ) );
			$sign = $minutes >= 0 ? '+' : '-';
			return $dt->modify( $sign . abs( $minutes ) . ' minutes' )->format( 'Y-m-d H:i:s' );
		} catch ( \Exception $e ) {
			return $utc;
		}
	}

	public static function utc_to_local( string $utc, string $timezone ): string {
		try {
			$dt = new \DateTimeImmutable( $utc, new \DateTimeZone( 'UTC' ) );
			return $dt->setTimezone( new \DateTimeZone( $timezone ) )->format( 'Y-m-d H:i:s' );
		} catch ( \Exception $e ) {
			return $utc;
		}
	}

	public static function local_to_utc( string $local, string $timezone ): string {
		try {
			$dt = new \DateTimeImmutable( $local, new \DateTimeZone( $timezone ) );
			return $dt->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		} catch ( \Exception $e ) {
			return $local;
		}
	}

	public static function local_date_to_utc_range( string $date, string $timezone ): array {
		$start = self::local_to_utc( $date . ' 00:00:00', $timezone );
		$end   = self::local_to_utc( $date . ' 23:59:59', $timezone );
		return array( $start, $end );
	}

	/**
	 * Format a UTC datetime range as local times using WordPress time format (AM/PM by default).
	 */
	public static function utc_range_to_local_times( string $starts_at_utc, string $ends_at_utc, string $timezone ): string {
		$start = self::format_local_time( self::utc_to_local( $starts_at_utc, $timezone ) );
		$end   = self::format_local_time( self::utc_to_local( $ends_at_utc, $timezone ) );

		return $start . ' – ' . $end;
	}

	/**
	 * Format a UTC datetime as a local date + time string for display.
	 */
	public static function format_local_datetime( string $utc, string $timezone ): string {
		$local = self::utc_to_local( $utc, $timezone );
		$date  = substr( $local, 0, 10 );
		$time  = self::format_local_time( $local );

		return trim( $date . ' ' . $time );
	}

	/**
	 * Format an HH:MM or Y-m-d H:i:s local value using WordPress time_format (defaults to g:i A).
	 */
	public static function format_local_time( string $local_datetime_or_time, string $format = '' ): string {
		if ( '' === $format ) {
			$format = (string) get_option( 'time_format', 'g:i A' );
			if ( '' === $format ) {
				$format = 'g:i A';
			}
		}

		$raw = trim( $local_datetime_or_time );
		if ( '' === $raw ) {
			return '';
		}

		// Accept "HH:MM", "HH:MM:SS", or full "Y-m-d H:i:s".
		if ( preg_match( '/^\d{1,2}:\d{2}(:\d{2})?$/', $raw ) ) {
			$raw = '1970-01-01 ' . $raw;
		}

		try {
			$dt = new \DateTimeImmutable( $raw );
			return $dt->format( $format );
		} catch ( \Exception $e ) {
			return $local_datetime_or_time;
		}
	}

	/**
	 * Format a UTC datetime range as local YYYY-MM-DD, or YYYY-MM-DD – YYYY-MM-DD.
	 */
	public static function utc_range_to_local_dates( string $starts_at_utc, string $ends_at_utc, string $timezone ): string {
		$start_date = substr( self::utc_to_local( $starts_at_utc, $timezone ), 0, 10 );
		$end_date   = substr( self::utc_to_local( $ends_at_utc, $timezone ), 0, 10 );

		if ( $start_date === $end_date ) {
			return $start_date;
		}

		return $start_date . ' – ' . $end_date;
	}

	/**
	 * @return string[] Weekday labels keyed 0 (Sunday) through 6 (Saturday).
	 */
	public static function weekday_labels(): array {
		global $wp_locale;
		$labels = array();
		for ( $i = 0; $i <= 6; $i++ ) {
			$labels[ $i ] = $wp_locale->get_weekday( $i );
		}
		return $labels;
	}
}
