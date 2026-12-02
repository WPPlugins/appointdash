<?php
/**
 * Admin analytics metrics (Milestone 08 Phase 8.7).
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Domain\Analytics;

use AmtekBooking\Database\Repositories\SettingsRepository;
use AmtekBooking\Database\Schema;
use AmtekBooking\Support\DateTime as DateTimeHelper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AnalyticsService {

	/**
	 * @return array{
	 *   period_days:int,
	 *   from_utc:string,
	 *   to_utc:string,
	 *   bookings_created:int,
	 *   confirmed:int,
	 *   cancelled:int,
	 *   pending:int,
	 *   cancellation_rate:float,
	 *   revenue:float,
	 *   currency:string,
	 *   series:array<int,array{date:string,label:string,count:int,pct:int,show_label:bool,show_count:bool}>,
	 *   series_granularity:string
	 * }
	 */
	public function summary( int $period_days, string $timezone ): array {
		$period_days = in_array( $period_days, array( 7, 30, 90 ), true ) ? $period_days : 30;

		$now_local  = new \DateTimeImmutable( 'now', new \DateTimeZone( $timezone ) );
		$from_local = $now_local->modify( '-' . ( $period_days - 1 ) . ' days' )->setTime( 0, 0, 0 );
		$to_local   = $now_local->setTime( 23, 59, 59 );

		$from_utc = DateTimeHelper::local_to_utc( $from_local->format( 'Y-m-d H:i:s' ), $timezone );
		$to_utc   = DateTimeHelper::local_to_utc( $to_local->format( 'Y-m-d H:i:s' ), $timezone );

		$bookings_table = Schema::table_name( 'bookings' );
		$payments_table = Schema::table_name( 'payments' );

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$created = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i
				WHERE created_at_utc >= %s AND created_at_utc <= %s',
				$bookings_table,
				$from_utc,
				$to_utc
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$confirmed = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i
				WHERE status = 'confirmed'
				AND created_at_utc >= %s AND created_at_utc <= %s",
				$bookings_table,
				$from_utc,
				$to_utc
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$cancelled = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i
				WHERE status = 'cancelled'
				AND created_at_utc >= %s AND created_at_utc <= %s",
				$bookings_table,
				$from_utc,
				$to_utc
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$pending = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i
				WHERE status = 'pending'
				AND created_at_utc >= %s AND created_at_utc <= %s",
				$bookings_table,
				$from_utc,
				$to_utc
			)
		);

		$decided = $confirmed + $cancelled;
		$rate    = $decided > 0 ? round( ( $cancelled / $decided ) * 100, 1 ) : 0.0;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$revenue = (float) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(amount), 0) FROM %i
				WHERE status = 'succeeded'
				AND type <> 'refund'
				AND created_at_utc >= %s AND created_at_utc <= %s",
				$payments_table,
				$from_utc,
				$to_utc
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$refunded = (float) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(amount), 0) FROM %i
				WHERE status = 'succeeded'
				AND type = 'refund'
				AND created_at_utc >= %s AND created_at_utc <= %s",
				$payments_table,
				$from_utc,
				$to_utc
			)
		);

		$net_revenue = max( 0.0, $revenue - $refunded );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT DATE(created_at_utc) AS day_utc, COUNT(*) AS total
				FROM %i
				WHERE created_at_utc >= %s AND created_at_utc <= %s
				GROUP BY DATE(created_at_utc)
				ORDER BY day_utc ASC',
				$bookings_table,
				$from_utc,
				$to_utc
			),
			ARRAY_A
		);

		$by_utc_day = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$by_utc_day[ (string) $row['day_utc'] ] = (int) $row['total'];
			}
		}

		$daily = array();
		for ( $i = 0; $i < $period_days; $i++ ) {
			$day     = $from_local->modify( "+{$i} days" );
			$day_key = $day->format( 'Y-m-d' );
			$mid_utc = DateTimeHelper::local_to_utc( $day_key . ' 12:00:00', $timezone );
			$utc_day = substr( $mid_utc, 0, 10 );
			$count   = $by_utc_day[ $utc_day ] ?? ( $by_utc_day[ $day_key ] ?? 0 );
			$daily[] = array(
				'date'  => $day_key,
				'day'   => $day,
				'count' => $count,
			);
		}

		if ( $period_days >= 90 ) {
			$series      = $this->bucket_weeks( $daily );
			$granularity = 'week';
		} else {
			$series      = $this->present_days( $daily, $period_days );
			$granularity = 'day';
		}

		$max = 1;
		foreach ( $series as $point ) {
			$max = max( $max, (int) $point['count'] );
		}
		foreach ( $series as &$point ) {
			$point['pct'] = (int) round( ( (int) $point['count'] / $max ) * 100 );
		}
		unset( $point );

		$currency = (string) ( new SettingsRepository() )->get( 'default_currency', 'USD' );

		return array(
			'period_days'        => $period_days,
			'from_utc'           => $from_utc,
			'to_utc'             => $to_utc,
			'bookings_created'   => $created,
			'confirmed'          => $confirmed,
			'cancelled'          => $cancelled,
			'pending'            => $pending,
			'cancellation_rate'  => $rate,
			'revenue'            => $net_revenue,
			'currency'           => $currency,
			'series'             => $series,
			'series_granularity' => $granularity,
		);
	}

	/**
	 * @param array<int,array{date:string,day:\DateTimeImmutable,count:int}> $daily
	 * @return array<int,array{date:string,label:string,count:int,pct:int,show_label:bool,show_count:bool}>
	 */
	private function present_days( array $daily, int $period_days ): array {
		$total = count( $daily );
		$out   = array();

		foreach ( $daily as $i => $row ) {
			/** @var \DateTimeImmutable $day */
			$day = $row['day'];
			$is_edge = ( 0 === $i || $i === $total - 1 );
			$step    = $period_days > 14 ? 5 : 1;
			$show    = $is_edge || ( 0 === $i % $step );

			$out[] = array(
				'date'       => $row['date'],
				'label'      => $day->format( $period_days > 14 ? 'M j' : 'D j' ),
				'count'      => (int) $row['count'],
				'pct'        => 0,
				'show_label' => $show,
				'show_count' => $period_days <= 14 && (int) $row['count'] > 0,
			);
		}

		return $out;
	}

	/**
	 * @param array<int,array{date:string,day:\DateTimeImmutable,count:int}> $daily
	 * @return array<int,array{date:string,label:string,count:int,pct:int,show_label:bool,show_count:bool}>
	 */
	private function bucket_weeks( array $daily ): array {
		$buckets = array();

		foreach ( $daily as $row ) {
			/** @var \DateTimeImmutable $day */
			$day   = $row['day'];
			$week  = $day->modify( 'monday this week' );
			$key   = $week->format( 'Y-m-d' );
			if ( ! isset( $buckets[ $key ] ) ) {
				$buckets[ $key ] = array(
					'date'  => $key,
					'label' => $week->format( 'M j' ),
					'count' => 0,
				);
			}
			$buckets[ $key ]['count'] += (int) $row['count'];
		}

		$out   = array();
		$total = count( $buckets );
		$i     = 0;
		foreach ( $buckets as $bucket ) {
			$is_edge = ( 0 === $i || $i === $total - 1 );
			$out[]   = array(
				'date'       => $bucket['date'],
				'label'      => $bucket['label'],
				'count'      => (int) $bucket['count'],
				'pct'        => 0,
				'show_label' => $is_edge || ( 0 === $i % 2 ),
				'show_count' => (int) $bucket['count'] > 0,
			);
			++$i;
		}

		return $out;
	}
}

