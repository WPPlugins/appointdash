<?php
/**
 * Admin calendar (month + week + day) overview.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Admin\Pages;

use AmtekBooking\Admin\View;
use AmtekBooking\Database\Repositories\AvailabilityExceptionRepository;
use AmtekBooking\Database\Repositories\BookingRepository;
use AmtekBooking\Database\Repositories\CustomerRepository;
use AmtekBooking\Database\Repositories\LocationRepository;
use AmtekBooking\Database\Repositories\ServiceRepository;
use AmtekBooking\Database\Repositories\SettingsRepository;
use AmtekBooking\Database\Repositories\StaffRepository;
use AmtekBooking\Domain\Customer\CustomerService;
use AmtekBooking\Support\DateTime as DateTimeHelper;
use AmtekBooking\Support\Labels;
use AmtekBooking\Support\Sanitizer;
use AmtekBooking\Support\Validator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CalendarPage {

	private const STATUS_OPTIONS = array( 'pending', 'confirmed', 'cancelled', 'rejected', 'completed' );

	public function register_handlers(): void {
		add_action( 'admin_init', array( $this, 'handle_requests' ) );
	}

	/**
	 * Quick time-blocking (Milestone 06, Phase 6.6): mark a range unavailable for a
	 * staff member or location without creating a booking. Writes the same `blocked`
	 * availability exception the staff edit screen writes, so the slot engine already
	 * honours it — nothing in availability needed changing.
	 */
	public function handle_requests(): void {
		if ( ! isset( $_GET['page'] ) || 'appointdash-calendar' !== $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}

		if ( isset( $_POST['appointdash_block_nonce'], $_POST['appointdash_block_save'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$this->handle_block_save();
			return;
		}

		if ( isset( $_GET['action'], $_GET['block_id'], $_GET['_wpnonce'] ) && 'delete_block' === $_GET['action'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			$this->handle_block_delete();
		}
	}

	private function handle_block_save(): void {
		if ( ! current_user_can( 'appointdash_manage_bookings' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
		}


		check_admin_referer( 'appointdash_block_save', 'appointdash_block_nonce' );

		$owner_type = Sanitizer::status( sanitize_text_field( wp_unslash( $_POST['owner_type'] ?? 'staff' ) ), array( 'staff', 'location' ), 'staff' );
		$owner_id   = absint( $_POST['owner_id'] ?? 0 );
		$date       = sanitize_text_field( wp_unslash( $_POST['block_date'] ?? '' ) );
		$start      = Sanitizer::time( sanitize_text_field( wp_unslash( $_POST['start_time'] ?? '' ) ) );
		$end        = Sanitizer::time( sanitize_text_field( wp_unslash( $_POST['end_time'] ?? '' ) ) );
		$reason     = sanitize_text_field( wp_unslash( $_POST['reason'] ?? '' ) );
		$redirect   = sanitize_text_field( wp_unslash( $_POST['redirect_to'] ?? '' ) );

		$errors = array();

		if ( $owner_id <= 0 ) {
			$errors[] = 'staff' === $owner_type
				? __( 'Choose a staff member to block time for.', 'appointdash' )
				: __( 'Choose a location to block time for.', 'appointdash' );
		}

		if ( '' === $date ) {
			$errors[] = __( 'Choose a date to block.', 'appointdash' );
		}

		$errors = array_merge( $errors, Validator::time_range( $start, $end ) );

		if ( ! empty( $errors ) ) {
			$this->store_errors( $errors );
			wp_safe_redirect( $this->safe_redirect_url( $redirect ) );
			exit;
		}

		$tz = (string) ( new SettingsRepository() )->get( 'default_timezone', 'UTC' );

		( new AvailabilityExceptionRepository() )->create(
			array(
				'owner_type'     => $owner_type,
				'owner_id'       => $owner_id,
				'exception_type' => 'blocked',
				'starts_at_utc'  => DateTimeHelper::local_to_utc( $date . ' ' . $start . ':00', $tz ),
				'ends_at_utc'    => DateTimeHelper::local_to_utc( $date . ' ' . $end . ':00', $tz ),
				'local_date'     => $date,
				'reason'         => $reason ?: null,
				'created_by'     => get_current_user_id() ?: null,
			)
		);

		$this->store_notice( 'blocked' );
		wp_safe_redirect( $this->safe_redirect_url( $redirect ) );
		exit;
	}

	private function handle_block_delete(): void {
		if ( ! current_user_can( 'appointdash_manage_bookings' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
		}


		$id = isset( $_GET['block_id'] ) ? absint( $_GET['block_id'] ) : 0;
		check_admin_referer( 'appointdash_delete_block_' . $id );

		( new AvailabilityExceptionRepository() )->delete_blocked( $id );

		$this->store_notice( 'block_removed' );
		wp_safe_redirect( remove_query_arg( array( 'action', 'block_id', '_wpnonce' ) ) );
		exit;
	}

	/**
	 * Only ever redirect back into this plugin's own calendar screen.
	 */
	private function safe_redirect_url( string $redirect ): string {
		$fallback = admin_url( 'admin.php?page=appointdash-calendar' );

		if ( '' === $redirect ) {
			return $fallback;
		}

		$path = wp_parse_url( $redirect, PHP_URL_PATH );

		return is_string( $path ) && str_ends_with( $path, '/admin.php' ) ? $redirect : $fallback;
	}

	private function store_notice( string $code ): void {
		set_transient( 'appointdash_calendar_notice_' . get_current_user_id(), $code, 30 );
	}

	/**
	 * @param string[] $errors Error messages.
	 */
	private function store_errors( array $errors ): void {
		set_transient( 'appointdash_calendar_errors_' . get_current_user_id(), $errors, 30 );
	}

	private function get_notice(): string {
		$code = get_transient( 'appointdash_calendar_notice_' . get_current_user_id() );
		delete_transient( 'appointdash_calendar_notice_' . get_current_user_id() );

		$messages = array(
			'blocked'       => __( 'Time blocked. Those slots are no longer bookable.', 'appointdash' ),
			'block_removed' => __( 'Blocked time removed.', 'appointdash' ),
		);

		return $messages[ $code ] ?? '';
	}

	/**
	 * @return string[]
	 */
	private function get_errors(): array {
		$errors = get_transient( 'appointdash_calendar_errors_' . get_current_user_id() );
		delete_transient( 'appointdash_calendar_errors_' . get_current_user_id() );

		return is_array( $errors ) ? $errors : array();
	}

	public function render(): void {
		if ( ! current_user_can( 'appointdash_manage_bookings' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'appointdash' ) );
		}

		$settings      = new SettingsRepository();
		$bookings      = new BookingRepository();
		$services      = new ServiceRepository();
		$staff_repo    = new StaffRepository();
		$location_repo = new LocationRepository();
		$customers     = new CustomerRepository();
		$tz            = (string) $settings->get( 'default_timezone', 'UTC' );
		$week_starts   = (int) $settings->get( 'week_starts_on', 1 ); // 0=Sun … 6=Sat
		$week_starts   = max( 0, min( 6, $week_starts ) );

		$view = isset( $_GET['view'] ) ? sanitize_text_field( wp_unslash( $_GET['view'] ) ) : 'month'; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! in_array( $view, array( 'month', 'week', 'day' ), true ) ) {
			$view = 'month';
		}

		$filters = array(
			'staff_id'    => isset( $_GET['staff_id'] ) ? absint( $_GET['staff_id'] ) : 0, // phpcs:ignore WordPress.Security.NonceVerification
			'service_id'  => isset( $_GET['service_id'] ) ? absint( $_GET['service_id'] ) : 0, // phpcs:ignore WordPress.Security.NonceVerification
			'location_id' => isset( $_GET['location_id'] ) ? absint( $_GET['location_id'] ) : 0, // phpcs:ignore WordPress.Security.NonceVerification
			'status'      => isset( $_GET['status'] ) ? sanitize_text_field( wp_unslash( $_GET['status'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification
		);
		if ( '' !== $filters['status'] && ! in_array( $filters['status'], self::STATUS_OPTIONS, true ) ) {
			$filters['status'] = '';
		}

		$anchor_param = isset( $_GET['date'] ) ? sanitize_text_field( wp_unslash( $_GET['date'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( '' === $anchor_param && isset( $_GET['week'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$anchor_param = sanitize_text_field( wp_unslash( $_GET['week'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		}
		if ( '' === $anchor_param && isset( $_GET['month'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$anchor_param = sanitize_text_field( wp_unslash( $_GET['month'] ) ) . '-01'; // phpcs:ignore WordPress.Security.NonceVerification
		}

		try {
			$anchor = $anchor_param
				? new \DateTimeImmutable( $anchor_param, new \DateTimeZone( $tz ) )
				: new \DateTimeImmutable( 'now', new \DateTimeZone( $tz ) );
		} catch ( \Exception $e ) {
			$anchor = new \DateTimeImmutable( 'now', new \DateTimeZone( $tz ) );
		}

		$today = ( new \DateTimeImmutable( 'now', new \DateTimeZone( $tz ) ) )->format( 'Y-m-d' );

		if ( 'day' === $view ) {
			$grid = $this->build_day_grid( $anchor, $tz, $today );
		} elseif ( 'week' === $view ) {
			$grid = $this->build_week_grid( $anchor, $week_starts, $tz, $today );
		} else {
			$grid = $this->build_month_grid( $anchor, $week_starts, $tz, $today );
		}

		$range_filters = $this->range_filters( $filters );
		$items         = $bookings->get_in_range( $grid['range_start_utc'], $grid['range_end_utc'], $range_filters );
		$enriched      = $this->enrich_bookings( $items, $tz, $services, $staff_repo, $customers, $location_repo );

		foreach ( $enriched as $item ) {
			$day = (string) $item['day'];
			if ( isset( $grid['days'][ $day ] ) ) {
				$grid['days'][ $day ]['items'][] = $item;
			}
		}

		// Blocked time sits alongside bookings on the grid but reads differently:
		// it removes availability without being anyone's appointment.
		$blocks = ( new AvailabilityExceptionRepository() )->get_blocked_in_range(
			$grid['range_start_utc'],
			$grid['range_end_utc'],
			array(
				'staff_id'    => $filters['staff_id'],
				'location_id' => $filters['location_id'],
			)
		);

		foreach ( $this->enrich_blocks( $blocks, $tz, $staff_repo, $location_repo ) as $block ) {
			$day = (string) $block['day'];
			if ( isset( $grid['days'][ $day ] ) ) {
				$grid['days'][ $day ]['blocks'][] = $block;
			}
		}

		$nav_args = array_filter(
			array(
				'page'        => 'appointdash-calendar',
				'view'        => $view,
				'staff_id'    => $filters['staff_id'] ?: null,
				'service_id'  => $filters['service_id'] ?: null,
				'location_id' => $filters['location_id'] ?: null,
				'status'      => $filters['status'] ?: null,
			),
			static fn( $v ) => null !== $v && '' !== $v
		);

		$all_staff     = $staff_repo->search_and_filter( array( 'status' => 'active' ) );
		$all_services  = $services->search_and_filter( array( 'status' => 'active' ) );
		$all_locations = $location_repo->search_and_filter( array( 'status' => 'active' ) );

		View::render(
			'calendar/main',
			array(
				'view'           => $view,
				'filters'        => $filters,
				'days'           => array_values( $grid['days'] ),
				'weekday_labels' => $grid['weekday_labels'],
				'period_label'   => $grid['period_label'],
				'prev_url'       => add_query_arg( array_merge( $nav_args, array( 'date' => $grid['prev_date'] ) ), admin_url( 'admin.php' ) ),
				'next_url'       => add_query_arg( array_merge( $nav_args, array( 'date' => $grid['next_date'] ) ), admin_url( 'admin.php' ) ),
				'today_url'      => add_query_arg( array_merge( $nav_args, array( 'date' => $today ) ), admin_url( 'admin.php' ) ),
				'month_url'      => add_query_arg( array_merge( $nav_args, array( 'view' => 'month', 'date' => $anchor->format( 'Y-m-d' ) ) ), admin_url( 'admin.php' ) ),
				'week_url'       => add_query_arg( array_merge( $nav_args, array( 'view' => 'week', 'date' => $anchor->format( 'Y-m-d' ) ) ), admin_url( 'admin.php' ) ),
				'day_url'        => add_query_arg( array_merge( $nav_args, array( 'view' => 'day', 'date' => $anchor->format( 'Y-m-d' ) ) ), admin_url( 'admin.php' ) ),
				'jump_base_args' => $nav_args,
				'anchor_date'    => $anchor->format( 'Y-m-d' ),
				'all_staff'      => $all_staff,
				'all_services'   => $all_services,
				'all_locations'  => $all_locations,
				'relation_maps'  => $this->build_relation_maps( $all_locations, $all_staff, $location_repo, $staff_repo ),
				'status_options' => self::STATUS_OPTIONS,
				'can_manage'               => current_user_can( 'appointdash_manage_bookings' ),
				'notice'                   => $this->get_notice(),
				'errors'                   => $this->get_errors(),
				'timezone'                 => $tz,
			)
		);
	}

	/**
	 * Shape blocked ranges for the calendar grid.
	 *
	 * @param object[] $blocks Availability exception rows.
	 * @return array<int,array<string,mixed>>
	 */
	private function enrich_blocks( array $blocks, string $tz, StaffRepository $staff_repo, LocationRepository $location_repo ): array {
		$out = array();

		foreach ( $blocks as $block ) {
			$local_start = DateTimeHelper::utc_to_local( (string) $block->starts_at_utc, $tz );
			$local_end   = DateTimeHelper::utc_to_local( (string) $block->ends_at_utc, $tz );

			if ( 'location' === (string) $block->owner_type ) {
				$owner = $location_repo->find( (int) $block->owner_id );
				$label = $owner ? (string) $owner->name : __( 'Location', 'appointdash' );
			} else {
				$owner = $staff_repo->find( (int) $block->owner_id );
				$label = $owner ? (string) $owner->display_name : Labels::staff_singular();
			}

			$out[] = array(
				'id'         => (int) $block->id,
				'day'        => substr( $local_start, 0, 10 ),
				'start'      => DateTimeHelper::format_local_time( $local_start ),
				'end'        => DateTimeHelper::format_local_time( $local_end ),
				'owner_type' => (string) $block->owner_type,
				'owner_name' => $label,
				'reason'     => (string) ( $block->reason ?? '' ),
				'delete_url' => wp_nonce_url(
					add_query_arg(
						array(
							'action'   => 'delete_block',
							'block_id' => (int) $block->id,
						)
					),
					'appointdash_delete_block_' . (int) $block->id
				),
			);
		}

		return $out;
	}

	/**
	 * @param object[]           $locations Locations.
	 * @param object[]           $staff     Staff rows.
	 * @return array{location_staff:array<string,int[]>,location_services:array<string,int[]>,staff_services:array<string,int[]>}
	 */
	private function build_relation_maps( array $locations, array $staff, LocationRepository $location_repo, StaffRepository $staff_repo ): array {
		$location_staff    = array();
		$location_services = array();
		$staff_services    = array();

		foreach ( $locations as $location ) {
			$id                         = (string) (int) $location->id;
			$location_staff[ $id ]      = $location_repo->get_staff_ids( (int) $location->id );
			$location_services[ $id ]   = $location_repo->get_service_ids( (int) $location->id );
		}

		foreach ( $staff as $member ) {
			$id                      = (string) (int) $member->id;
			$staff_services[ $id ]   = $staff_repo->get_service_ids( (int) $member->id );
		}

		return array(
			'location_staff'    => $location_staff,
			'location_services' => $location_services,
			'staff_services'    => $staff_services,
		);
	}

	/**
	 * @param array{staff_id:int,service_id:int,location_id:int,status:string} $filters Filters.
	 * @return array<string,mixed>
	 */
	private function range_filters( array $filters ): array {
		$out = array();
		if ( $filters['staff_id'] > 0 ) {
			$out['staff_id'] = $filters['staff_id'];
		}
		if ( $filters['service_id'] > 0 ) {
			$out['service_id'] = $filters['service_id'];
		}
		if ( $filters['location_id'] > 0 ) {
			$out['location_id'] = $filters['location_id'];
		}
		if ( '' !== $filters['status'] ) {
			$out['status'] = $filters['status'];
		} else {
			$out['statuses'] = array( 'pending', 'confirmed' );
		}

		return $out;
	}

	/**
	 * @return array{days:array<string,array<string,mixed>>,weekday_labels:string[],period_label:string,prev_date:string,next_date:string,range_start_utc:string,range_end_utc:string}
	 */
	private function build_day_grid( \DateTimeImmutable $anchor, string $tz, string $today ): array {
		$day   = $anchor->setTime( 0, 0, 0 );
		$key   = $day->format( 'Y-m-d' );
		$end   = $day->setTime( 23, 59, 59 );
		$label = $day->format( 'l, F j, Y' );

		$days = array(
			$key => array(
				'date'       => $key,
				'label'      => $day->format( 'l' ),
				'day_num'    => $day->format( 'j' ),
				'day_label'  => $day->format( 'j M' ),
				'is_today'   => $key === $today,
				'is_outside' => false,
				'items'      => array(),
				'blocks'     => array(),
			),
		);

		return array(
			'days'            => $days,
			'weekday_labels'  => array( $day->format( 'l' ) ),
			'period_label'    => $label,
			'prev_date'       => $day->modify( '-1 day' )->format( 'Y-m-d' ),
			'next_date'       => $day->modify( '+1 day' )->format( 'Y-m-d' ),
			'range_start_utc' => DateTimeHelper::local_to_utc( $day->format( 'Y-m-d H:i:s' ), $tz ),
			'range_end_utc'   => DateTimeHelper::local_to_utc( $end->format( 'Y-m-d H:i:s' ), $tz ),
		);
	}

	/**
	 * @return array{days:array<string,array<string,mixed>>,weekday_labels:string[],period_label:string,prev_date:string,next_date:string,range_start_utc:string,range_end_utc:string}
	 */
	private function build_week_grid( \DateTimeImmutable $anchor, int $week_starts_on, string $tz, string $today ): array {
		$dow_php = (int) $anchor->format( 'w' ); // 0=Sun
		$delta   = ( $dow_php - $week_starts_on + 7 ) % 7;
		$start   = $anchor->modify( "-{$delta} days" )->setTime( 0, 0, 0 );
		$end     = $start->modify( '+6 days' )->setTime( 23, 59, 59 );

		$labels = $this->weekday_labels( $week_starts_on );
		$days   = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$day = $start->modify( "+{$i} days" );
			$key = $day->format( 'Y-m-d' );
			$days[ $key ] = array(
				'date'       => $key,
				'label'      => $labels[ $i ],
				'day_num'    => $day->format( 'j' ),
				'day_label'  => $day->format( 'j M' ),
				'is_today'   => $key === $today,
				'is_outside' => false,
				'items'      => array(),
				'blocks'     => array(),
			);
		}

		return array(
			'days'            => $days,
			'weekday_labels'  => $labels,
			'period_label'    => $start->format( 'M j' ) . ' – ' . $end->format( 'M j, Y' ),
			'prev_date'       => $start->modify( '-7 days' )->format( 'Y-m-d' ),
			'next_date'       => $start->modify( '+7 days' )->format( 'Y-m-d' ),
			'range_start_utc' => DateTimeHelper::local_to_utc( $start->format( 'Y-m-d H:i:s' ), $tz ),
			'range_end_utc'   => DateTimeHelper::local_to_utc( $end->format( 'Y-m-d H:i:s' ), $tz ),
		);
	}

	/**
	 * @return array{days:array<string,array<string,mixed>>,weekday_labels:string[],period_label:string,prev_date:string,next_date:string,range_start_utc:string,range_end_utc:string}
	 */
	private function build_month_grid( \DateTimeImmutable $anchor, int $week_starts_on, string $tz, string $today ): array {
		$month_start = $anchor->modify( 'first day of this month' )->setTime( 0, 0, 0 );
		$month_end   = $anchor->modify( 'last day of this month' )->setTime( 23, 59, 59 );

		$dow_php    = (int) $month_start->format( 'w' );
		$delta      = ( $dow_php - $week_starts_on + 7 ) % 7;
		$grid_start = $month_start->modify( "-{$delta} days" )->setTime( 0, 0, 0 );

		$month_end_dow = (int) $month_end->format( 'w' );
		$end_delta     = ( $week_starts_on + 6 - $month_end_dow + 7 ) % 7;
		$grid_end      = $month_end->modify( "+{$end_delta} days" )->setTime( 23, 59, 59 );

		$labels = $this->weekday_labels( $week_starts_on );
		$days   = array();
		$cursor = $grid_start;
		while ( $cursor <= $grid_end ) {
			$key = $cursor->format( 'Y-m-d' );
			$days[ $key ] = array(
				'date'       => $key,
				'label'      => $cursor->format( 'D' ),
				'day_num'    => $cursor->format( 'j' ),
				'day_label'  => $cursor->format( 'j M' ),
				'is_today'   => $key === $today,
				'is_outside' => $cursor->format( 'Y-m' ) !== $month_start->format( 'Y-m' ),
				'items'      => array(),
				'blocks'     => array(),
			);
			$cursor = $cursor->modify( '+1 day' );
		}

		$prev_month = $month_start->modify( '-1 month' )->format( 'Y-m-d' );
		$next_month = $month_start->modify( '+1 month' )->format( 'Y-m-d' );

		return array(
			'days'            => $days,
			'weekday_labels'  => $labels,
			'period_label'    => $month_start->format( 'F Y' ),
			'prev_date'       => $prev_month,
			'next_date'       => $next_month,
			'range_start_utc' => DateTimeHelper::local_to_utc( $grid_start->format( 'Y-m-d H:i:s' ), $tz ),
			'range_end_utc'   => DateTimeHelper::local_to_utc( $grid_end->format( 'Y-m-d H:i:s' ), $tz ),
		);
	}

	/**
	 * @return string[]
	 */
	private function weekday_labels( int $week_starts_on ): array {
		$names = array(
			__( 'Sun', 'appointdash' ),
			__( 'Mon', 'appointdash' ),
			__( 'Tue', 'appointdash' ),
			__( 'Wed', 'appointdash' ),
			__( 'Thu', 'appointdash' ),
			__( 'Fri', 'appointdash' ),
			__( 'Sat', 'appointdash' ),
		);
		$ordered = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$ordered[] = $names[ ( $week_starts_on + $i ) % 7 ];
		}
		return $ordered;
	}

	/**
	 * @param object[] $items Booking rows.
	 * @return array<int,array<string,mixed>>
	 */
	private function enrich_bookings(
		array $items,
		string $tz,
		ServiceRepository $services,
		StaffRepository $staff_repo,
		CustomerRepository $customers,
		LocationRepository $location_repo
	): array {
		$out = array();
		foreach ( $items as $booking ) {
			$local    = DateTimeHelper::utc_to_local( (string) $booking->starts_at_utc, $tz );
			$service  = $services->find( (int) $booking->service_id );
			$staff    = $staff_repo->find( (int) $booking->staff_id );
			$customer = $customers->find( (int) $booking->customer_id );
			$location = ! empty( $booking->location_id ) ? $location_repo->find( (int) $booking->location_id ) : null;

			$out[] = array(
				'booking'       => $booking,
				'day'           => substr( $local, 0, 10 ),
				'time'          => DateTimeHelper::format_local_time( $local ),
				'datetime'      => DateTimeHelper::format_local_datetime( (string) $booking->starts_at_utc, $tz ),
				'service_name'  => $service ? (string) $service->name : '—',
				'staff_name'    => $staff ? (string) $staff->display_name : '—',
				'customer_name' => CustomerService::format_display_name( $customer ),
				'location_name' => $location ? (string) $location->name : '—',
				'status'        => (string) $booking->status,
				'view_url'      => admin_url( 'admin.php?page=appointdash-bookings&action=view&id=' . (int) $booking->id ),
				'edit_url'      => admin_url( 'admin.php?page=appointdash-bookings&action=edit&id=' . (int) $booking->id ),
			);
		}

		return $out;
	}
}
