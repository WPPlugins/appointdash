<?php
/**
 * Booking creation and status management.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Domain\Booking;

use AmtekBooking\Database\Repositories\BookingRepository;
use AmtekBooking\Database\Repositories\BookingStatusLogRepository;
use AmtekBooking\Database\Repositories\CustomerRepository;
use AmtekBooking\Database\Repositories\EmailLogRepository;
use AmtekBooking\Database\Repositories\LocationRepository;
use AmtekBooking\Database\Repositories\NotificationLogRepository;
use AmtekBooking\Database\Repositories\ServiceRepository;
use AmtekBooking\Database\Repositories\SettingsRepository;
use AmtekBooking\Database\Repositories\StaffRepository;
use AmtekBooking\Domain\Availability\AvailabilityService;
use AmtekBooking\Domain\Notification\EmailService;
use AmtekBooking\Support\BookingFeatures;
use AmtekBooking\Support\DateTime as DateTimeHelper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

class BookingService {

	public const MAX_SERIES_OCCURRENCES = 52;

	/**
	 * Build the booking service.
	 *
	 * An add-on that handles additional booking shapes supplies its own
	 * subclass through the filter; everything in this plugin calls this rather
	 * than `new BookingService()` so one implementation is used throughout a
	 * request.
	 */
	public static function make(): self {
		/**
		 * Replace the booking service implementation.
		 *
		 * @param self|null $service Null to use this plugin's own.
		 */
		$service = apply_filters( 'appointdash_booking_service', null );

		return $service instanceof self ? $service : new self();
	}

	protected BookingRepository $bookings;
	protected BookingStatusLogRepository $status_log;
	protected ServiceRepository $services;
	protected StaffRepository $staff;
	protected CustomerRepository $customers;
	protected SettingsRepository $settings;
	protected AvailabilityService $availability;
	protected EmailService $email;

	public function __construct() {
		$this->bookings     = new BookingRepository();
		$this->status_log   = new BookingStatusLogRepository();
		$this->services     = new ServiceRepository();
		$this->staff        = new StaffRepository();
		$this->customers    = new CustomerRepository();
		$this->settings     = new SettingsRepository();
		$this->availability = new AvailabilityService();
		$this->email        = new EmailService();
	}

	/**
	 * @param array<string,mixed> $data service_id, staff_id, location_id, customer_id, starts_at_utc, customer_note, customer_timezone.
	 * @return array{success:bool,booking_id?:int,status?:string,warnings?:string[],errors?:string[]}
	 */
	public function create( array $data ): array {
		/**
		 * Short-circuit booking creation.
		 *
		 * An add-on that creates a different shape of booking returns its own
		 * result array here and the single-booking path below does not run.
		 *
		 * @param array<string,mixed>|null $result Null to continue normally.
		 * @param array<string,mixed>      $data   Submitted booking data.
		 */
		$handled = apply_filters( 'appointdash_pre_create_booking', null, $data );
		if ( is_array( $handled ) ) {
			return $handled;
		}

		$service_id  = (int) ( $data['service_id'] ?? 0 );
		$staff_id    = (int) ( $data['staff_id'] ?? 0 );
		$location_id = (int) ( $data['location_id'] ?? 0 ) ?: null;
		$customer_id = (int) ( $data['customer_id'] ?? 0 );
		$starts_utc  = (string) ( $data['starts_at_utc'] ?? '' );
		$timezone    = (string) ( $data['customer_timezone'] ?? $this->settings->get( 'default_timezone', 'UTC' ) );

		$service  = $this->services->find( $service_id );
		$staff    = $this->staff->find( $staff_id );
		$customer = $this->customers->find( $customer_id );

		$errors = array();
		if ( ! $service || 'active' !== $service->status ) {
			$errors[] = __( 'Selected service is not available.', 'appointdash' );
		}
		if ( ! $staff || 'active' !== $staff->status ) {
			$errors[] = __( 'Selected staff member is not available.', 'appointdash' );
		}
		if ( ! $customer ) {
			$errors[] = __( 'Customer profile not found.', 'appointdash' );
		} elseif ( 'blocked' === ( $customer->status ?? '' ) ) {
			$errors[] = __( 'This customer account is blocked and cannot place bookings.', 'appointdash' );
		}
		if ( '' === $starts_utc ) {
			$errors[] = __( 'Appointment time is required.', 'appointdash' );
		}

		$location_repo    = new LocationRepository();
		$active_locations = $location_repo->search_and_filter( array( 'status' => 'active' ) );
		if ( count( $active_locations ) > 0 ) {
			if ( ! $location_id ) {
				$errors[] = __( 'Please select a location.', 'appointdash' );
			} else {
				$location = $location_repo->find( $location_id );
				if ( ! $location || 'active' !== $location->status ) {
					$errors[] = __( 'Selected location is not available.', 'appointdash' );
				} elseif ( ! in_array( $staff_id, $location_repo->get_staff_ids( $location_id ), true ) ) {
					$errors[] = __( 'Selected staff member is not available at this location.', 'appointdash' );
				} elseif ( ! in_array( $service_id, $location_repo->get_service_ids( $location_id ), true ) ) {
					$errors[] = __( 'Selected service is not available at this location.', 'appointdash' );
				}
			}
		}

		if ( ! empty( $errors ) ) {
			return array( 'success' => false, 'errors' => $errors );
		}

		$added_total   = 0.0;
		$added_minutes = 0;

		// A chosen length option — the 60-minute massage rather than the 30-minute one —
		// supplies both this booking's length and its price. It is folded into the
		// existing per-booking override rather than adding a second way to set length.
		$duration_option = $this->resolve_duration_option( $service, $service_id, $data );

		if ( $duration_option ) {
			$data['duration_minutes'] = (int) $duration_option->duration_minutes;
		}

		$price_override = $duration_option && null !== $duration_option->price_amount
			? (float) $duration_option->price_amount
			: null;

		$duration = $this->resolve_duration( $service, $data, $added_minutes );
		$ends_utc = DateTimeHelper::modify_utc( $starts_utc, $duration );

		// Places this booking takes in a group session. Money scales with the party;
		// the appointment's length does not — three people in a class is still one class.
		$seats = $this->resolve_seats( $service, $data );

		$date_local = substr( DateTimeHelper::utc_to_local( $starts_utc, $timezone ), 0, 10 );

		$locked = $this->with_staff_slot_lock(
			$staff_id,
			function () use ( $service_id, $staff_id, $location_id, $date_local, $timezone, $starts_utc, $ends_utc, $duration, $service, $customer_id, $data, $added_total, $seats, $price_override ) {
				if ( ! $this->availability->is_slot_available(
					array(
						'service_id'       => $service_id,
						'staff_id'         => $staff_id,
						'location_id'      => $location_id ?? 0,
						'date_from'        => $date_local,
						'date_to'          => $date_local,
						'timezone'         => $timezone,
						'starts_at_utc'    => $starts_utc,
						'duration_minutes' => $duration,
						'seats'            => $seats,
					)
				) ) {
					return array(
						'success' => false,
						'errors'  => array(
							$this->slot_unavailable_message(
								$service,
								$service_id,
								$staff_id,
								$location_id ?? 0,
								$date_local,
								$timezone,
								$starts_utc,
								$ends_utc,
								$duration,
								$seats
							),
						),
					);
				}

				$seat_limit = $this->seat_limit_error( $service, $customer_id, $service_id, $staff_id, $starts_utc, $ends_utc, $seats );
				if ( null !== $seat_limit ) {
					return array( 'success' => false, 'errors' => array( $seat_limit ) );
				}

				$auto_approve = $this->is_auto_approval();
				$status       = $auto_approve ? 'confirmed' : 'pending';

				$booking_data = array(
					'public_uuid'           => wp_generate_uuid4(),
					'location_id'           => $location_id,
					'service_id'            => $service_id,
					'staff_id'              => $staff_id,
					'customer_id'           => $customer_id,
					'status'                => $status,
					'starts_at_utc'         => $starts_utc,
					'ends_at_utc'           => $ends_utc,
					'customer_timezone'     => $timezone,
					'staff_timezone'        => $this->settings->get( 'default_timezone', 'UTC' ),
					'duration_minutes'      => $duration,
					'buffer_before_minutes' => (int) $service->buffer_before_minutes,
					'buffer_after_minutes'  => (int) $service->buffer_after_minutes,
					'price_amount'          => $this->booking_price( $service, $added_total, $seats, $price_override ),
					'price_currency'        => $service->price_currency,
					'seats'                 => $seats,
					'payment_status'        => 'unpaid',
					'customer_note'         => $data['customer_note'] ?? null,
					'created_by'            => get_current_user_id() ?: null,
				);

				if ( $auto_approve ) {
					$booking_data['approved_at_utc'] = DateTimeHelper::now_utc();
					$booking_data['approved_by']     = get_current_user_id() ?: null;
				}

				/**
				 * Fires before a booking is created.
				 *
				 * @param array<string,mixed> $booking_data Booking row data.
				 */
				do_action( 'appointdash_before_booking_created', $booking_data );

				$booking_id = $this->bookings->create( $booking_data );

				$this->status_log->log( $booking_id, null, $status, get_current_user_id() );

				return array(
					'success'      => true,
					'booking_id'   => $booking_id,
					'booking_data' => $booking_data,
					'status'       => $status,
					'auto_approve' => $auto_approve,
				);
			}
		);

		if ( empty( $locked['success'] ) ) {
			return $locked;
		}

		$booking_id   = (int) $locked['booking_id'];
		$booking_data = $locked['booking_data'];
		$status       = (string) $locked['status'];
		$auto_approve = (bool) $locked['auto_approve'];


		$package_warnings = array();

		/**
		 * Fires after a booking is created.
		 *
		 * @param int                 $booking_id   New booking ID.
		 * @param array<string,mixed> $booking_data Booking row data.
		 */
		do_action( 'appointdash_after_booking_created', $booking_id, $booking_data );

		if ( $auto_approve ) {
			/**
			 * Fires after a booking is confirmed.
			 *
			 * @param int $booking_id Booking ID.
			 */
			do_action( 'appointdash_after_booking_confirmed', $booking_id );
		}

		/**
		 * Payment placeholder hook for future add-ons.
		 *
		 * @param int                 $booking_id   New booking ID.
		 * @param array<string,mixed> $booking_data Booking row data.
		 */
		do_action( 'appointdash_booking_payment_placeholder', $booking_id, $booking_data );

		$booking = $this->bookings->find( $booking_id );
		if ( $booking && empty( $data['skip_emails'] ) ) {
			$this->send_booking_emails( $booking, $service, $staff, $customer, $auto_approve );
		}

		$result = array( 'success' => true, 'booking_id' => $booking_id, 'status' => $status );

		if ( ! empty( $package_warnings ) ) {
			$result['warnings'] = $package_warnings;
		}

		return $result;
	}

	/**
	 * Length to use when an existing booking is edited.
	 *
	 * @param object              $booking    Current booking row.
	 * @param object              $service    Selected service row.
	 * @param int                 $service_id Selected service ID.
	 * @param array<string,mixed> $data       Submitted edit data.
	 */
	private function resolve_edit_duration( object $booking, object $service, int $service_id, array $data ): int {
		$override = (int) ( $data['duration_minutes'] ?? 0 );

		if ( $override > 0 ) {
			return $override;
		}

		$service_changed = $service_id !== (int) $booking->service_id;
		$current         = (int) $booking->duration_minutes;

		return ( ! $service_changed && $current > 0 ) ? $current : (int) $service->duration_minutes;
	}

	/**
	 * The length option the customer picked, or null when the service offers none.
	 *
	 * Group sessions are excluded: a class runs for as long as the class runs, so
	 * letting one attendee pick a different length would break the shared slot.
	 *
	 * @param array<string,mixed> $data Submitted booking data.
	 * @return object|null
	 */
	private function resolve_duration_option( object $service, int $service_id, array $data ) {
		$option_id = (int) ( $data['duration_id'] ?? 0 );

		if ( $option_id <= 0 || $this->availability->capacity_for( $service ) > 1 ) {
			return null;
		}


		return null;
	}

	/**
	 * This booking's length: an explicit override when given, otherwise the service
	 * duration, plus any extra minutes for this booking. The override applies to this
	 * booking alone — the service definition is never rewritten.
	 *
	 * @param object              $service         Service row.
	 * @param array<string,mixed> $data            Submitted booking data.
	 * @param int                 $added_minutes Extra minutes for this booking.
	 */
	private function resolve_duration( object $service, array $data, int $added_minutes ): int {
		// A group session runs for as long as the session runs. Letting one attendee's
		// add-ons or override stretch it would give them a different start/end from the
		// rest of the class, which is both wrong for the business and the thing that
		// used to knock them out of the shared slot entirely.
		if ( $this->availability->capacity_for( $service ) > 1 ) {
			return max( 1, (int) $service->duration_minutes );
		}

		$override = (int) ( $data['duration_minutes'] ?? 0 );
		$base     = $override > 0 ? $override : (int) $service->duration_minutes;

		return max( 1, $base + max( 0, $added_minutes ) );
	}

	/**
	 * Booking price: service price times places, plus any extra amount for this booking.
	 *
	 * That extra amount is charged once per booking, not per person. Null price stays
	 * null when nothing was added, so a free service keeps showing "—" not "0.00".
	 *
	 * @param object     $service        Service row.
	 * @param float      $added          Extra amount for this booking.
	 * @param int        $seats          Places booked.
	 * @param float|null $price_override Price of the chosen length option, if any.
	 */
	private function booking_price( object $service, float $added, int $seats = 1, ?float $price_override = null ): ?float {
		$base  = null !== $price_override ? $price_override : ( null === $service->price_amount ? null : (float) $service->price_amount );
		$seats = max( 1, $seats );

		if ( null === $base && $added <= 0.0 ) {
			return null;
		}

		return round( ( (float) $base * $seats ) + $added, 2 );
	}

	/**
	 * Places to book, clamped to what this service allows per booking.
	 *
	 * @param object              $service Service row.
	 * @param array<string,mixed> $data    Submitted booking data.
	 */
	private function resolve_seats( object $service, array $data ): int {
		$requested = max( 1, (int) ( $data['seats'] ?? 1 ) );

		return min( $requested, $this->availability->max_per_booking_for( $service ) );
	}

	/**
	 * Why the slot could not be taken.
	 *
	 * "No longer available" is wrong — and confusing — when the session is still open
	 * but has fewer places left than the party asked for, so that case is re-checked
	 * for a single place and reported as a capacity problem instead.
	 */
	private function slot_unavailable_message(
		object $service,
		int $service_id,
		int $staff_id,
		int $location_id,
		string $date_local,
		string $timezone,
		string $starts_utc,
		string $ends_utc,
		int $duration,
		int $seats
	): string {
		$generic = __( 'This time slot is no longer available.', 'appointdash' );

		if ( $seats < 2 || $this->availability->capacity_for( $service ) < 2 ) {
			return $generic;
		}

		$fits_one = $this->availability->is_slot_available(
			array(
				'service_id'       => $service_id,
				'staff_id'         => $staff_id,
				'location_id'      => $location_id,
				'date_from'        => $date_local,
				'date_to'          => $date_local,
				'timezone'         => $timezone,
				'starts_at_utc'    => $starts_utc,
				'duration_minutes' => $duration,
				'seats'            => 1,
			)
		);

		if ( ! $fits_one ) {
			return $generic;
		}

		$left = $this->availability->seats_left_for( $service, $service_id, $staff_id, $starts_utc, $ends_utc );

		return sprintf(
			/* translators: 1: places requested, 2: places still free in the session */
			_n(
				'Only %2$d place is left in this session, and you asked for %1$d.',
				'Only %2$d places are left in this session, and you asked for %1$d.',
				$left,
				'appointdash'
			),
			$seats,
			$left
		);
	}

	/**
	 * Whether this customer would exceed the per-booking place limit for a group slot.
	 *
	 * Counts places they already hold in the same session, so a limit of 3 cannot be
	 * beaten by booking 2 and then 2 more.
	 *
	 * @param object $service Service row.
	 * @return string|null Error message, or null when within the limit.
	 */
	private function seat_limit_error(
		object $service,
		int $customer_id,
		int $service_id,
		int $staff_id,
		string $starts_utc,
		string $ends_utc,
		int $seats,
		int $exclude_booking_id = 0
	): ?string {
		if ( $this->availability->capacity_for( $service ) < 2 ) {
			return null;
		}

		$limit = $this->availability->max_per_booking_for( $service );
		$held  = $this->bookings->customer_group_slot_seats(
			$customer_id,
			$service_id,
			$staff_id,
			$starts_utc,
			$ends_utc,
			$exclude_booking_id
		);

		if ( $held + $seats <= $limit ) {
			return null;
		}

		if ( $held > 0 ) {
			return sprintf(
				/* translators: 1: places already booked, 2: maximum places per booking */
				__( 'You already have %1$d of the %2$d places you can book in this session.', 'appointdash' ),
				$held,
				$limit
			);
		}

		return sprintf(
			/* translators: %d: maximum places one customer may book in a session */
			_n(
				'You can book up to %d place in this session.',
				'You can book up to %d places in this session.',
				$limit,
				'appointdash'
			),
			$limit
		);
	}







	/**
	 * Whether a customer is past the cancellation cutoff for this booking start time.
	 */
	protected function customer_cancellation_cutoff_passed( object $booking ): bool {
		$cutoff_hours = (int) $this->settings->get( 'cancellation_cutoff_hours', 24 );
		try {
			$cutoff_time = ( new \DateTimeImmutable( (string) $booking->starts_at_utc, new \DateTimeZone( 'UTC' ) ) )
				->modify( '-' . $cutoff_hours . ' hours' )
				->getTimestamp();
		} catch ( \Exception $e ) {
			return true;
		}

		return time() > $cutoff_time;
	}



	/**
	 * Whether new bookings and reschedules are auto-accepted.
	 */
	public function is_auto_approval(): bool {
		return 'auto' === (string) $this->settings->get( 'booking_approval_mode', 'manual' );
	}

	protected function send_booking_emails( object $booking, object $service, object $staff, object $customer, bool $auto_approve ): void {
		$placeholders = $this->email->booking_placeholders( $booking, $service, $staff, $customer );

		if ( $auto_approve ) {
			$this->email->send_template( 'booking_approved', $customer->email, $placeholders, (int) $booking->id );
			return;
		}

		$this->email->send_template( 'booking_received', $customer->email, $placeholders, (int) $booking->id );

		$admin_email = $this->settings->get( 'admin_notification_email', get_option( 'admin_email' ) );
		if ( $admin_email ) {
			$this->email->send_template( 'admin_new_booking', $admin_email, $placeholders, (int) $booking->id );
		}
	}

	/**
	 * @return array{success:bool,errors?:string[]}
	 */
	/**
	 * Send the booking email for a booking whose creation deliberately suppressed it.
	 */
	public function notify_booking_created( int $booking_id ): void {
		$booking = $this->bookings->find( $booking_id );

		if ( ! $booking ) {
			return;
		}

		$service  = $this->services->find( (int) $booking->service_id );
		$staff    = $this->staff->find( (int) $booking->staff_id );
		$customer = $this->customers->find( (int) $booking->customer_id );

		if ( ! $service || ! $staff || ! $customer ) {
			return;
		}

		$this->send_booking_emails( $booking, $service, $staff, $customer, 'confirmed' === (string) $booking->status );
	}

	public function approve( int $booking_id, int $approved_by ): array {
		$booking = $this->bookings->find( $booking_id );
		if ( ! $booking || 'pending' !== $booking->status ) {
			return array( 'success' => false, 'errors' => array( __( 'Booking cannot be approved.', 'appointdash' ) ) );
		}

		$locked = $this->with_staff_slot_lock(
			(int) $booking->staff_id,
			function () use ( $booking_id, $approved_by ) {
				$booking = $this->bookings->find( $booking_id );
				if ( ! $booking || 'pending' !== $booking->status ) {
					return array( 'success' => false, 'errors' => array( __( 'Booking cannot be approved.', 'appointdash' ) ) );
				}

				if ( ! $this->availability->is_slot_available(
					array(
						'service_id'         => (int) $booking->service_id,
						'staff_id'           => (int) $booking->staff_id,
						'location_id'        => (int) ( $booking->location_id ?? 0 ),
						'date_from'          => substr( DateTimeHelper::utc_to_local( $booking->starts_at_utc, $booking->customer_timezone ?: 'UTC' ), 0, 10 ),
						'date_to'            => substr( DateTimeHelper::utc_to_local( $booking->starts_at_utc, $booking->customer_timezone ?: 'UTC' ), 0, 10 ),
						'timezone'           => $booking->customer_timezone ?: 'UTC',
						'starts_at_utc'      => $booking->starts_at_utc,
						'exclude_booking_id' => $booking_id,
						// Validate at the booking's own length and party size: add-ons,
						// duration overrides and group seats all make it differ from
						// the service default.
						'duration_minutes'   => (int) $booking->duration_minutes,
						'seats'              => max( 1, (int) ( $booking->seats ?? 1 ) ),
					)
				) ) {
					return array( 'success' => false, 'errors' => array( __( 'This slot is no longer available.', 'appointdash' ) ) );
				}

				/**
				 * Fires before a booking is confirmed.
				 *
				 * @param int $booking_id Booking ID.
				 */
				do_action( 'appointdash_before_booking_confirmed', $booking_id );

				$this->bookings->update_booking(
					$booking_id,
					array(
						'status'          => 'confirmed',
						'approved_at_utc' => DateTimeHelper::now_utc(),
						'approved_by'     => $approved_by,
					)
				);

				$this->status_log->log( $booking_id, 'pending', 'confirmed', $approved_by );

				return array( 'success' => true );
			}
		);

		if ( empty( $locked['success'] ) ) {
			return $locked;
		}

		/**
		 * Fires after a booking is confirmed.
		 *
		 * @param int $booking_id Booking ID.
		 */
		do_action( 'appointdash_after_booking_confirmed', $booking_id );

		$booking  = $this->bookings->find( $booking_id );
		$service  = $this->services->find( (int) $booking->service_id );
		$staff    = $this->staff->find( (int) $booking->staff_id );
		$customer = $this->customers->find( (int) $booking->customer_id );

		if ( $booking && $service && $staff && $customer ) {
			$this->email->send_template(
				'booking_approved',
				$customer->email,
				$this->email->booking_placeholders( $booking, $service, $staff, $customer ),
				$booking_id
			);
		}

		return array( 'success' => true );
	}

	/**
	 * @return array{success:bool,errors?:string[]}
	 */
	public function reject( int $booking_id, int $rejected_by, ?string $note = null ): array {
		$booking = $this->bookings->find( $booking_id );
		if ( ! $booking || 'pending' !== $booking->status ) {
			return array( 'success' => false, 'errors' => array( __( 'Booking cannot be rejected.', 'appointdash' ) ) );
		}

		$this->bookings->update_booking( $booking_id, array( 'status' => 'rejected' ) );
		$this->status_log->log( $booking_id, 'pending', 'rejected', $rejected_by, $note );

		/**
		 * Fires after a booking is rejected.
		 *
		 * @param int $booking_id Booking ID.
		 */
		do_action( 'appointdash_after_booking_rejected', $booking_id );

		$service  = $this->services->find( (int) $booking->service_id );
		$staff    = $this->staff->find( (int) $booking->staff_id );
		$customer = $this->customers->find( (int) $booking->customer_id );

		if ( $service && $staff && $customer ) {
			$this->email->send_template(
				'booking_rejected',
				$customer->email,
				$this->email->booking_placeholders( $booking, $service, $staff, $customer ),
				$booking_id
			);
		}

		return array( 'success' => true );
	}

	/**
	 * Soft-delete: keep history by marking the booking archived.
	 *
	 * @return array{success:bool,errors?:string[]}
	 */
	public function archive( int $booking_id, int $archived_by ): array {
		$booking = $this->bookings->find( $booking_id );
		if ( ! $booking ) {
			return array( 'success' => false, 'errors' => array( __( 'Booking not found.', 'appointdash' ) ) );
		}

		if ( 'archived' === $booking->status ) {
			return array( 'success' => false, 'errors' => array( __( 'Booking is already archived.', 'appointdash' ) ) );
		}

		$old_status = (string) $booking->status;
		$this->bookings->update_booking( $booking_id, array( 'status' => 'archived' ) );
		$this->status_log->log( $booking_id, $old_status, 'archived', $archived_by );

		/**
		 * Fires after a booking is archived.
		 *
		 * @param int $booking_id Booking ID.
		 */
		do_action( 'appointdash_after_booking_archived', $booking_id );

		return array( 'success' => true );
	}

	/**
	 * @return array{success:bool,errors?:string[]}
	 */
	public function cancel( int $booking_id, int $cancelled_by, ?string $reason = null, bool $is_customer = false, bool $notify = true ): array {
		$booking = $this->bookings->find( $booking_id );
		if ( ! $booking || ! in_array( $booking->status, array( 'pending', 'confirmed' ), true ) ) {
			return array( 'success' => false, 'errors' => array( __( 'Booking cannot be cancelled.', 'appointdash' ) ) );
		}

		if ( $is_customer && $this->customer_cancellation_cutoff_passed( $booking ) ) {
			return array( 'success' => false, 'errors' => array( __( 'Cancellation cutoff has passed.', 'appointdash' ) ) );
		}

		$old_status = $booking->status;
		$this->bookings->update_booking(
			$booking_id,
			array(
				'status'              => 'cancelled',
				'cancelled_at_utc'    => DateTimeHelper::now_utc(),
				'cancelled_by'        => $cancelled_by,
				'cancellation_reason' => $reason,
			)
		);
		$this->status_log->log( $booking_id, $old_status, 'cancelled', $cancelled_by, $reason );

		/**
		 * Fires after a booking is cancelled.
		 *
		 * @param int $booking_id Booking ID.
		 */
		do_action( 'appointdash_after_booking_cancelled', $booking_id );

		if ( ! $notify ) {
			return array( 'success' => true );
		}

		$service  = $this->services->find( (int) $booking->service_id );
		$staff    = $this->staff->find( (int) $booking->staff_id );
		$customer = $this->customers->find( (int) $booking->customer_id );

		if ( $service && $staff && $customer ) {
			$placeholders = $this->email->booking_placeholders( $booking, $service, $staff, $customer );
			$this->email->send_template( 'booking_cancelled_customer', $customer->email, $placeholders, $booking_id );

			$admin_email = $this->settings->get( 'admin_notification_email', get_option( 'admin_email' ) );
			if ( $admin_email ) {
				$this->email->send_template( 'booking_cancelled_admin', $admin_email, $placeholders, $booking_id );
			}
		}

		return array( 'success' => true );
	}

	/**
	 * Customer requests (or applies) a reschedule to a new slot.
	 *
	 * @return array{success:bool,auto_approved?:bool,errors?:string[]}
	 */
	public function request_reschedule( int $booking_id, string $starts_at_utc ): array {
		$booking = $this->bookings->find( $booking_id );
		if ( ! $booking || ! in_array( $booking->status, array( 'pending', 'confirmed' ), true ) ) {
			return array( 'success' => false, 'errors' => array( __( 'Booking cannot be rescheduled.', 'appointdash' ) ) );
		}

		if ( '' === $starts_at_utc ) {
			return array( 'success' => false, 'errors' => array( __( 'Please select a new date and time.', 'appointdash' ) ) );
		}

		if ( $starts_at_utc === (string) $booking->starts_at_utc ) {
			return array( 'success' => false, 'errors' => array( __( 'Please choose a different time slot.', 'appointdash' ) ) );
		}

		$service  = $this->services->find( (int) $booking->service_id );
		$staff    = $this->staff->find( (int) $booking->staff_id );
		$customer = $this->customers->find( (int) $booking->customer_id );

		if ( ! $service || ! $staff || ! $customer ) {
			return array( 'success' => false, 'errors' => array( __( 'Booking data is incomplete.', 'appointdash' ) ) );
		}

		$timezone   = (string) ( $booking->customer_timezone ?: $this->settings->get( 'default_timezone', 'UTC' ) );
		$duration   = (int) $booking->duration_minutes ?: (int) $service->duration_minutes;
		$ends_utc   = DateTimeHelper::modify_utc( $starts_at_utc, $duration );
		$date_local = substr( DateTimeHelper::utc_to_local( $starts_at_utc, $timezone ), 0, 10 );

		if ( ! $this->availability->is_slot_available(
			array(
				'service_id'         => (int) $booking->service_id,
				'staff_id'           => (int) $booking->staff_id,
				'location_id'        => (int) ( $booking->location_id ?? 0 ),
				'date_from'          => $date_local,
				'date_to'            => $date_local,
				'timezone'           => $timezone,
				'starts_at_utc'      => $starts_at_utc,
				'exclude_booking_id' => $booking_id,
				'duration_minutes'   => $duration,
				'seats'              => max( 1, (int) ( $booking->seats ?? 1 ) ),
			)
		) ) {
			return array( 'success' => false, 'errors' => array( __( 'This time slot is no longer available.', 'appointdash' ) ) );
		}

		// Moving into a session the customer already has places in must not push them
		// past the per-booking limit; their current booking is excluded from the count.
		$seat_limit = $this->seat_limit_error(
			$service,
			(int) $booking->customer_id,
			(int) $booking->service_id,
			(int) $booking->staff_id,
			$starts_at_utc,
			$ends_utc,
			max( 1, (int) ( $booking->seats ?? 1 ) ),
			$booking_id
		);
		if ( null !== $seat_limit ) {
			return array( 'success' => false, 'errors' => array( $seat_limit ) );
		}

		if ( $this->is_auto_approval() ) {
			$this->apply_reschedule_slot(
				$booking_id,
				$starts_at_utc,
				$ends_utc,
				get_current_user_id(),
				__( 'Reschedule auto-approved.', 'appointdash' ),
				true
			);

			$updated = $this->bookings->find( $booking_id );
			if ( $updated ) {
				$this->email->send_template(
					'booking_rescheduled',
					$customer->email,
					$this->email->booking_placeholders( $updated, $service, $staff, $customer ),
					$booking_id
				);
			}

			return array( 'success' => true, 'auto_approved' => true );
		}

		$this->bookings->update_booking(
			$booking_id,
			array(
				'reschedule_requested_at_utc' => DateTimeHelper::now_utc(),
				'proposed_starts_at_utc'      => $starts_at_utc,
				'proposed_ends_at_utc'        => $ends_utc,
			)
		);

		$placeholders = $this->email->reschedule_placeholders( $booking, $service, $staff, $customer, $starts_at_utc );
		$admin_email  = $this->settings->get( 'admin_notification_email', get_option( 'admin_email' ) );
		if ( $admin_email ) {
			$this->email->send_template( 'admin_reschedule_request', $admin_email, $placeholders, $booking_id );
		}

		return array( 'success' => true, 'auto_approved' => false );
	}

	/**
	 * Admin approves a pending reschedule request (applies proposed slot).
	 *
	 * @return array{success:bool,errors?:string[]}
	 */
	public function approve_reschedule( int $booking_id, int $approved_by ): array {
		$booking = $this->bookings->find( $booking_id );
		if ( ! $booking || empty( $booking->proposed_starts_at_utc ) ) {
			return array( 'success' => false, 'errors' => array( __( 'No reschedule request to approve.', 'appointdash' ) ) );
		}

		$starts_utc = (string) $booking->proposed_starts_at_utc;
		$ends_utc   = (string) ( $booking->proposed_ends_at_utc ?: DateTimeHelper::modify_utc( $starts_utc, (int) $booking->duration_minutes ) );
		$timezone   = (string) ( $booking->customer_timezone ?: $this->settings->get( 'default_timezone', 'UTC' ) );
		$date_local = substr( DateTimeHelper::utc_to_local( $starts_utc, $timezone ), 0, 10 );

		if ( ! $this->availability->is_slot_available(
			array(
				'service_id'         => (int) $booking->service_id,
				'staff_id'           => (int) $booking->staff_id,
				'location_id'        => (int) ( $booking->location_id ?? 0 ),
				'date_from'          => $date_local,
				'date_to'            => $date_local,
				'timezone'           => $timezone,
				'starts_at_utc'      => $starts_utc,
				'exclude_booking_id' => $booking_id,
				'duration_minutes'   => (int) $booking->duration_minutes,
				'seats'              => max( 1, (int) ( $booking->seats ?? 1 ) ),
			)
		) ) {
			return array( 'success' => false, 'errors' => array( __( 'This slot is no longer available.', 'appointdash' ) ) );
		}

		$this->apply_reschedule_slot(
			$booking_id,
			$starts_utc,
			$ends_utc,
			$approved_by,
			__( 'Reschedule approved by admin.', 'appointdash' ),
			true
		);

		$updated  = $this->bookings->find( $booking_id );
		$service  = $this->services->find( (int) $booking->service_id );
		$staff    = $this->staff->find( (int) $booking->staff_id );
		$customer = $this->customers->find( (int) $booking->customer_id );

		if ( $updated && $service && $staff && $customer ) {
			$this->email->send_template(
				'booking_rescheduled',
				$customer->email,
				$this->email->booking_placeholders( $updated, $service, $staff, $customer ),
				$booking_id
			);
		}

		return array( 'success' => true );
	}

	/**
	 * Admin rejects a pending reschedule request.
	 *
	 * @return array{success:bool,errors?:string[]}
	 */
	public function reject_reschedule( int $booking_id, int $rejected_by ): array {
		$booking = $this->bookings->find( $booking_id );
		if ( ! $booking || empty( $booking->reschedule_requested_at_utc ) ) {
			return array( 'success' => false, 'errors' => array( __( 'No reschedule request to reject.', 'appointdash' ) ) );
		}

		$this->bookings->update_booking(
			$booking_id,
			array(
				'reschedule_requested_at_utc' => null,
				'proposed_starts_at_utc'      => null,
				'proposed_ends_at_utc'        => null,
			)
		);

		$this->status_log->log(
			$booking_id,
			(string) $booking->status,
			(string) $booking->status,
			$rejected_by,
			__( 'Reschedule request rejected.', 'appointdash' )
		);

		return array( 'success' => true );
	}

	/**
	 * Apply a new slot to a booking and optionally confirm pending bookings.
	 */
	private function apply_reschedule_slot(
		int $booking_id,
		string $starts_utc,
		string $ends_utc,
		int $changed_by,
		string $note,
		bool $confirm_pending = false
	): void {
		$booking = $this->bookings->find( $booking_id );
		if ( ! $booking ) {
			return;
		}

		$old_status = (string) $booking->status;
		$new_status = $old_status;
		$update     = array(
			'starts_at_utc'               => $starts_utc,
			'ends_at_utc'                 => $ends_utc,
			'reschedule_requested_at_utc' => null,
			'proposed_starts_at_utc'      => null,
			'proposed_ends_at_utc'        => null,
		);

		if ( $confirm_pending && 'pending' === $old_status ) {
			$new_status                 = 'confirmed';
			$update['status']           = 'confirmed';
			$update['approved_at_utc']  = DateTimeHelper::now_utc();
			$update['approved_by']      = $changed_by ?: null;
		}

		$time_changed = (string) $booking->starts_at_utc !== $starts_utc
			|| (string) $booking->ends_at_utc !== $ends_utc;

		$this->bookings->update_booking( $booking_id, $update );

		$this->status_log->log( $booking_id, $old_status, $new_status, $changed_by, $note );

		// Phase 7.3: a new slot deserves one fresh reminder — clear both the Cron marker
		// and any prior reminder rows for this booking.
		if ( $time_changed && 'confirmed' === $new_status ) {
			$this->clear_reminder_markers( $booking_id );
		}

		if ( 'pending' === $old_status && 'confirmed' === $new_status ) {
			/**
			 * Fires after a booking is confirmed.
			 *
			 * @param int $booking_id Booking ID.
			 */
			do_action( 'appointdash_after_booking_confirmed', $booking_id );
		} elseif ( 'confirmed' === $new_status ) {
			/**
			 * Fires after a confirmed booking is updated (e.g. reschedule).
			 *
			 * @param int    $booking_id      Booking ID.
			 * @param string $previous_status Status before the update.
			 */
			do_action( 'appointdash_after_booking_updated', $booking_id, $old_status );
		}
	}

	/**
	 * Update admin-editable booking fields using the same slot validation rules.
	 *
	 * @param array<string,mixed> $data service_id, staff_id, location_id, customer_id, starts_at_utc, customer_note, admin_note, status,
	 *                                  optional series_edit_scope (this|following|all).
	 * @return array{success:bool,updated?:int,errors?:string[],warnings?:string[]}
	 */
	public function update_basic( int $booking_id, array $data ): array {
		$booking = $this->bookings->find( $booking_id );
		if ( ! $booking ) {
			return array( 'success' => false, 'errors' => array( __( 'Booking not found.', 'appointdash' ) ) );
		}

		$scope = 'this';

		/**
		 * Short-circuit a booking update.
		 *
		 * An add-on that edits more than this one booking returns its own
		 * result array and the single-booking path below does not run.
		 *
		 * @param array<string,mixed>|null $result     Null to continue normally.
		 * @param int                      $booking_id Booking being edited.
		 * @param array<string,mixed>      $data       Submitted fields.
		 * @param string                   $scope      this | following | all.
		 * @param object                   $booking    The booking row.
		 */
		$handled = apply_filters( 'appointdash_pre_update_booking', null, $booking_id, $data, $scope, $booking );
		if ( is_array( $handled ) ) {
			return $handled;
		}

		$result = $this->apply_basic_update( $booking_id, $data );
		if ( ! empty( $result['success'] ) ) {
			$result['updated'] = 1;
		}
		return $result;
	}



	/**
	 * @param array<string,mixed> $data
	 * @return array{success:bool,errors?:string[]}
	 */
	protected function apply_basic_update( int $booking_id, array $data ): array {
		$booking = $this->bookings->find( $booking_id );
		if ( ! $booking ) {
			return array( 'success' => false, 'errors' => array( __( 'Booking not found.', 'appointdash' ) ) );
		}

		$service_id  = (int) ( $data['service_id'] ?? $booking->service_id );
		$staff_id    = (int) ( $data['staff_id'] ?? $booking->staff_id );
		$location_id = (int) ( $data['location_id'] ?? ( $booking->location_id ?? 0 ) );
		$customer_id = (int) ( $data['customer_id'] ?? $booking->customer_id );
		$starts_utc  = (string) ( $data['starts_at_utc'] ?? $booking->starts_at_utc );
		$timezone    = (string) ( $data['customer_timezone'] ?? ( $booking->customer_timezone ?: $this->settings->get( 'default_timezone', 'UTC' ) ) );
		$status      = (string) ( $data['status'] ?? $booking->status );

		$service  = $this->services->find( $service_id );
		$staff    = $this->staff->find( $staff_id );
		$customer = $this->customers->find( $customer_id );

		$errors = array();
		if ( ! $service || 'active' !== $service->status ) {
			$errors[] = __( 'Selected service is not available.', 'appointdash' );
		}
		if ( ! $staff || 'active' !== $staff->status ) {
			$errors[] = __( 'Selected staff member is not available.', 'appointdash' );
		}
		if ( ! $customer ) {
			$errors[] = __( 'Customer profile not found.', 'appointdash' );
		}
		if ( '' === $starts_utc ) {
			$errors[] = __( 'Appointment time is required.', 'appointdash' );
		}

		if ( ! empty( $errors ) ) {
			return array( 'success' => false, 'errors' => $errors );
		}

		// Editing a booking must not silently drop a per-booking duration override or the
		// minutes added for this booking — only a change of service resets the length.
		$duration   = $this->resolve_edit_duration( $booking, $service, $service_id, $data );
		$ends_utc   = DateTimeHelper::modify_utc( $starts_utc, $duration );
		$date_local = substr( DateTimeHelper::utc_to_local( $starts_utc, $timezone ), 0, 10 );

		// Only pending/confirmed bookings hold inventory. Cancelled/rejected/etc. must still
		// be editable (notes, customer, time metadata) without slot validation.
		$holds_slot = in_array( $status, array( 'pending', 'confirmed' ), true );
		$slot_unchanged = (
			$starts_utc === (string) $booking->starts_at_utc
			&& $staff_id === (int) $booking->staff_id
			&& $service_id === (int) $booking->service_id
			&& $location_id === (int) ( $booking->location_id ?? 0 )
		);

		if ( $holds_slot && ! $slot_unchanged ) {
			if ( ! $this->availability->is_slot_available(
				array(
					'service_id'         => $service_id,
					'staff_id'           => $staff_id,
					'location_id'        => $location_id,
					'date_from'          => $date_local,
					'date_to'            => $date_local,
					'timezone'           => $timezone,
					'starts_at_utc'      => $starts_utc,
					'exclude_booking_id' => $booking_id,
					'allow_past'         => true,
					'duration_minutes'   => $duration,
				)
			) ) {
				return array( 'success' => false, 'errors' => array( __( 'This time slot is no longer available.', 'appointdash' ) ) );
			}
		}

		$old_status = (string) $booking->status;
		$update     = array(
			'location_id'   => $location_id > 0 ? $location_id : null,
			'service_id'    => $service_id,
			'staff_id'      => $staff_id,
			'customer_id'   => $customer_id,
			'starts_at_utc' => $starts_utc,
			'ends_at_utc'   => $ends_utc,
			'customer_note' => $data['customer_note'] ?? null,
			'admin_note'    => $data['admin_note'] ?? null,
			'status'        => $status,
		);

		// Clearing the flag once admin has changed the appointment time.
		if ( $starts_utc !== (string) $booking->starts_at_utc ) {
			$update['reschedule_requested_at_utc'] = null;
			$update['proposed_starts_at_utc']      = null;
			$update['proposed_ends_at_utc']        = null;
		}

		$this->bookings->update_booking( $booking_id, $update );

		if ( $starts_utc !== (string) $booking->starts_at_utc && 'confirmed' === $status ) {
			$this->clear_reminder_markers( $booking_id );
		}

		if ( $old_status !== $status ) {
			$this->status_log->log( $booking_id, $old_status, $status, get_current_user_id(), __( 'Booking updated from admin.', 'appointdash' ) );
		}

		if ( 'confirmed' === $status && 'confirmed' !== $old_status ) {
			/**
			 * Fires after a booking is confirmed.
			 *
			 * @param int $booking_id Booking ID.
			 */
			do_action( 'appointdash_after_booking_confirmed', $booking_id );
		} elseif ( 'cancelled' === $status && 'cancelled' !== $old_status ) {
			/**
			 * Fires after a booking is cancelled.
			 *
			 * @param int $booking_id Booking ID.
			 */
			do_action( 'appointdash_after_booking_cancelled', $booking_id );
		} elseif ( 'rejected' === $status && 'rejected' !== $old_status ) {
			/**
			 * Fires after a booking is rejected.
			 *
			 * @param int $booking_id Booking ID.
			 */
			do_action( 'appointdash_after_booking_rejected', $booking_id );
		} elseif ( 'archived' === $status && 'archived' !== $old_status ) {
			/**
			 * Fires after a booking is archived.
			 *
			 * @param int $booking_id Booking ID.
			 */
			do_action( 'appointdash_after_booking_archived', $booking_id );
		} else {
			/**
			 * Fires after admin updates booking fields.
			 *
			 * @param int    $booking_id      Booking ID.
			 * @param string $previous_status Status before the update.
			 */
			do_action( 'appointdash_after_booking_updated', $booking_id, $old_status );
		}

		return array( 'success' => true );
	}





	/**
	 * Flag a Google-driven change that could not be applied (admin review).
	 */
	public function flag_google_sync_conflict( int $booking_id, string $message ): void {
		$booking = $this->bookings->find( $booking_id );
		if ( ! $booking ) {
			return;
		}

		$stamp = DateTimeHelper::now_utc();
		$line  = sprintf( '[Google sync %s] %s', $stamp, $message );
		$note  = trim( (string) ( $booking->admin_note ?? '' ) );
		$note  = '' === $note ? $line : $line . "\n" . $note;

		$this->bookings->update_booking(
			$booking_id,
			array( 'admin_note' => $note )
		);

		$this->status_log->log(
			$booking_id,
			(string) $booking->status,
			(string) $booking->status,
			0,
			$message
		);
	}

	/**
	 * Drop reminder sent markers so a rescheduled confirmed booking can remind once more.
	 */
	protected function clear_reminder_markers( int $booking_id ): void {
		( new NotificationLogRepository() )->clear_for_booking( $booking_id, 'appointment_reminder' );
		( new EmailLogRepository() )->clear_for_booking( $booking_id, 'appointment_reminder' );
	}

	/**
	 * Serialize create/approve against the same staff to reduce double-book races.
	 *
	 * @template T
	 * @param callable():T $callback
	 * @return T|array{success:bool,errors:string[]}
	 */
	protected function with_staff_slot_lock( int $staff_id, callable $callback ) {
		global $wpdb;

		$key = 'appointdash_staff_book_' . max( 0, $staff_id );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$got = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $key ) );

		if ( 1 !== $got ) {
			return array(
				'success' => false,
				'errors'  => array( __( 'Could not reserve this time slot. Please try again.', 'appointdash' ) ),
			);
		}

		try {
			return $callback();
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) );
		}
	}
}
