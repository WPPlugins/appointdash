<?php
/**
 * Staff admin CRUD and availability.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Admin\Pages;

use AmtekBooking\Admin\View;
use AmtekBooking\Database\Repositories\AvailabilityExceptionRepository;
use AmtekBooking\Database\Repositories\BreakRepository;
use AmtekBooking\Database\Repositories\ServiceRepository;
use AmtekBooking\Database\Repositories\SettingsRepository;
use AmtekBooking\Database\Repositories\StaffRepository;
use AmtekBooking\Database\Repositories\WorkingHoursRepository;
use AmtekBooking\Support\AdminUrl;
use AmtekBooking\Support\DateTime as DateTimeHelper;
use AmtekBooking\Support\Labels;
use AmtekBooking\Support\Sanitizer;
use AmtekBooking\Support\ScheduleRows;
use AmtekBooking\Support\Validator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StaffPage {

	private StaffRepository $staff_repo;
	private ServiceRepository $service_repo;
	private WorkingHoursRepository $hours_repo;
	private BreakRepository $break_repo;
	private AvailabilityExceptionRepository $exception_repo;
	private SettingsRepository $settings_repo;

	public function __construct() {
		$this->staff_repo      = new StaffRepository();
		$this->service_repo    = new ServiceRepository();
		$this->hours_repo      = new WorkingHoursRepository();
		$this->break_repo      = new BreakRepository();
		$this->exception_repo  = new AvailabilityExceptionRepository();
		$this->settings_repo   = new SettingsRepository();
	}

	public function register_handlers(): void {
		add_action( 'admin_init', array( $this, 'handle_requests' ) );
	}

	public function handle_requests(): void {
		if ( ! isset( $_GET['page'] ) || 'appointdash-staff' !== $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}

		// Staff self-service: redirect to own edit URL before any admin HTML is sent
		// (app shell renders in in_admin_header, so later redirects would leave a blank page).
		if (
			! current_user_can( 'appointdash_manage_staff' )
			&& current_user_can( 'appointdash_manage_own_schedule' )
			&& empty( $_POST ) // phpcs:ignore WordPress.Security.NonceVerification
		) {
			$own = $this->staff_repo->find_by_wp_user_id( get_current_user_id() );
			if ( $own ) {
				$action = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
				$id     = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
				$panel  = isset( $_GET['appointdash_panel'] ) ? sanitize_key( wp_unslash( (string) $_GET['appointdash_panel'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
				if ( 'edit' !== $action || $id !== (int) $own->id ) {
					$url = admin_url( 'admin.php?page=appointdash-staff&action=edit&id=' . (int) $own->id );
					if ( 'profile' === $panel ) {
						$url = add_query_arg( 'appointdash_panel', 'profile', $url );
					}
					wp_safe_redirect( $url );
					exit;
				}
			}
		}

		if ( isset( $_GET['action'], $_GET['id'], $_GET['_wpnonce'] ) && 'delete' === $_GET['action'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			$this->handle_delete();
			return;
		}

		if ( isset( $_POST['appointdash_staff_nonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			check_admin_referer( 'appointdash_staff_save', 'appointdash_staff_nonce' );
			if ( isset( $_POST['appointdash_exception_save'] ) ) {
				$this->handle_exception_save();
			} elseif ( isset( $_POST['appointdash_exception_delete'] ) ) {
				$this->handle_exception_delete();
			} elseif ( isset( $_POST['appointdash_staff_save'] ) ) {
				$this->handle_save();
			}
		}
	}

	public function render(): void {
		if ( ! current_user_can( 'appointdash_manage_staff' ) && ! current_user_can( 'appointdash_manage_own_schedule' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage staff.', 'appointdash' ) );
		}

		// Staff self-service: always render own schedule (never the staff list).
		if ( ! current_user_can( 'appointdash_manage_staff' ) && current_user_can( 'appointdash_manage_own_schedule' ) ) {
			$own = $this->staff_repo->find_by_wp_user_id( get_current_user_id() );
			if ( ! $own ) {
				wp_die( esc_html__( 'No staff profile linked to your account. Ask an admin to link your WordPress user on exactly one staff member.', 'appointdash' ) );
			}
			$this->render_form( 'edit', (int) $own->id, true );
			return;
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
			'search'     => isset( $_GET['search'] ) ? sanitize_text_field( wp_unslash( $_GET['search'] ) ) : '',
			'status'     => isset( $_GET['status'] ) ? Sanitizer::status( sanitize_text_field( wp_unslash( $_GET['status'] ) ), array( 'active', 'inactive' ), '' ) : '',
			'service_id' => isset( $_GET['service_id'] ) ? absint( $_GET['service_id'] ) : 0,
			'sort_by'    => isset( $_GET['sort_by'] ) ? sanitize_text_field( wp_unslash( $_GET['sort_by'] ) ) : 'sort_order',
			'order'      => isset( $_GET['order'] ) ? sanitize_text_field( wp_unslash( $_GET['order'] ) ) : 'asc',
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$services = $this->service_repo->all( 'name ASC' );

		$staff_members = $this->staff_repo->search_and_filter( $filters );
		$staff_ids     = array_map(
			static fn( object $member ): int => (int) $member->id,
			$staff_members
		);
		View::render(
			'staff/list',
			array(
				'staff_members'  => $staff_members,
				'staff_services' => $this->staff_repo->get_service_names_map( $staff_ids ),
				'services'       => $services,
				'filters'        => $filters,
				'notice'         => $this->get_notice(),
				'errors'         => $this->get_errors(),
			)
		);
	}

	private function render_form( string $action, int $force_id = 0, bool $own_schedule_only = false ): void {
		$id   = $force_id > 0 ? $force_id : ( isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0 ); // phpcs:ignore WordPress.Security.NonceVerification
		$item = 'edit' === $action ? $this->staff_repo->find( $id ) : null;

		if ( 'edit' === $action && ! $item ) {
			wp_die( esc_html( sprintf(
				/* translators: %s: configured staff singular label (lowercase) */
				__( '%s not found.', 'appointdash' ),
				Labels::staff_singular()
			) ) );
		}

		$staff_id    = $item ? (int) $item->id : 0;
		$services    = $this->service_repo->all( 'name ASC' );
		$assigned    = $staff_id ? $this->staff_repo->get_service_ids( $staff_id ) : array();
		$hours       = $staff_id ? $this->hours_repo->get_for_staff( $staff_id ) : array();
		$breaks      = $staff_id ? $this->break_repo->get_for_staff( $staff_id ) : array();
		$exceptions  = $staff_id ? $this->exception_repo->get_for_staff( $staff_id ) : array();
		$timezone    = (string) $this->settings_repo->get( 'default_timezone', 'UTC' );
		$weekdays    = DateTimeHelper::weekday_labels();
		$wp_users    = get_users( array( 'fields' => array( 'ID', 'display_name', 'user_email' ) ) );
		$linked_users = $this->staff_repo->get_linked_wp_user_labels( $staff_id );


		View::render(
			'staff/form',
			array(
				'action'            => $action,
				'item'              => $item,
				'services'          => $services,
				'assigned'          => $assigned,
				'hours'             => $hours,
				'breaks'            => $breaks,
				'exceptions'        => $exceptions,
				'timezone'          => $timezone,
				'weekdays'          => $weekdays,
				'wp_users'          => $wp_users,
				'linked_wp_users'   => $linked_users,
				'notice'            => $this->get_notice(),
				'errors'            => $this->get_errors(),
				'own_schedule_only' => $own_schedule_only,
				'agent_profile_panel' => $own_schedule_only
					&& isset( $_GET['appointdash_panel'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					&& 'profile' === sanitize_key( wp_unslash( (string) $_GET['appointdash_panel'] ) ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			)
		);
	}

	private function handle_save(): void {
		check_admin_referer( 'appointdash_staff_save', 'appointdash_staff_nonce' );

		$id = isset( $_POST['staff_id'] ) ? absint( $_POST['staff_id'] ) : 0;

		$own_schedule_only = ! current_user_can( 'appointdash_manage_staff' ) && $this->can_manage_own( $id );
		if ( ! current_user_can( 'appointdash_manage_staff' ) && ! $own_schedule_only ) {
			wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
		}

		$hours_rows = ScheduleRows::parse( ScheduleRows::posted( 'working_hours', 'appointdash_staff_save', 'appointdash_staff_nonce' ) );
		$break_rows = ScheduleRows::parse( ScheduleRows::posted( 'breaks', 'appointdash_staff_save', 'appointdash_staff_nonce' ), __( 'breaks', 'appointdash' ) );
		$errors     = array_merge( $hours_rows['errors'], $break_rows['errors'] );

		if ( $own_schedule_only ) {
			if ( ! empty( $errors ) ) {
				$this->store_errors( $errors );
				wp_safe_redirect( AdminUrl::with_tab( admin_url( 'admin.php?page=appointdash-staff&action=edit&id=' . $id ) ) );
				exit;
			}
			$timezone = (string) $this->settings_repo->get( 'default_timezone', 'UTC' );
			$this->hours_repo->replace_for_staff( $id, $hours_rows['rows'], $timezone );
			$this->break_repo->replace_for_staff( $id, $break_rows['rows'] );
			$this->store_notice( 'updated' );
			wp_safe_redirect( AdminUrl::with_tab( admin_url( 'admin.php?page=appointdash-staff&action=edit&id=' . $id ) ) );
			exit;
		}

		$display_name = sanitize_text_field( wp_unslash( $_POST['display_name'] ?? '' ) );
		$email        = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
		$phone        = sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) );
		$photo_id     = absint( wp_unslash( $_POST['photo_id'] ?? 0  ) );
		$bio          = sanitize_textarea_field( wp_unslash( $_POST['bio'] ?? '' ) );
		$status       = Sanitizer::status( sanitize_text_field( wp_unslash( $_POST['status'] ?? 'active' ) ), array( 'active', 'inactive' ), 'active' );
		$sort_order   = absint( wp_unslash( $_POST['sort_order'] ?? 0  ) );
		$wp_user_id   = absint( wp_unslash( $_POST['wp_user_id'] ?? 0  ) );
		$service_ids = array_values( array_unique( array_filter( array_map( 'absint', is_array( $_POST['service_ids'] ?? null ) ? wp_unslash( $_POST['service_ids'] ) : array() ) ) ) );

		$errors = array_merge(
			Validator::required_string( $display_name, __( 'Display name', 'appointdash' ) ),
			Validator::email( $email, __( 'Email', 'appointdash' ) )
		);

		if ( $email && $this->staff_repo->email_in_use( $email, $id ) ) {
			$errors[] = __( 'Another staff member already uses this email address.', 'appointdash' );
		}

		if ( $wp_user_id > 0 ) {
			$linked = $this->staff_repo->find_other_by_wp_user_id( $wp_user_id, $id );
			if ( $linked ) {
				$errors[] = sprintf(
					/* translators: 1: staff display name, 2: staff id */
					__( 'That WordPress login is already linked to %1$s (staff #%2$d). Each login can only be assigned to one staff profile. Unlink it there first, or choose a different account.', 'appointdash' ),
					(string) $linked->display_name,
					(int) $linked->id
				);
			}
		}

		$hours_rows = ScheduleRows::parse( ScheduleRows::posted( 'working_hours', 'appointdash_staff_save', 'appointdash_staff_nonce' ) );
		$break_rows = ScheduleRows::parse( ScheduleRows::posted( 'breaks', 'appointdash_staff_save', 'appointdash_staff_nonce' ), __( 'breaks', 'appointdash' ) );
		$errors      = array_merge( $errors, $hours_rows['errors'], $break_rows['errors'] );

		if ( ! empty( $errors ) ) {
			$this->store_errors( $errors );
			$redirect = $id
				? admin_url( 'admin.php?page=appointdash-staff&action=edit&id=' . $id )
				: admin_url( 'admin.php?page=appointdash-staff&action=add' );
			wp_safe_redirect( AdminUrl::with_tab( $redirect ) );
			exit;
		}

		$data = array(
			'wp_user_id'   => $wp_user_id > 0 ? $wp_user_id : null,
			'display_name' => $display_name,
			'email'        => $email ?: null,
			'phone'        => $phone ?: null,
			'photo_id'     => $photo_id > 0 ? $photo_id : null,
			'bio'          => $bio ?: null,
			'status'       => $status,
			'sort_order'   => $sort_order,
		);

		if ( $id > 0 ) {
			$this->staff_repo->update_staff( $id, $data );
			$staff_id = $id;
			$message  = 'updated';
		} else {
			$staff_id = $this->staff_repo->create( $data );
			$message = 'created';
		}

		$this->staff_repo->sync_services( $staff_id, $service_ids );

		$timezone = (string) $this->settings_repo->get( 'default_timezone', 'UTC' );
		$this->hours_repo->replace_for_staff( $staff_id, $hours_rows['rows'], $timezone );
		$this->break_repo->replace_for_staff( $staff_id, $break_rows['rows'] );


		$this->store_notice( $message );
		$redirect = 'created' === $message
			? admin_url( 'admin.php?page=appointdash-staff' )
			: AdminUrl::with_tab( admin_url( 'admin.php?page=appointdash-staff&action=edit&id=' . $staff_id ) );
		wp_safe_redirect( $redirect );
		exit;
	}

	private function handle_delete(): void {
		if ( ! current_user_can( 'appointdash_manage_staff' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
		}

		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'appointdash_delete_staff_' . $id );

		if ( $this->staff_repo->has_bookings( $id ) ) {
			$this->staff_repo->set_inactive( $id );
			$this->store_notice( 'deactivated' );
		} else {
			$this->staff_repo->delete( $id );
			$this->store_notice( 'deleted' );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=appointdash-staff' ) );
		exit;
	}

	private function handle_exception_save(): void {
		if ( ! current_user_can( 'appointdash_manage_staff' ) && ! $this->can_manage_own( absint( $_POST['staff_id'] ?? 0 ) ) ) {
			wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
		}

		check_admin_referer( 'appointdash_staff_save', 'appointdash_staff_nonce' );

		$staff_id       = absint( $_POST['staff_id'] ?? 0 );
		$exception_type = Sanitizer::status( sanitize_text_field( wp_unslash( $_POST['exception_type'] ?? 'day_off' ) ),
			array( 'day_off', 'blocked', 'special_hours' ),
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
			wp_safe_redirect( AdminUrl::with_tab( admin_url( 'admin.php?page=appointdash-staff&action=edit&id=' . $staff_id ), 'tab-exceptions' ) );
			exit;
		}

		$this->exception_repo->create(
			array(
				'owner_type'     => 'staff',
				'owner_id'       => $staff_id,
				'exception_type' => $exception_type,
				'starts_at_utc'  => $starts_at_utc,
				'ends_at_utc'    => $ends_at_utc,
				'local_date'     => $date,
				'reason'         => $reason ?: null,
				'created_by'     => get_current_user_id(),
			)
		);

		$this->store_notice( 'exception_added' );
		wp_safe_redirect( AdminUrl::with_tab( admin_url( 'admin.php?page=appointdash-staff&action=edit&id=' . $staff_id ), 'tab-exceptions' ) );
		exit;
	}

	private function handle_exception_delete(): void {
		if ( ! current_user_can( 'appointdash_manage_staff' ) && ! $this->can_manage_own( absint( $_POST['staff_id'] ?? 0 ) ) ) {
			wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
		}

		check_admin_referer( 'appointdash_staff_save', 'appointdash_staff_nonce' );

		$staff_id     = absint( $_POST['staff_id'] ?? 0 );
		$exception_id = absint( $_POST['exception_id'] ?? 0 );

		$this->exception_repo->delete( $exception_id, $staff_id );
		$this->store_notice( 'exception_deleted' );
		wp_safe_redirect( AdminUrl::with_tab( admin_url( 'admin.php?page=appointdash-staff&action=edit&id=' . $staff_id ), 'tab-exceptions' ) );
		exit;
	}

	private function store_notice( string $code ): void {
		set_transient( 'appointdash_staff_notice_' . get_current_user_id(), $code, 30 );
	}

	private function can_manage_own( int $staff_id ): bool {
		if ( ! current_user_can( 'appointdash_manage_own_schedule' ) ) {
			return false;
		}
		$own = $this->staff_repo->find_by_wp_user_id( get_current_user_id() );
		return $own && (int) $own->id === $staff_id;
	}

	private function store_errors( array $errors ): void {
		set_transient( 'appointdash_staff_errors_' . get_current_user_id(), $errors, 30 );
	}

	private function get_notice(): string {
		$code = get_transient( 'appointdash_staff_notice_' . get_current_user_id() );
		delete_transient( 'appointdash_staff_notice_' . get_current_user_id() );

		$messages = array(
			'created'                    => sprintf(
				/* translators: %s: configured staff singular label */
				__( '%s created.', 'appointdash' ),
				Labels::staff_singular()
			),
			'updated'                    => sprintf(
				/* translators: %s: configured staff singular label */
				__( '%s updated.', 'appointdash' ),
				Labels::staff_singular()
			),
			'deleted'                    => sprintf(
				/* translators: %s: configured staff singular label */
				__( '%s deleted.', 'appointdash' ),
				Labels::staff_singular()
			),
			'deactivated'                => sprintf(
				/* translators: %s: configured staff singular label */
				__( '%s has bookings and was set to inactive instead of deleted.', 'appointdash' ),
				Labels::staff_singular()
			),
			'exception_added'            => __( 'Availability exception added.', 'appointdash' ),
			'exception_deleted'          => __( 'Availability exception removed.', 'appointdash' ),
		);

		return $messages[ $code ] ?? '';
	}

	/**
	 * @return string[]
	 */
	private function get_errors(): array {
		$errors = get_transient( 'appointdash_staff_errors_' . get_current_user_id() );
		delete_transient( 'appointdash_staff_errors_' . get_current_user_id() );
		return is_array( $errors ) ? $errors : array();
	}
}
