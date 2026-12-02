<?php
/**
 * Analytics & activity log admin page (Milestone 08 Phase 8.7).
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Admin\Pages;

use AmtekBooking\Admin\View;
use AmtekBooking\Database\Repositories\ActivityLogRepository;
use AmtekBooking\Database\Repositories\SettingsRepository;
use AmtekBooking\Domain\Analytics\AnalyticsService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AnalyticsPage {

	public function render(): void {
		if ( ! current_user_can( 'appointdash_view_reports' ) && ! current_user_can( 'appointdash_manage_bookings' ) ) {
			wp_die( esc_html__( 'You do not have permission to view analytics.', 'appointdash' ) );
		}

		$settings = new SettingsRepository();
		$tz       = (string) $settings->get( 'default_timezone', 'UTC' );
		$period   = isset( $_GET['period'] ) ? absint( $_GET['period'] ) : 30; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! in_array( $period, array( 7, 30, 90 ), true ) ) {
			$period = 30;
		}

		$summary = ( new AnalyticsService() )->summary( $period, $tz );
		$log     = new ActivityLogRepository();
		$page    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification
		$per     = 25;
		$offset  = ( $page - 1 ) * $per;
		$total   = $log->count_all();
		$pages   = max( 1, (int) ceil( $total / $per ) );
		if ( $page > $pages ) {
			$page   = $pages;
			$offset = ( $page - 1 ) * $per;
		}

		$entries = $log->recent( $per, $offset );
		$actors  = array();
		foreach ( $entries as $entry ) {
			$uid = (int) $entry->actor_user_id;
			if ( $uid > 0 && ! isset( $actors[ $uid ] ) ) {
				$user = get_userdata( $uid );
				$actors[ $uid ] = $user ? ( $user->display_name ?: $user->user_login ) : __( 'Unknown user', 'appointdash' );
			}
		}

		View::render(
			'analytics/main',
			array(
				'summary'  => $summary,
				'period'   => $period,
				'timezone' => $tz,
				'entries'  => $entries,
				'actors'   => $actors,
				'pagination' => array(
					'total'       => $total,
					'per_page'    => $per,
					'page'        => $page,
					'total_pages' => $pages,
					'base_args'   => array(
						'page'   => 'appointdash-analytics',
						'period' => $period,
					),
				),
			)
		);
	}
}
