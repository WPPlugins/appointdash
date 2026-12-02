<?php
/**
 * Weekday schedule row parsing shared by every owner of working hours.
 *
 * Staff, locations and services all post the same `[weekday][active|start|end]`
 * shape and all store it in `appointdash_working_hours`, so the parsing lives here once
 * rather than being copied into each admin page.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ScheduleRows {

	/**
	 * Read one posted schedule array and sanitize every text value.
	 *
	 * Call this at the request boundary. parse() and parse_times() then validate
	 * weekdays and times. Valid HH:MM values and "1" flags are unchanged by
	 * sanitize_text_field().
	 *
	 * The caller's nonce is verified again here so this method never reads
	 * $_POST without a nonce check in the same scope.
	 *
	 * @param string $key          Posted field name: working_hours, breaks, service_hours, service_times, or duration_options.
	 * @param string $nonce_action Nonce action of the form being saved.
	 * @param string $nonce_field  Nonce field name of the form being saved.
	 * @return array<mixed>
	 */
	public static function posted( string $key, string $nonce_action, string $nonce_field ): array {
		check_admin_referer( $nonce_action, $nonce_field );

		switch ( $key ) {
			case 'working_hours':
				$raw = isset( $_POST['working_hours'] ) && is_array( $_POST['working_hours'] )
					? map_deep( wp_unslash( $_POST['working_hours'] ), 'sanitize_text_field' )
					: array();
				break;
			case 'breaks':
				$raw = isset( $_POST['breaks'] ) && is_array( $_POST['breaks'] )
					? map_deep( wp_unslash( $_POST['breaks'] ), 'sanitize_text_field' )
					: array();
				break;
			case 'service_hours':
				$raw = isset( $_POST['service_hours'] ) && is_array( $_POST['service_hours'] )
					? map_deep( wp_unslash( $_POST['service_hours'] ), 'sanitize_text_field' )
					: array();
				break;
			case 'service_times':
				$raw = isset( $_POST['service_times'] ) && is_array( $_POST['service_times'] )
					? map_deep( wp_unslash( $_POST['service_times'] ), 'sanitize_text_field' )
					: array();
				break;
			case 'duration_options':
				$raw = isset( $_POST['duration_options'] ) && is_array( $_POST['duration_options'] )
					? map_deep( wp_unslash( $_POST['duration_options'] ), 'sanitize_text_field' )
					: array();
				break;
			default:
				$raw = array();
				break;
		}

		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Turn a posted timetable — a list of start times per weekday — into repository rows.
	 *
	 * Each time is stored as a zero-length row (start == end), which the availability
	 * engine reads as "offer exactly this start" rather than "open between these two".
	 * Keeping the duration out of the stored row means changing a service's length, or
	 * adding an extra that lengthens it, never silently invalidates the timetable.
	 *
	 * @param mixed $raw Posted times, keyed by weekday, each an array of HH:MM strings.
	 * @return array{rows: array<int,array<string,mixed>>, errors: string[]}
	 */
	public static function parse_times( mixed $raw ): array {
		$rows   = array();
		$errors = array();

		if ( ! is_array( $raw ) ) {
			return array( 'rows' => array(), 'errors' => array() );
		}

		$labels = DateTime::weekday_labels();

		foreach ( $raw as $weekday => $times ) {
			$weekday = (int) $weekday;

			if ( $weekday < 0 || $weekday > 6 || ! is_array( $times ) ) {
				continue;
			}

			$seen = array();

			foreach ( $times as $time ) {
				if ( ! is_scalar( $time ) || '' === trim( (string) $time ) ) {
					continue;
				}

				$start = Sanitizer::time( (string) $time );

				if ( isset( $seen[ $start ] ) ) {
					$errors[] = sprintf(
						/* translators: 1: time, 2: weekday name */
						__( '%1$s is listed twice on %2$s.', 'appointdash' ),
						$start,
						$labels[ $weekday ] ?? (string) $weekday
					);
					continue;
				}

				$seen[ $start ] = true;

				$rows[] = array(
					'weekday'    => $weekday,
					'start_time' => $start,
					'end_time'   => $start,
					'is_active'  => true,
				);
			}
		}

		return array( 'rows' => $rows, 'errors' => $errors );
	}

	/**
	 * Turn posted schedule rows into repository rows.
	 *
	 * Inactive days are dropped rather than stored: an absent weekday and a
	 * weekday toggled off mean the same thing to the availability engine.
	 *
	 * @param mixed  $raw     Posted rows, keyed by weekday.
	 * @param string $context Short label naming what is being parsed, used in error text.
	 * @return array{rows: array<int,array<string,mixed>>, errors: string[]}
	 */
	public static function parse( mixed $raw, string $context = '' ): array {
		$rows   = array();
		$errors = array();

		if ( ! is_array( $raw ) ) {
			return array( 'rows' => array(), 'errors' => array() );
		}

		$labels = DateTime::weekday_labels();

		foreach ( $raw as $weekday => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$weekday = (int) $weekday;

			if ( $weekday < 0 || $weekday > 6 || empty( $row['active'] ) ) {
				continue;
			}

			$start = Sanitizer::time( $row['start'] ?? '00:00' );
			$end   = Sanitizer::time( $row['end'] ?? '00:00' );

			if ( $start >= $end ) {
				$day = $labels[ $weekday ] ?? (string) $weekday;

				$errors[] = '' === $context
					? sprintf(
						/* translators: %s: weekday name */
						__( 'The finish time must be after the start time on %s.', 'appointdash' ),
						$day
					)
					: sprintf(
						/* translators: 1: weekday name, 2: what is being edited, e.g. breaks */
						__( 'The finish time must be after the start time on %1$s (%2$s).', 'appointdash' ),
						$day,
						$context
					);
				continue;
			}

			$rows[] = array(
				'weekday'    => $weekday,
				'start_time' => $start,
				'end_time'   => $end,
				'is_active'  => true,
			);
		}

		return array( 'rows' => $rows, 'errors' => $errors );
	}
}
