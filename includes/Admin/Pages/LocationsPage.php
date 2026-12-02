<?php
/**
 * Locations admin CRUD, hours, and assignments.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Admin\Pages;

use AmtekBooking\Admin\View;
use AmtekBooking\Database\Repositories\AvailabilityExceptionRepository;
use AmtekBooking\Database\Repositories\LocationRepository;
use AmtekBooking\Database\Repositories\ServiceRepository;
use AmtekBooking\Database\Repositories\SettingsRepository;
use AmtekBooking\Database\Repositories\StaffRepository;
use AmtekBooking\Database\Repositories\WorkingHoursRepository;
use AmtekBooking\Support\AdminUrl;
use AmtekBooking\Support\DateTime as DateTimeHelper;
use AmtekBooking\Support\Sanitizer;
use AmtekBooking\Support\ScheduleRows;
use AmtekBooking\Support\Timezone;
use AmtekBooking\Support\Validator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class LocationsPage {

	private LocationRepository $location_repo;
	private StaffRepository $staff_repo;
	private ServiceRepository $service_repo;
	private WorkingHoursRepository $hours_repo;
	private SettingsRepository $settings_repo;
	private AvailabilityExceptionRepository $exception_repo;

	public function __construct() {
		$this->location_repo  = new LocationRepository();
		$this->staff_repo     = new StaffRepository();
		$this->service_repo   = new ServiceRepository();
		$this->hours_repo     = new WorkingHoursRepository();
		$this->settings_repo  = new SettingsRepository();
		$this->exception_repo = new AvailabilityExceptionRepository();
	}

	public function register_handlers(): void {
		add_action( 'admin_init', array( $this, 'handle_requests' ) );
	}

	public function handle_requests(): void {
		if ( ! isset( $_GET['page'] ) || 'appointdash-locations' !== $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}

		if ( isset( $_GET['action'], $_GET['id'], $_GET['_wpnonce'] ) && 'delete' === $_GET['action'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			$this->handle_delete();
			return;
		}

		if ( isset( $_POST['appointdash_location_nonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			check_admin_referer( 'appointdash_location_save', 'appointdash_location_nonce' );
			if ( isset( $_POST['appointdash_exception_save'] ) ) {
				$this->handle_exception_save();
			} elseif ( isset( $_POST['appointdash_exception_delete'] ) ) {
				$this->handle_exception_delete();
			} elseif ( isset( $_POST['appointdash_location_save'] ) ) {
				$this->handle_save();
			}
		}
	}

	public function render(): void {
		if ( ! current_user_can( 'appointdash_manage_locations' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage locations.', 'appointdash' ) );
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
			'search'  => isset( $_GET['search'] ) ? sanitize_text_field( wp_unslash( $_GET['search'] ) ) : '',
			'status'  => isset( $_GET['status'] ) ? Sanitizer::status( sanitize_text_field( wp_unslash( $_GET['status'] ) ), array( 'active', 'inactive' ), '' ) : '',
			'sort_by' => isset( $_GET['sort_by'] ) ? sanitize_text_field( wp_unslash( $_GET['sort_by'] ) ) : 'sort_order',
			'order'   => isset( $_GET['order'] ) ? sanitize_text_field( wp_unslash( $_GET['order'] ) ) : 'asc',
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		View::render(
			'locations/list',
			array(
				'locations' => $this->location_repo->search_and_filter( $filters ),
				'filters'   => $filters,
				'notice'    => $this->get_notice(),
				'errors'    => $this->get_errors(),
			)
		);
	}

	private function render_form( string $action ): void {
		$id   = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$item = 'edit' === $action ? $this->location_repo->find( $id ) : null;

		if ( 'edit' === $action && ! $item ) {
			wp_die( esc_html__( 'Location not found.', 'appointdash' ) );
		}

		$location_id = $item ? (int) $item->id : 0;
		$default_tz  = (string) $this->settings_repo->get( 'default_timezone', 'UTC' );

		View::render(
			'locations/form',
			array(
				'action'            => $action,
				'item'              => $item,
				'staff'             => $this->staff_repo->all_active_first(),
				'services'          => $this->service_repo->all( 'name ASC' ),
				'assigned_staff'    => $location_id ? $this->location_repo->get_staff_ids( $location_id ) : array(),
				'assigned_services' => $location_id ? $this->location_repo->get_service_ids( $location_id ) : array(),
				'hours'             => $location_id ? $this->hours_repo->get_for_location( $location_id ) : array(),
				'exceptions'        => $location_id ? $this->exception_repo->get_for_location( $location_id ) : array(),
				'timezone'          => $item && $item->timezone ? (string) $item->timezone : $default_tz,
				'weekdays'          => DateTimeHelper::weekday_labels(),
				'timezones'         => Timezone::choices(),
				'notice'            => $this->get_notice(),
				'errors'            => $this->get_errors(),
			)
		);
	}

	private function handle_save(): void {
		if ( ! current_user_can( 'appointdash_manage_locations' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
		}

		check_admin_referer( 'appointdash_location_save', 'appointdash_location_nonce' );

		$id             = absint( $_POST['location_id'] ?? 0 );
		$name           = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
		$slug           = sanitize_title( wp_unslash( $_POST['slug'] ?? '' ) );
		if ( '' === $slug ) {
			$slug = Sanitizer::slug( $name );
		}
		$address_line_1 = sanitize_text_field( wp_unslash( $_POST['address_line_1'] ?? '' ) );
		$address_line_2 = sanitize_text_field( wp_unslash( $_POST['address_line_2'] ?? '' ) );
		$city           = sanitize_text_field( wp_unslash( $_POST['city'] ?? '' ) );
		$state          = sanitize_text_field( wp_unslash( $_POST['state'] ?? '' ) );
		$postal_code    = sanitize_text_field( wp_unslash( $_POST['postal_code'] ?? '' ) );
		$country        = \AmtekBooking\Support\Countries::normalize( sanitize_text_field( wp_unslash( $_POST['country'] ?? '' ) ) );
		$timezone       = sanitize_text_field( wp_unslash( $_POST['timezone'] ?? '' ) );
		$status         = Sanitizer::status( sanitize_text_field( wp_unslash( $_POST['status'] ?? 'active' ) ), array( 'active', 'inactive' ), 'active' );
		$sort_order  = absint( wp_unslash( $_POST['sort_order'] ?? 0 ) );
		$staff_ids   = array_values( array_unique( array_filter( array_map( 'absint', is_array( $_POST['staff_ids'] ?? null ) ? wp_unslash( $_POST['staff_ids'] ) : array() ) ) ) );
		$service_ids = array_values( array_unique( array_filter( array_map( 'absint', is_array( $_POST['service_ids'] ?? null ) ? wp_unslash( $_POST['service_ids'] ) : array() ) ) ) );

		$default_tz = (string) $this->settings_repo->get( 'default_timezone', 'UTC' );
		if ( '' === $timezone ) {
			$timezone = $default_tz;
		}

		$errors = array_merge(
			Validator::required_string( $name, __( 'Location name', 'appointdash' ) ),
			Validator::timezone( $timezone )
		);

		if ( $this->location_repo->slug_exists( $slug, $id ) ) {
			$errors[] = __( 'That slug is already in use.', 'appointdash' );
		}

		$hours_rows = ScheduleRows::parse( ScheduleRows::posted( 'working_hours', 'appointdash_location_save', 'appointdash_location_nonce' ) );
		$errors     = array_merge( $errors, $hours_rows['errors'] );

		if ( ! empty( $errors ) ) {
			$this->store_errors( $errors );
			$redirect = $id
				? admin_url( 'admin.php?page=appointdash-locations&action=edit&id=' . $id )
				: admin_url( 'admin.php?page=appointdash-locations&action=add' );
			wp_safe_redirect( AdminUrl::with_tab( $redirect ) );
			exit;
		}

		$data = array(
			'name'           => $name,
			'slug'           => $slug,
			'address_line_1' => $address_line_1 ?: null,
			'address_line_2' => $address_line_2 ?: null,
			'city'           => $city ?: null,
			'state'          => $state ?: null,
			'postal_code'    => $postal_code ?: null,
			'country'        => $country ?: null,
			'timezone'       => $timezone,
			'status'         => $status,
			'sort_order'     => $sort_order,
		);

		if ( $id > 0 ) {
			$this->location_repo->update_location( $id, $data );
			$location_id = $id;
			$message     = 'updated';
		} else {
			$location_id = $this->location_repo->create( $data );
			$message = 'created';
		}

		$this->location_repo->sync_staff( $location_id, $staff_ids );
		$this->location_repo->sync_services( $location_id, $service_ids );
		$this->hours_repo->replace_for_location( $location_id, $hours_rows['rows'], $timezone );

		$this->store_notice( $message );
		$redirect = 'created' === $message
			? admin_url( 'admin.php?page=appointdash-locations' )
			: AdminUrl::with_tab( admin_url( 'admin.php?page=appointdash-locations&action=edit&id=' . $location_id ) );
		wp_safe_redirect( $redirect );
		exit;
	}

	private function handle_delete(): void {
		if ( ! current_user_can( 'appointdash_manage_locations' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
		}

		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'appointdash_delete_location_' . $id );

		if ( $this->location_repo->has_bookings( $id ) ) {
			$this->location_repo->set_inactive( $id );
			$this->store_notice( 'deactivated' );
		} else {
			$this->location_repo->delete_with_relations( $id );
			$this->store_notice( 'deleted' );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=appointdash-locations' ) );
		exit;
	}

	private function handle_exception_save(): void {
		if ( ! current_user_can( 'appointdash_manage_locations' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
		}

		check_admin_referer( 'appointdash_location_save', 'appointdash_location_nonce' );

		$location_id    = absint( $_POST['location_id'] ?? 0 );
		$location       = $location_id ? $this->location_repo->find( $location_id ) : null;
		if ( ! $location ) {
			wp_die( esc_html__( 'Location not found.', 'appointdash' ) );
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
		$timezone       = $location->timezone
			? (string) $location->timezone
			: (string) $this->settings_repo->get( 'default_timezone', 'UTC' );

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
			wp_safe_redirect( AdminUrl::with_tab( admin_url( 'admin.php?page=appointdash-locations&action=edit&id=' . $location_id ), 'tab-exceptions' ) );
			exit;
		}

		$this->exception_repo->create(
			array(
				'owner_type'     => 'location',
				'owner_id'       => $location_id,
				'exception_type' => $exception_type,
				'starts_at_utc'  => $starts_at_utc,
				'ends_at_utc'    => $ends_at_utc,
				'local_date'     => $date,
				'reason'         => $reason ?: null,
				'created_by'     => get_current_user_id(),
			)
		);

		$this->store_notice( 'exception_added' );
		wp_safe_redirect( AdminUrl::with_tab( admin_url( 'admin.php?page=appointdash-locations&action=edit&id=' . $location_id ), 'tab-exceptions' ) );
		exit;
	}

	private function handle_exception_delete(): void {
		if ( ! current_user_can( 'appointdash_manage_locations' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
		}

		check_admin_referer( 'appointdash_location_save', 'appointdash_location_nonce' );

		$location_id  = absint( $_POST['location_id'] ?? 0 );
		$exception_id = absint( $_POST['exception_id'] ?? 0 );

		$this->exception_repo->delete_for_owner( $exception_id, 'location', $location_id );
		$this->store_notice( 'exception_deleted' );
		wp_safe_redirect( AdminUrl::with_tab( admin_url( 'admin.php?page=appointdash-locations&action=edit&id=' . $location_id ), 'tab-exceptions' ) );
		exit;
	}

	private function store_notice( string $code ): void {
		set_transient( 'appointdash_location_notice_' . get_current_user_id(), $code, 30 );
	}

	private function store_errors( array $errors ): void {
		set_transient( 'appointdash_location_errors_' . get_current_user_id(), $errors, 30 );
	}

	private function get_notice(): string {
		$code = get_transient( 'appointdash_location_notice_' . get_current_user_id() );
		delete_transient( 'appointdash_location_notice_' . get_current_user_id() );

		$messages = array(
			'created'           => __( 'Location created.', 'appointdash' ),
			'updated'           => __( 'Location updated.', 'appointdash' ),
			'deleted'           => __( 'Location deleted.', 'appointdash' ),
			'deactivated'       => __( 'Location has bookings and was set to inactive instead of deleted.', 'appointdash' ),
			'exception_added'   => __( 'Location holiday / block added.', 'appointdash' ),
			'exception_deleted' => __( 'Location holiday / block removed.', 'appointdash' ),
		);

		return $messages[ $code ] ?? '';
	}

	/**
	 * @return string[]
	 */
	private function get_errors(): array {
		$errors = get_transient( 'appointdash_location_errors_' . get_current_user_id() );
		delete_transient( 'appointdash_location_errors_' . get_current_user_id() );
		return is_array( $errors ) ? $errors : array();
	}
}
