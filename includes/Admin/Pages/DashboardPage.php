<?php
/**
 * Admin dashboard overview.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Admin\Pages;

use AmtekBooking\Admin\View;
use AmtekBooking\Core\Capabilities;
use AmtekBooking\Database\Repositories\BookingRepository;
use AmtekBooking\Database\Repositories\CustomerRepository;
use AmtekBooking\Database\Repositories\ServiceRepository;
use AmtekBooking\Database\Repositories\SettingsRepository;
use AmtekBooking\Database\Repositories\StaffRepository;
use AmtekBooking\Domain\Customer\CustomerService;
use AmtekBooking\Support\DateTime as DateTimeHelper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class DashboardPage {

	public function render(): void {
		if ( ! current_user_can( 'appointdash_manage_bookings' ) && ! current_user_can( 'appointdash_view_reports' ) && ! current_user_can( 'appointdash_view_own_bookings' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'appointdash' ) );
		}

		$bookings   = new BookingRepository();
		$services   = new ServiceRepository();
		$staff_repo = new StaffRepository();
		$customers  = new CustomerRepository();
		$settings   = new SettingsRepository();
		$tz         = $settings->get( 'default_timezone', 'UTC' );
		$business   = (string) $settings->get( 'business_name', get_bloginfo( 'name' ) );

		$can_manage   = current_user_can( 'appointdash_manage_bookings' );
		$is_agent     = ! $can_manage && current_user_can( 'appointdash_view_own_bookings' );
		$own_staff_id = Capabilities::current_staff_id();
		$scope        = Capabilities::own_booking_scope();
		$schedule_url = ( $is_agent && $own_staff_id )
			? admin_url( 'admin.php?page=appointdash-staff&action=edit&id=' . $own_staff_id )
			: admin_url( 'admin.php?page=appointdash-staff' );

		$now_local   = new \DateTimeImmutable( 'now', new \DateTimeZone( $tz ) );
		$today_local = $now_local->format( 'Y-m-d' );
		$week_start_local = $now_local->modify( 'monday this week' )->format( 'Y-m-d' );
		$week_end_local   = $now_local->modify( 'sunday this week' )->format( 'Y-m-d' );

		$today_start = DateTimeHelper::local_to_utc( $today_local . ' 00:00:00', $tz );
		$today_end   = DateTimeHelper::local_to_utc( $today_local . ' 23:59:59', $tz );
		$week_start  = DateTimeHelper::local_to_utc( $week_start_local . ' 00:00:00', $tz );
		$week_end    = DateTimeHelper::local_to_utc( $week_end_local . ' 23:59:59', $tz );

		$active_scope = array_merge( $scope, array( 'statuses' => array( 'pending', 'confirmed' ) ) );

		$today_bookings   = $bookings->get_in_range( $today_start, $today_end, $active_scope );
		$week_bookings    = $bookings->get_in_range( $week_start, $week_end, $active_scope );
		$pending_count    = $bookings->count_by_status( 'pending', $scope );
		$confirmed_count  = $bookings->count_by_status( 'confirmed', $scope );
		$cancelled_count  = $bookings->count_by_status( 'cancelled', $scope );
		$reschedule_count = $bookings->count_reschedule_requested( $scope );

		$cancelled_week = $bookings->get_in_range(
			$week_start,
			$week_end,
			array_merge( $scope, array( 'status' => 'cancelled' ) )
		);

		$upcoming_end_local = $now_local->modify( '+13 days' )->format( 'Y-m-d' );
		$upcoming_end       = DateTimeHelper::local_to_utc( $upcoming_end_local . ' 23:59:59', $tz );
		$upcoming_all       = $bookings->get_in_range(
			DateTimeHelper::now_utc(),
			$upcoming_end,
			$active_scope
		);

		$pending_rows = $bookings->search_and_filter(
			array_merge(
				$scope,
				array(
					'status'   => 'pending',
					'per_page' => 5,
					'page'     => 1,
				)
			)
		);

		$reschedule_rows = array();
		if ( $reschedule_count > 0 ) {
			$reschedule_rows = $bookings->search_and_filter(
				array_merge(
					$scope,
					array(
						'reschedule_requested' => true,
						'exclude_archived'     => true,
						'per_page'             => 5,
						'page'                 => 1,
					)
				)
			);
		}

		// Collect IDs for batch name lookups.
		$lookup_bookings = array_merge( $today_bookings, array_slice( $upcoming_all, 0, 8 ), $pending_rows, $reschedule_rows );
		$service_map     = array();
		$staff_map       = array();
		$customer_map    = array();
		$service_ids     = array();
		$staff_ids       = array();
		$customer_ids    = array();
		foreach ( $lookup_bookings as $booking ) {
			$service_ids[]  = (int) $booking->service_id;
			$staff_ids[]    = (int) $booking->staff_id;
			$customer_ids[] = (int) $booking->customer_id;
		}
		foreach ( array_unique( $service_ids ) as $id ) {
			$item = $services->find( $id );
			if ( $item ) {
				$service_map[ $id ] = (string) $item->name;
			}
		}
		foreach ( array_unique( $staff_ids ) as $id ) {
			$item = $staff_repo->find( $id );
			if ( $item ) {
				$staff_map[ $id ] = (string) $item->display_name;
			}
		}
		foreach ( array_unique( $customer_ids ) as $id ) {
			$item = $customers->find( $id );
			if ( $item ) {
				$customer_map[ $id ] = CustomerService::format_display_name( $item );
			}
		}

		$enrich = static function ( object $booking ) use ( $service_map, $staff_map, $customer_map, $tz ): array {
			$local = DateTimeHelper::utc_to_local( (string) $booking->starts_at_utc, $tz );
			return array(
				'booking'       => $booking,
				'service_name'  => $service_map[ (int) $booking->service_id ] ?? '—',
				'staff_name'    => $staff_map[ (int) $booking->staff_id ] ?? '—',
				'customer_name' => $customer_map[ (int) $booking->customer_id ] ?? '—',
				'date_time'     => DateTimeHelper::format_local_datetime( $booking->starts_at_utc, $tz ),
				'time'          => DateTimeHelper::format_local_time( $local ),
				'date'          => substr( $local, 0, 10 ),
				'is_past'       => (string) $booking->starts_at_utc < DateTimeHelper::now_utc(),
			);
		};

		$today_rows    = array_map( $enrich, $today_bookings );
		$upcoming_rows = array_map( $enrich, array_slice( $upcoming_all, 0, 8 ) );
		$attention     = array();

		foreach ( array_map( $enrich, $pending_rows ) as $row ) {
			$row['kind']  = 'pending';
			$row['label'] = __( 'Pending approval', 'appointdash' );
			$attention[]  = $row;
		}
		foreach ( array_map( $enrich, $reschedule_rows ) as $row ) {
			$row['kind']  = 'reschedule';
			$row['label'] = __( 'Reschedule request', 'appointdash' );
			$attention[]  = $row;
		}

		$week_counts = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$day = ( new \DateTimeImmutable( $week_start_local, new \DateTimeZone( $tz ) ) )->modify( "+{$i} days" );
			$week_counts[ $day->format( 'Y-m-d' ) ] = 0;
		}
		foreach ( $week_bookings as $booking ) {
			$day_key = substr( DateTimeHelper::utc_to_local( (string) $booking->starts_at_utc, $tz ), 0, 10 );
			if ( isset( $week_counts[ $day_key ] ) ) {
				++$week_counts[ $day_key ];
			}
		}
		$week_max = max( 1, max( $week_counts ) );

		$week_preview = array();
		foreach ( $week_counts as $day_key => $count ) {
			$day = new \DateTimeImmutable( $day_key, new \DateTimeZone( $tz ) );
			$week_preview[] = array(
				'date'     => $day_key,
				'label'    => $day->format( 'D' ),
				'day_num'  => $day->format( 'j' ),
				'count'    => $count,
				'pct'      => (int) round( ( $count / $week_max ) * 100 ),
				'is_today' => $day_key === $today_local,
				'is_past'  => $day_key < $today_local,
			);
		}

		$next = null;
		foreach ( $upcoming_rows as $row ) {
			if ( empty( $row['is_past'] ) ) {
				$next = $row;
				break;
			}
		}

		$user      = wp_get_current_user();
		$greeting  = __( 'Welcome back', 'appointdash' );
		$hour      = (int) $now_local->format( 'G' );
		if ( $hour < 12 ) {
			$greeting = __( 'Good morning', 'appointdash' );
		} elseif ( $hour < 17 ) {
			$greeting = __( 'Good afternoon', 'appointdash' );
		} else {
			$greeting = __( 'Good evening', 'appointdash' );
		}

		View::render(
			'dashboard',
			array(
				'stats' => array(
					'today'          => count( $today_bookings ),
					'week'           => count( $week_bookings ),
					'pending'        => $pending_count,
					'confirmed'      => $confirmed_count,
					'cancelled'      => $cancelled_count,
					'cancelled_week' => count( $cancelled_week ),
					'reschedule'     => $reschedule_count,
					'upcoming'       => count( $upcoming_all ),
				),
				'today_rows'     => $today_rows,
				'upcoming_rows'  => $upcoming_rows,
				'attention'      => array_slice( $attention, 0, 8 ),
				'week_preview'   => $week_preview,
				'next'           => $next,
				'today_local'         => $today_local,
				'week_start_local'    => $week_start_local,
				'week_end_local'      => $week_end_local,
				'upcoming_end_local'  => $upcoming_end_local,
				'week_label'        => sprintf(
					/* translators: 1: start date, 2: end date */
					__( '%1$s – %2$s', 'appointdash' ),
					$now_local->modify( 'monday this week' )->format( 'M j' ),
					$now_local->modify( 'sunday this week' )->format( 'M j' )
				),
				'greeting'       => $greeting,
				'display_name'   => self::greeting_display_name( $user ),
				'business_name'  => $business,
				'date_heading'   => $now_local->format( 'l, F j' ),
				'timezone'       => $tz,
				'can_manage'     => $can_manage,
				'is_agent'       => $is_agent,
				'agent_linked'   => null !== $own_staff_id,
				'schedule_url'   => $schedule_url,
			)
		);
	}

	/**
	 * Prefer a real name over email for the dashboard greeting.
	 * WP often stores the email as display_name when the profile was never filled in.
	 */
	private static function greeting_display_name( \WP_User $user ): string {
		$first = trim( (string) $user->first_name );
		$last  = trim( (string) $user->last_name );

		if ( '' !== $first && '' !== $last ) {
			return $first . ' ' . $last;
		}
		if ( '' !== $first ) {
			return $first;
		}

		$display = trim( (string) $user->display_name );
		if ( '' !== $display && ! is_email( $display ) ) {
			return $display;
		}

		$login = trim( (string) $user->user_login );
		if ( '' !== $login && ! is_email( $login ) ) {
			return $login;
		}

		return '';
	}
}
