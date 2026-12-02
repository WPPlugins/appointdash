<?php
/**
 * Services admin CRUD.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Admin\Pages;

use AmtekBooking\Admin\View;
use AmtekBooking\Database\Repositories\AvailabilityExceptionRepository;
use AmtekBooking\Database\Repositories\ServiceRepository;
use AmtekBooking\Database\Repositories\SettingsRepository;
use AmtekBooking\Database\Repositories\StaffRepository;
use AmtekBooking\Database\Repositories\WorkingHoursRepository;
use AmtekBooking\Support\AdminUrl;
use AmtekBooking\Support\Currencies;
use AmtekBooking\Support\DateTime as DateTimeHelper;
use AmtekBooking\Support\Sanitizer;
use AmtekBooking\Support\ScheduleRows;
use AmtekBooking\Support\Validator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ServicesPage {

	private ServiceRepository $service_repo;
	private StaffRepository $staff_repo;
	private AvailabilityExceptionRepository $exception_repo;
	private SettingsRepository $settings_repo;
	private WorkingHoursRepository $hours_repo;

	public function __construct() {
		$this->service_repo   = new ServiceRepository();
		$this->staff_repo     = new StaffRepository();
		$this->exception_repo = new AvailabilityExceptionRepository();
		$this->settings_repo  = new SettingsRepository();
		$this->hours_repo     = new WorkingHoursRepository();
	}

	public function register_handlers(): void {
		add_action( 'admin_init', array( $this, 'handle_requests' ) );
	}

	public function handle_requests(): void {
		if ( ! isset( $_GET['page'] ) || 'appointdash-services' !== $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}

		if ( isset( $_GET['action'], $_GET['id'], $_GET['_wpnonce'] ) && 'delete' === $_GET['action'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			$this->handle_delete();
			return;
		}

		if ( isset( $_POST['appointdash_service_nonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			check_admin_referer( 'appointdash_service_save', 'appointdash_service_nonce' );
			if ( isset( $_POST['appointdash_exception_save'] ) ) {
				$this->handle_exception_save();
			} elseif ( isset( $_POST['appointdash_exception_delete'] ) ) {
				$this->handle_exception_delete();
			} elseif ( isset( $_POST['appointdash_service_save'] ) ) {
				$this->handle_save();
			}
		}
	}

	public function render(): void {
		if ( ! current_user_can( 'appointdash_manage_services' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage services.', 'appointdash' ) );
		}

		$action = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : 'list'; // phpcs:ignore WordPress.Security.NonceVerification

		if ( in_array( $action, array( 'add', 'edit' ), true ) ) {
			$this->render_form( $action );
			return;
		}

		$this->render_list();
	}

	private function render_list(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$filters = array(
			'search'      => isset( $_GET['search'] ) ? sanitize_text_field( wp_unslash( $_GET['search'] ) ) : '',
			'status'      => isset( $_GET['status'] ) ? Sanitizer::status( sanitize_text_field( wp_unslash( $_GET['status'] ) ), array( 'active', 'inactive' ), '' ) : '',
			'sort_by'     => isset( $_GET['sort_by'] ) ? sanitize_text_field( wp_unslash( $_GET['sort_by'] ) ) : 'sort_order',
			'order'       => isset( $_GET['order'] ) ? sanitize_text_field( wp_unslash( $_GET['order'] ) ) : 'asc',
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$services = $this->service_repo->search_and_filter( $filters );
		View::render(
			'services/list',
			array(
				'services'         => $services,
				'filters'          => $filters,
				'notice'           => $this->get_notice(),
				'errors'           => $this->get_errors(),
			)
		);
	}

	private function render_form( string $action ): void {
		$id   = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$item = 'edit' === $action ? $this->service_repo->find( $id ) : null;

		if ( 'edit' === $action && ! $item ) {
			wp_die( esc_html__( 'Service not found.', 'appointdash' ) );
		}

		$service_id = $item ? (int) $item->id : 0;
		$staff      = $this->staff_repo->all_active_first();
		$assigned   = $service_id ? $this->service_repo->get_staff_ids( $service_id ) : array();

		View::render(
			'services/form',
			array(
				'action'             => $action,
				'item'               => $item,
				'staff'              => $staff,
				'assigned'           => $assigned,
				'currencies'         => Currencies::options(),
				'exceptions'         => $service_id ? $this->exception_repo->get_for_service( $service_id ) : array(),
				'schedule'           => $service_id ? $this->hours_repo->get_for_service( $service_id ) : array(),
				'durations'          => array(),
				'weekdays'           => DateTimeHelper::weekday_labels(),
				'timezone'           => (string) $this->settings_repo->get( 'default_timezone', 'UTC' ),
				'notice'             => $this->get_notice(),
				'errors'             => $this->get_errors(),
			)
		);
	}

	private function handle_save(): void {
		if ( ! current_user_can( 'appointdash_manage_services' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
		}

		check_admin_referer( 'appointdash_service_save', 'appointdash_service_nonce' );

		$id                    = absint( $_POST['service_id'] ?? 0 );
		$name                  = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
		$slug                  = sanitize_title( wp_unslash( $_POST['slug'] ?? '' ) );
		if ( '' === $slug ) {
			$slug = Sanitizer::slug( $name );
		}
		$description           = sanitize_textarea_field( wp_unslash( $_POST['description'] ?? '' ) );
		$photo_id              = absint( wp_unslash( $_POST['photo_id'] ?? 0  ) );
		$duration              = Sanitizer::positive_int( absint( wp_unslash( $_POST['duration_minutes'] ?? 0 ) ) );
		$buffer_before         = absint( wp_unslash( $_POST['buffer_before_minutes'] ?? 0  ) );
		$buffer_after          = absint( wp_unslash( $_POST['buffer_after_minutes'] ?? 0  ) );
		$slot_interval         = Sanitizer::positive_int( absint( wp_unslash( $_POST['slot_interval_minutes'] ?? 0 ) ) );
		$price_amount          = Sanitizer::decimal( sanitize_text_field( wp_unslash( $_POST['price_amount'] ?? '' ) ) );
		$price_currency        = strtoupper( sanitize_text_field( wp_unslash( $_POST['price_currency'] ?? 'USD' ) ) );
		$status                = Sanitizer::status( sanitize_text_field( wp_unslash( $_POST['status'] ?? 'active' ) ), array( 'active', 'inactive' ), 'active' );
		$sort_order            = absint( wp_unslash( $_POST['sort_order'] ?? 0  ) );
		$staff_ids = array_values( array_unique( array_filter( array_map( 'absint', is_array( $_POST['staff_ids'] ?? null ) ? wp_unslash( $_POST['staff_ids'] ) : array() ) ) ) );


		$deposit_type  = Sanitizer::status( sanitize_text_field( wp_unslash( $_POST['deposit_type'] ?? 'none' ) ), array( 'none', 'percentage', 'fixed' ), 'none' );
		$deposit_value = (float) ( Sanitizer::decimal( sanitize_text_field( wp_unslash( $_POST['deposit_value'] ?? '0' ) ) ) ?? 0 );
		if ( 'percentage' === $deposit_type ) {
			$deposit_value = max( 0.0, min( 100.0, $deposit_value ) );
		} else {
			$deposit_value = max( 0.0, $deposit_value );
		}

		$capacity        = max( 1, Sanitizer::positive_int( absint( wp_unslash( $_POST['capacity'] ?? 1 ) ) ) );
		$max_per_booking = max( 1, Sanitizer::positive_int( absint( wp_unslash( $_POST['max_per_booking'] ?? 1 ) ) ) );
		$is_virtual      = empty( $_POST['is_virtual'] ) ? 0 : 1;

		// A service schedule is optional: unticked clears it and the service is
		// bookable whenever its staff and location are (see
		// AvailabilityService::get_day_windows).
		// Two shapes share one grid: an opening window per day, or a list of start
		// times. Only the chosen one is read, so switching mode replaces the
		// timetable rather than merging the two into a contradictory schedule.
		$limit_schedule = ! empty( $_POST['limit_schedule'] );
		$schedule_mode  = 'times' === sanitize_text_field( wp_unslash( $_POST['schedule_mode'] ?? 'window' ) ) ? 'times' : 'window';

		if ( ! $limit_schedule ) {
			$schedule = array( 'rows' => array(), 'errors' => array() );
		} elseif ( 'times' === $schedule_mode ) {
			$schedule = ScheduleRows::parse_times( ScheduleRows::posted( 'service_times', 'appointdash_service_save', 'appointdash_service_nonce' ) );
		} else {
			$schedule = ScheduleRows::parse( ScheduleRows::posted( 'service_hours', 'appointdash_service_save', 'appointdash_service_nonce' ) );
		}

		$duration_options = array(
			'rows'   => array(),
			'errors' => array(),
		);

		$errors = array_merge(
			$schedule['errors'],
			$duration_options['errors'],
			Validator::required_string( $name, __( 'Service name', 'appointdash' ) ),
			Validator::positive_minutes( $duration, __( 'Duration', 'appointdash' ) ),
			Validator::positive_minutes( $slot_interval, __( 'Slot interval', 'appointdash' ) ),
			Validator::non_negative_minutes( $buffer_before, __( 'Buffer before', 'appointdash' ) ),
			Validator::non_negative_minutes( $buffer_after, __( 'Buffer after', 'appointdash' ) ),
			Validator::currency( $price_currency )
		);

		if ( $limit_schedule && empty( $schedule['rows'] ) && empty( $schedule['errors'] ) ) {
			$errors[] = 'times' === $schedule_mode
				? __( 'Add at least one start time, or turn off the set-times option.', 'appointdash' )
				: __( 'Choose at least one day this service is offered, or turn off the set-times option.', 'appointdash' );
		}

		if ( $this->service_repo->slug_exists( $slug, $id ) ) {
			$errors[] = __( 'That slug is already in use.', 'appointdash' );
		}

		if ( ! empty( $errors ) ) {
			$this->store_errors( $errors );
			$redirect = $id
				? admin_url( 'admin.php?page=appointdash-services&action=edit&id=' . $id )
				: admin_url( 'admin.php?page=appointdash-services&action=add' );
			wp_safe_redirect( AdminUrl::with_tab( $redirect ) );
			exit;
		}

		$data = array(
			'name'                  => $name,
			'slug'                  => $slug,
			'description'           => $description ?: null,
			'photo_id'              => $photo_id > 0 ? $photo_id : null,
			'duration_minutes'      => $duration,
			'buffer_before_minutes' => $buffer_before,
			'buffer_after_minutes'  => $buffer_after,
			'slot_interval_minutes' => $slot_interval,
			'price_amount'          => $price_amount,
			'price_currency'        => $price_currency,
			'deposit_type'          => $deposit_type,
			'deposit_value'         => $deposit_value,
			'capacity'              => $capacity,
			'max_per_booking'       => $max_per_booking,
			'is_virtual'            => $is_virtual,
			'status'                => $status,
			'sort_order'            => $sort_order,
		);

		if ( $id > 0 ) {
			$this->service_repo->update_service( $id, $data );
			$service_id = $id;
			$message    = 'updated';
		} else {
			$service_id = $this->service_repo->create( $data );
			$message = 'created';
		}

		$this->service_repo->sync_staff( $service_id, $staff_ids );
		$this->hours_repo->replace_for_service(
			$service_id,
			$schedule['rows'],
			(string) $this->settings_repo->get( 'default_timezone', 'UTC' )
		);
		$this->store_notice( $message );

		$redirect = 'created' === $message
			? admin_url( 'admin.php?page=appointdash-services' )
			: AdminUrl::with_tab( admin_url( 'admin.php?page=appointdash-services&action=edit&id=' . $service_id ) );
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Read the posted length options.
	 *
	 * A blank row is how the repeater leaves a line the admin added and then thought
	 * better of, so it is skipped rather than rejected. An empty price means "use the
	 * service price", which is why it is stored as null and not as zero.
	 *
	 * @param mixed $raw Posted rows.
	 * @return array{rows: array<int,array<string,mixed>>, errors: string[]}
	 */
	private function parse_duration_options( mixed $raw ): array {
		$rows   = array();
		$errors = array();

		if ( ! is_array( $raw ) ) {
			return array( 'rows' => array(), 'errors' => array() );
		}

		foreach ( $raw as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$label   = sanitize_text_field( wp_unslash( $row['label'] ?? '' ) );
			$minutes = (int) ( $row['minutes'] ?? 0 );
			$price   = trim( (string) ( $row['price'] ?? '' ) );

			if ( '' === $label && $minutes <= 0 && '' === $price ) {
				continue;
			}

			if ( '' === $label ) {
				$errors[] = __( 'Every length option needs a name, such as “60 minutes”.', 'appointdash' );
				continue;
			}

			if ( $minutes <= 0 ) {
				$errors[] = sprintf(
					/* translators: %s: the name of a length option */
					__( '“%s” needs a length in minutes.', 'appointdash' ),
					$label
				);
				continue;
			}

			$rows[] = array(
				'label'            => $label,
				'duration_minutes' => $minutes,
				'price_amount'     => '' === $price ? null : (float) $price,
			);
		}

		return array( 'rows' => $rows, 'errors' => $errors );
	}

	private function handle_delete(): void {
		if ( ! current_user_can( 'appointdash_manage_services' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
		}

		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'appointdash_delete_service_' . $id );

		if ( $this->service_repo->has_bookings( $id ) ) {
			$this->service_repo->set_inactive( $id );
			$this->store_notice( 'deactivated' );
		} else {
			$this->exception_repo->delete_all_for_owner( 'service', $id );
			$this->hours_repo->replace_for_service( $id, array(), '' );
			$this->service_repo->delete( $id );
			$this->store_notice( 'deleted' );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=appointdash-services' ) );
		exit;
	}

	private function handle_exception_save(): void {
		if ( ! current_user_can( 'appointdash_manage_services' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
		}

		check_admin_referer( 'appointdash_service_save', 'appointdash_service_nonce' );

		$service_id = absint( $_POST['service_id'] ?? 0 );
		if ( ! $service_id || ! $this->service_repo->find( $service_id ) ) {
			wp_die( esc_html__( 'Service not found.', 'appointdash' ) );
		}

		$exception_type = Sanitizer::status( sanitize_text_field( wp_unslash( $_POST['exception_type'] ?? 'day_off' ) ),
			array( 'day_off', 'blocked' ),
			'day_off'
		);
		$date           = sanitize_text_field( wp_unslash( $_POST['exception_date'] ?? '' ) );
		$end_date       = sanitize_text_field( wp_unslash( $_POST['exception_end_date'] ?? '' ) );
		$start_time     = Sanitizer::time( sanitize_text_field( wp_unslash( $_POST['exception_start_time'] ?? '00:00' ) ) );
		$end_time       = Sanitizer::time( sanitize_text_field( wp_unslash( $_POST['exception_end_time'] ?? '23:59' ) ) );
		$reason         = sanitize_text_field( wp_unslash( $_POST['exception_reason'] ?? '' ) );
		$timezone       = (string) $this->settings_repo->get( 'default_timezone', 'UTC' );

		$errors = Validator::required_string( $date, __( 'Start date', 'appointdash' ) );

		if ( 'day_off' === $exception_type ) {
			if ( '' === $end_date ) {
				$end_date = $date;
			}
			$errors        = array_merge( $errors, Validator::date_range( $date, $end_date ) );
			$starts_at_utc = DateTimeHelper::local_to_utc( $date . ' 00:00:00', $timezone );
			$ends_at_utc   = DateTimeHelper::local_to_utc( $end_date . ' 23:59:59', $timezone );
		} else {
			$starts_at_utc = DateTimeHelper::local_to_utc( $date . ' ' . substr( $start_time, 0, 5 ), $timezone );
			$ends_at_utc   = DateTimeHelper::local_to_utc( $date . ' ' . substr( $end_time, 0, 5 ), $timezone );
			$errors        = array_merge( $errors, Validator::time_range( $start_time, $end_time ) );
			$errors        = array_merge( $errors, Validator::datetime_range( $starts_at_utc, $ends_at_utc ) );
		}

		if ( ! empty( $errors ) ) {
			$this->store_errors( $errors );
			wp_safe_redirect( AdminUrl::with_tab( admin_url( 'admin.php?page=appointdash-services&action=edit&id=' . $service_id ), 'tab-closures' ) );
			exit;
		}

		$this->exception_repo->create(
			array(
				'owner_type'     => 'service',
				'owner_id'       => $service_id,
				'exception_type' => $exception_type,
				'starts_at_utc'  => $starts_at_utc,
				'ends_at_utc'    => $ends_at_utc,
				'local_date'     => $date,
				'reason'         => $reason ?: null,
				'created_by'     => get_current_user_id(),
			)
		);

		$this->store_notice( 'exception_added' );
		wp_safe_redirect( AdminUrl::with_tab( admin_url( 'admin.php?page=appointdash-services&action=edit&id=' . $service_id ), 'tab-closures' ) );
		exit;
	}

	private function handle_exception_delete(): void {
		if ( ! current_user_can( 'appointdash_manage_services' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
		}

		check_admin_referer( 'appointdash_service_save', 'appointdash_service_nonce' );

		$service_id   = absint( $_POST['service_id'] ?? 0 );
		$exception_id = absint( $_POST['exception_id'] ?? 0 );

		$this->exception_repo->delete_for_owner( $exception_id, 'service', $service_id );
		$this->store_notice( 'exception_deleted' );
		wp_safe_redirect( AdminUrl::with_tab( admin_url( 'admin.php?page=appointdash-services&action=edit&id=' . $service_id ), 'tab-closures' ) );
		exit;
	}

	private function store_notice( string $code ): void {
		set_transient( 'appointdash_service_notice_' . get_current_user_id(), $code, 30 );
	}

	private function store_errors( array $errors ): void {
		set_transient( 'appointdash_service_errors_' . get_current_user_id(), $errors, 30 );
	}

	private function get_notice(): string {
		$code = get_transient( 'appointdash_service_notice_' . get_current_user_id() );
		delete_transient( 'appointdash_service_notice_' . get_current_user_id() );

		$messages = array(
			'created'           => __( 'Service created.', 'appointdash' ),
			'updated'           => __( 'Service updated.', 'appointdash' ),
			'deleted'           => __( 'Service deleted.', 'appointdash' ),
			'deactivated'       => __( 'Service has bookings and was set to inactive instead of deleted.', 'appointdash' ),
			'exception_added'   => __( 'Service closure added.', 'appointdash' ),
			'exception_deleted' => __( 'Service closure removed.', 'appointdash' ),
		);

		return $messages[ $code ] ?? '';
	}

	/**
	 * @return string[]
	 */
	private function get_errors(): array {
		$errors = get_transient( 'appointdash_service_errors_' . get_current_user_id() );
		delete_transient( 'appointdash_service_errors_' . get_current_user_id() );
		return is_array( $errors ) ? $errors : array();
	}
}
