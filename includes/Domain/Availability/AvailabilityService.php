<?php
/**
 * Availability calculation service.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Domain\Availability;

use AmtekBooking\Database\Repositories\AvailabilityExceptionRepository;
use AmtekBooking\Database\Repositories\BookingRepository;
use AmtekBooking\Database\Repositories\BreakRepository;
use AmtekBooking\Database\Repositories\LocationRepository;
use AmtekBooking\Database\Repositories\ServiceRepository;
use AmtekBooking\Database\Repositories\SettingsRepository;
use AmtekBooking\Database\Repositories\StaffRepository;
use AmtekBooking\Database\Repositories\WorkingHoursRepository;
use AmtekBooking\Support\DateTime as DateTimeHelper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

/**
 * Generates bookable time slots from staff, location, and exception rules.
 */
final class AvailabilityService {

	private SettingsRepository $settings;
	private ServiceRepository $services;
	private StaffRepository $staff;
	private LocationRepository $locations;
	private WorkingHoursRepository $hours;
	private BreakRepository $breaks;
	private AvailabilityExceptionRepository $exceptions;
	private BookingRepository $bookings;

	public function __construct() {
		$this->settings    = new SettingsRepository();
		$this->services    = new ServiceRepository();
		$this->staff       = new StaffRepository();
		$this->locations   = new LocationRepository();
		$this->hours       = new WorkingHoursRepository();
		$this->breaks      = new BreakRepository();
		$this->exceptions  = new AvailabilityExceptionRepository();
		$this->bookings    = new BookingRepository();
	}

	/**
	 * @param array<string,mixed> $criteria service_id, staff_id, location_id, date_from, date_to, timezone.
	 * @return array<int,array<string,string>>
	 */
	public function get_available_slots( array $criteria ): array {
		$service_id  = (int) ( $criteria['service_id'] ?? 0 );
		$staff_id    = (int) ( $criteria['staff_id'] ?? 0 );
		$location_id = (int) ( $criteria['location_id'] ?? 0 );
		$date_from   = (string) ( $criteria['date_from'] ?? $criteria['date'] ?? '' );
		$date_to     = (string) ( $criteria['date_to'] ?? $date_from );
		// Client/display timezone (customer's saved registration timezone).
		$timezone    = (string) ( $criteria['timezone'] ?? '' );

		if ( $service_id <= 0 || $staff_id <= 0 || '' === $date_from ) {
			return array();
		}

		$service = $this->services->find( $service_id );
		$staff   = $this->staff->find( $staff_id );

		if ( ! $service || 'active' !== $service->status || ! $staff || 'active' !== $staff->status ) {
			return array();
		}

		if ( ! in_array( $service_id, $this->staff->get_service_ids( $staff_id ), true ) ) {
			return array();
		}

		if ( $location_id > 0 ) {
			$location = $this->locations->find( $location_id );
			if ( ! $location || 'active' !== $location->status ) {
				return array();
			}
			if ( ! in_array( $staff_id, $this->locations->get_staff_ids( $location_id ), true ) ) {
				return array();
			}
			if ( ! in_array( $service_id, $this->locations->get_service_ids( $location_id ), true ) ) {
				return array();
			}
			$biz_timezone = $location->timezone ?: $this->settings->get( 'default_timezone', 'UTC' );
		} else {
			$biz_timezone = $this->settings->get( 'default_timezone', 'UTC' );
		}

		// Staff hours stay in business/location TZ; labels convert to the customer's TZ.
		if ( '' === $timezone || ! $this->is_valid_timezone( $timezone ) ) {
			$timezone = $biz_timezone;
		}

		// A per-booking duration override must drive the
		// whole calculation — day windows, breaks, exceptions and conflicts — not just
		// the label, or a longer appointment could be booked into a shorter opening.
		$duration_override = (int) ( $criteria['duration_minutes'] ?? 0 );
		$duration      = $duration_override > 0 ? $duration_override : (int) $service->duration_minutes;
		$buffer_before = (int) $service->buffer_before_minutes;
		$buffer_after  = (int) $service->buffer_after_minutes;
		$interval      = max( 1, (int) $service->slot_interval_minutes );
		$capacity      = $this->capacity_for( $service );
		// How many places the candidate booking wants; a party of three needs three.
		$seats_wanted  = max( 1, (int) ( $criteria['seats'] ?? 1 ) );

		$staff_hours    = $this->hours->get_for_staff( $staff_id );
		$location_hours = $location_id > 0 ? $this->hours->get_for_location( $location_id ) : array();
		// A service may be offered only at set times (a class timetable, or a
		// treatment run on Saturday mornings only). Empty means no restriction.
		$service_hours  = $this->hours->get_for_service( $service_id );
		// Two shapes of timetable share one table: opening windows that get sliced
		// into slots, and fixed start times that are offered exactly as entered.
		$service_fixed  = $this->uses_fixed_times( $service_hours );
		$staff_breaks   = $this->breaks->get_for_staff( $staff_id );

		$range_start_utc = DateTimeHelper::local_to_utc( $date_from . ' 00:00:00', $biz_timezone );
		$range_end_utc   = DateTimeHelper::local_to_utc( $date_to . ' 23:59:59', $biz_timezone );

		$scopes = array(
			array( 'owner_type' => 'global', 'owner_id' => null ),
			array( 'owner_type' => 'staff', 'owner_id' => $staff_id ),
		);
		if ( $location_id > 0 ) {
			$scopes[] = array( 'owner_type' => 'location', 'owner_id' => $location_id );
		}
		$scopes[] = array( 'owner_type' => 'service', 'owner_id' => $service_id );

		$all_exceptions = $this->exceptions->get_overlapping( $scopes, $range_start_utc, $range_end_utc );
		$existing       = $this->bookings->get_active_for_staff_in_range( $staff_id, $range_start_utc, $range_end_utc );
		$exclude_id     = (int) ( $criteria['exclude_booking_id'] ?? 0 );
		// Only for reschedule pickers: free the booking hold, but do not offer its exact current start.
		$omit_excluded_start = ! empty( $criteria['omit_excluded_start'] );
		$exclude_starts      = '';

		if ( $omit_excluded_start && $exclude_id > 0 ) {
			$excluded_booking = $this->bookings->find( $exclude_id );
			if ( $excluded_booking ) {
				$exclude_starts = (string) $excluded_booking->starts_at_utc;
			}
		}

		$slots = array();
		$start = new \DateTimeImmutable( $date_from );
		$end   = new \DateTimeImmutable( $date_to );

		for ( $date = $start; $date <= $end; $date = $date->modify( '+1 day' ) ) {
			$date_str = $date->format( 'Y-m-d' );
			$weekday  = (int) $date->format( 'w' );

			if ( $this->is_full_day_off( $date_str, $biz_timezone, $all_exceptions ) ) {
				continue;
			}

			// A fixed-time service supplies its own starts, so its rows must not also
			// narrow the opening — they are moments, not windows, and intersecting
			// against them would leave nothing.
			$windows = $this->get_day_windows( $weekday, $staff_hours, $location_hours, $location_id > 0, $service_fixed ? array() : $service_hours );
			if ( empty( $windows ) ) {
				continue;
			}

			$candidates = $service_fixed
				? $this->fixed_candidates( $date_str, $biz_timezone, $this->fixed_starts_for_weekday( $service_hours, $weekday ), $windows, $duration )
				: $this->window_candidates( $date_str, $biz_timezone, $windows, $duration, $interval );

			foreach ( $candidates as $slot_cursor ) {
				$slot_end_dt = $slot_cursor->modify( '+' . $duration . ' minutes' );

				$starts_utc = $slot_cursor->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
				$ends_utc   = $slot_end_dt->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );

				$allow_past = ! empty( $criteria['allow_past'] );
				if ( ! $allow_past ) {
					$now_utc = new \DateTimeImmutable( 'now', new \DateTimeZone( 'UTC' ) );
					if ( $slot_cursor->setTimezone( new \DateTimeZone( 'UTC' ) ) < $now_utc ) {
						continue;
					}
				}

				if ( '' !== $exclude_starts && $starts_utc === $exclude_starts ) {
					continue;
				}

				if ( $this->is_in_break( $weekday, $slot_cursor, $slot_end_dt, $staff_breaks, $biz_timezone ) ) {
					continue;
				}

				if ( $this->is_blocked_by_exception( $starts_utc, $ends_utc, $all_exceptions ) ) {
					continue;
				}

				$seats_taken = $this->group_seats_taken( $service_id, $starts_utc, $ends_utc, $existing, $exclude_id );

				if ( $this->conflicts_with_booking( $starts_utc, $ends_utc, $buffer_before, $buffer_after, $existing, $exclude_id, $service_id, $capacity, $seats_wanted ) ) {
					continue;
				}

				// Labels use the customer's timezone (saved at registration / profile).
				$display_start = DateTimeHelper::utc_to_local( $starts_utc, $timezone );
				$display_end   = DateTimeHelper::utc_to_local( $ends_utc, $timezone );

				$slot = array(
					'date'          => substr( $display_start, 0, 10 ),
					'time'          => DateTimeHelper::format_local_time( $display_start ),
					'time_24'       => substr( $display_start, 11, 5 ),
					'end_time'      => DateTimeHelper::format_local_time( $display_end ),
					'starts_at_utc' => $starts_utc,
					'ends_at_utc'   => $ends_utc,
					'timezone'      => $timezone,
				);

				// Group slots advertise their remaining seats; 1:1 slots stay unchanged.
				if ( $capacity > 1 ) {
					$slot['capacity']        = $capacity;
					$slot['seats_left']      = max( 0, $capacity - $seats_taken );
					$slot['is_group']        = true;
					$slot['max_per_booking'] = $this->max_per_booking_for( $service );
				}

				$slots[] = $slot;
			}
		}

		/**
		 * Filter generated slots.
		 *
		 * @param array<int,array<string,string>> $slots Available slots.
		 * @param array<string,mixed>             $criteria Query criteria.
		 */
		return apply_filters( 'appointdash_available_slots', $slots, $criteria );
	}

	/**
	 * Is this service on a fixed timetable rather than open windows?
	 *
	 * A schedule row whose start and end are the same is not a window but a single
	 * advertised start — a class at 9:00, another at 16:00. Storing a timetable this
	 * way keeps it independent of how long the appointment runs, so a longer
	 * booking is not pushed out of its own opening.
	 *
	 * @param object[] $service_hours
	 */
	private function uses_fixed_times( array $service_hours ): bool {
		foreach ( $service_hours as $row ) {
			if ( substr( (string) $row->start_time, 0, 5 ) === substr( (string) $row->end_time, 0, 5 ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Start times a fixed-timetable service is offered at on this weekday.
	 *
	 * @param object[] $service_hours
	 * @return string[] HH:MM starts, in order.
	 */
	private function fixed_starts_for_weekday( array $service_hours, int $weekday ): array {
		$starts = array();

		foreach ( $service_hours as $row ) {
			if ( (int) $row->weekday !== $weekday || ! (int) $row->is_active ) {
				continue;
			}

			$start = substr( (string) $row->start_time, 0, 5 );

			if ( $start === substr( (string) $row->end_time, 0, 5 ) ) {
				$starts[] = $start;
			}
		}

		$starts = array_values( array_unique( $starts ) );
		sort( $starts );

		return $starts;
	}

	/**
	 * Turn a timetable's start times into candidate slots, keeping only those that
	 * fit whole inside an opening: the staff member still has to be working and the
	 * location still has to be open for a scheduled class to run.
	 *
	 * @param string[]                                $times   HH:MM starts.
	 * @param array<int,array{start:string,end:string}> $windows Staff ∩ location openings.
	 * @return \DateTimeImmutable[]
	 */
	private function fixed_candidates( string $date, string $timezone, array $times, array $windows, int $duration ): array {
		$candidates = array();

		foreach ( $times as $time ) {
			try {
				$start = new \DateTimeImmutable( $date . ' ' . $time, new \DateTimeZone( $timezone ) );
			} catch ( \Exception $e ) {
				continue;
			}

			$end = $start->modify( '+' . $duration . ' minutes' );

			foreach ( $windows as $window ) {
				try {
					$open  = new \DateTimeImmutable( $date . ' ' . $window['start'], new \DateTimeZone( $timezone ) );
					$close = new \DateTimeImmutable( $date . ' ' . $window['end'], new \DateTimeZone( $timezone ) );
				} catch ( \Exception $e ) {
					continue;
				}

				if ( $start >= $open && $end <= $close ) {
					$candidates[] = $start;
					break;
				}
			}
		}

		return $candidates;
	}

	/**
	 * Slice openings into candidate starts every $interval minutes, dropping any
	 * that would run past the close.
	 *
	 * @param array<int,array{start:string,end:string}> $windows
	 * @return \DateTimeImmutable[]
	 */
	private function window_candidates( string $date, string $timezone, array $windows, int $duration, int $interval ): array {
		$candidates = array();

		foreach ( $windows as $window ) {
			try {
				$day_start = new \DateTimeImmutable( $date . ' ' . $window['start'], new \DateTimeZone( $timezone ) );
				$day_end   = new \DateTimeImmutable( $date . ' ' . $window['end'], new \DateTimeZone( $timezone ) );
			} catch ( \Exception $e ) {
				continue;
			}

			for ( $cursor = $day_start; $cursor < $day_end; $cursor = $cursor->modify( '+' . $interval . ' minutes' ) ) {
				if ( $cursor->modify( '+' . $duration . ' minutes' ) > $day_end ) {
					break;
				}

				$candidates[] = $cursor;
			}
		}

		return $candidates;
	}

	/**
	 * @param object[] $staff_hours
	 * @param object[] $location_hours
	 * @param object[] $service_hours Service's own schedule; empty means unrestricted.
	 * @return array<int,array{start:string,end:string}>
	 */
	private function get_day_windows( int $weekday, array $staff_hours, array $location_hours, bool $require_location, array $service_hours = array() ): array {
		$windows = $this->windows_for_weekday( $staff_hours, $weekday );
		if ( empty( $windows ) ) {
			return array();
		}

		if ( $require_location && ! empty( $location_hours ) ) {
			$location_windows = $this->windows_for_weekday( $location_hours, $weekday );
			if ( empty( $location_windows ) ) {
				return array();
			}

			$windows = $this->intersect_windows( $windows, $location_windows );
		}

		// A service schedule narrows the opening, it never widens it: the staff
		// member still has to be working and the location still has to be open.
		// A service with no schedule rows at all is unrestricted; one with rows
		// but none on this weekday is closed today.
		if ( ! empty( $service_hours ) ) {
			$service_windows = $this->windows_for_weekday( $service_hours, $weekday );
			if ( empty( $service_windows ) ) {
				return array();
			}

			$windows = $this->intersect_windows( $windows, $service_windows );
		}

		return $windows;
	}

	/**
	 * @param object[] $hours
	 * @return array<int,array{start:string,end:string}>
	 */
	private function windows_for_weekday( array $hours, int $weekday ): array {
		$windows = array();
		foreach ( $hours as $row ) {
			if ( (int) $row->weekday !== $weekday || ! (int) $row->is_active ) {
				continue;
			}
			$windows[] = array(
				'start' => substr( (string) $row->start_time, 0, 5 ),
				'end'   => substr( (string) $row->end_time, 0, 5 ),
			);
		}
		return $windows;
	}

	/**
	 * @param array<int,array{start:string,end:string}> $a
	 * @param array<int,array{start:string,end:string}> $b
	 * @return array<int,array{start:string,end:string}>
	 */
	private function intersect_windows( array $a, array $b ): array {
		$result = array();
		foreach ( $a as $wa ) {
			foreach ( $b as $wb ) {
				$start = max( $wa['start'], $wb['start'] );
				$end   = min( $wa['end'], $wb['end'] );
				if ( $start < $end ) {
					$result[] = array( 'start' => $start, 'end' => $end );
				}
			}
		}
		return $result;
	}

	/**
	 * @param object[] $exceptions
	 */
	private function is_full_day_off( string $date, string $timezone, array $exceptions ): bool {
		$day_start = DateTimeHelper::local_to_utc( $date . ' 00:00:00', $timezone );
		$day_end   = DateTimeHelper::local_to_utc( $date . ' 23:59:59', $timezone );

		foreach ( $exceptions as $ex ) {
			if ( 'day_off' !== $ex->exception_type ) {
				continue;
			}
			if ( $ex->starts_at_utc <= $day_start && $ex->ends_at_utc >= $day_end ) {
				return true;
			}
			if ( $ex->starts_at_utc <= $day_end && $ex->ends_at_utc >= $day_start ) {
				$local_start = substr( DateTimeHelper::utc_to_local( $ex->starts_at_utc, $timezone ), 0, 10 );
				$local_end   = substr( DateTimeHelper::utc_to_local( $ex->ends_at_utc, $timezone ), 0, 10 );
				if ( $date >= $local_start && $date <= $local_end ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * @param object[] $exceptions
	 */
	private function is_blocked_by_exception( string $starts_utc, string $ends_utc, array $exceptions ): bool {
		foreach ( $exceptions as $ex ) {
			if ( 'day_off' === $ex->exception_type ) {
				if ( $ex->starts_at_utc < $ends_utc && $ex->ends_at_utc > $starts_utc ) {
					return true;
				}
				continue;
			}
			if ( in_array( $ex->exception_type, array( 'blocked', 'special_hours' ), true ) ) {
				if ( $ex->starts_at_utc < $ends_utc && $ex->ends_at_utc > $starts_utc ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * @param object[] $breaks
	 */
	private function is_in_break( int $weekday, \DateTimeImmutable $slot_start, \DateTimeImmutable $slot_end, array $breaks, string $timezone ): bool {
		foreach ( $breaks as $br ) {
			if ( (int) $br->weekday !== $weekday || ! (int) $br->is_active ) {
				continue;
			}
			try {
				$date_str = $slot_start->format( 'Y-m-d' );
				$br_start = new \DateTimeImmutable( $date_str . ' ' . substr( (string) $br->start_time, 0, 5 ), new \DateTimeZone( $timezone ) );
				$br_end   = new \DateTimeImmutable( $date_str . ' ' . substr( (string) $br->end_time, 0, 5 ), new \DateTimeZone( $timezone ) );
			} catch ( \Exception $e ) {
				continue;
			}
			if ( $slot_start < $br_end && $slot_end > $br_start ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Bookable capacity for a service.
	 *
	 * @param object $service Service row.
	 */
	public function capacity_for( object $service ): int {
		return max( 1, (int) ( $service->capacity ?? 1 ) );
	}

	/**
	 * How many places one customer may take in a single group booking.
	 *
	 * Never more than the slot holds.
	 *
	 * @param object $service Service row.
	 */
	public function max_per_booking_for( object $service ): int {
		$capacity = $this->capacity_for( $service );

		if ( $capacity < 2 ) {
			return 1;
		}

		return max( 1, min( $capacity, (int) ( $service->max_per_booking ?? 1 ) ) );
	}

	/**
	 * Places still free in a group session, for messaging at booking time.
	 *
	 * @param object $service Service row.
	 */
	public function seats_left_for( object $service, int $service_id, int $staff_id, string $starts_utc, string $ends_utc, int $exclude_booking_id = 0 ): int {
		$capacity = $this->capacity_for( $service );

		if ( $capacity < 2 ) {
			return 0;
		}

		$existing = $this->bookings->get_active_for_staff_in_range( $staff_id, $starts_utc, $ends_utc );
		$taken    = $this->group_seats_taken( $service_id, $starts_utc, $ends_utc, $existing, $exclude_booking_id );

		return max( 0, $capacity - $taken );
	}

	/**
	 * Seats already taken in one exact group slot (same service, same start and end).
	 *
	 * @param object[] $bookings Active bookings for the staff member in range.
	 */
	private function group_seats_taken( int $service_id, string $starts_utc, string $ends_utc, array $bookings, int $exclude_booking_id = 0 ): int {
		$taken = 0;

		foreach ( $bookings as $booking ) {
			if ( $exclude_booking_id > 0 && (int) $booking->id === $exclude_booking_id ) {
				continue;
			}
			if ( $this->is_same_group_slot( $booking, $service_id, $starts_utc, $ends_utc ) ) {
				// One booking may hold several places (a party booked together).
				$taken += max( 1, (int) ( $booking->seats ?? 1 ) );
			}
		}

		return $taken;
	}

	/**
	 * Whether an existing booking is an attendee of the same group session.
	 *
	 * Matched on service + start only. Matching the end as well looked stricter but
	 * was a trap: one attendee whose booking ran a different length (an extra that
	 * adds minutes, or a duration override) stopped counting as an attendee, fell
	 * through to the ordinary overlap check and hard-blocked the session for
	 * everyone — while the slot still advertised every place as free.
	 *
	 * @param object $booking Existing booking row.
	 */
	private function is_same_group_slot( object $booking, int $service_id, string $starts_utc, string $ends_utc ): bool {
		unset( $ends_utc );

		return (int) $booking->service_id === $service_id
			&& (string) $booking->starts_at_utc === $starts_utc;
	}

	/**
	 * @param object[] $bookings
	 */
	private function conflicts_with_booking( string $starts_utc, string $ends_utc, int $buffer_before, int $buffer_after, array $bookings, int $exclude_booking_id = 0, int $service_id = 0, int $capacity = 1, int $seats_wanted = 1 ): bool {
		try {
			$new_start = ( new \DateTimeImmutable( $starts_utc, new \DateTimeZone( 'UTC' ) ) )
				->modify( '-' . $buffer_before . ' minutes' );
			$new_end = ( new \DateTimeImmutable( $ends_utc, new \DateTimeZone( 'UTC' ) ) )
				->modify( '+' . $buffer_after . ' minutes' );
		} catch ( \Exception $e ) {
			return true;
		}

		$same_slot_seats = 0;
		$seats_wanted    = max( 1, $seats_wanted );

		// A party can never exceed the session, even when nothing is booked yet — the
		// per-attendee tally below only runs when there is something to walk.
		if ( $capacity > 1 && $seats_wanted > $capacity ) {
			return true;
		}

		foreach ( $bookings as $booking ) {
			if ( $exclude_booking_id > 0 && (int) $booking->id === $exclude_booking_id ) {
				continue;
			}

			// Attendees of the same group session share it instead of blocking it,
			// until there is no longer room for the places being asked for.
			if ( $capacity > 1 && $this->is_same_group_slot( $booking, $service_id, $starts_utc, $ends_utc ) ) {
				$same_slot_seats += max( 1, (int) ( $booking->seats ?? 1 ) );
				if ( $same_slot_seats + $seats_wanted > $capacity ) {
					return true;
				}
				continue;
			}

			try {
				$existing_start = ( new \DateTimeImmutable( (string) $booking->starts_at_utc, new \DateTimeZone( 'UTC' ) ) )
					->modify( '-' . (int) $booking->buffer_before_minutes . ' minutes' );
				$existing_end = ( new \DateTimeImmutable( (string) $booking->ends_at_utc, new \DateTimeZone( 'UTC' ) ) )
					->modify( '+' . (int) $booking->buffer_after_minutes . ' minutes' );
			} catch ( \Exception $e ) {
				continue;
			}
			if ( $new_start < $existing_end && $new_end > $existing_start ) {
				return true;
			}
		}
		return false;
	}

	private function is_valid_timezone( string $timezone ): bool {
		try {
			new \DateTimeZone( $timezone );
			return true;
		} catch ( \Exception $e ) {
			return false;
		}
	}

	/**
	 * Validate a specific slot is still available (used before booking insert).
	 */
	public function is_slot_available( array $criteria ): bool {
		$slots = $this->get_available_slots( $criteria );
		$target_start = (string) ( $criteria['starts_at_utc'] ?? '' );

		foreach ( $slots as $slot ) {
			if ( $slot['starts_at_utc'] === $target_start ) {
				return true;
			}
		}
		return false;
	}
}
