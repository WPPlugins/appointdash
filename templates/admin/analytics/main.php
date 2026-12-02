<?php
/**
 * Analytics & activity log template.
 *
 * @var array<string,mixed> $summary
 * @var int                 $period
 * @var string              $timezone
 * @var object[]            $entries
 * @var array<int,string>   $actors
 * @var array               $pagination
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View variables are extracted into this template's scope by View::render(); they are not globals. Functions and hooks here are prefixed.

use AmtekBooking\Admin\View;
use AmtekBooking\Support\DateTime as DateTimeHelper;

$currency     = (string) ( $summary['currency'] ?? 'USD' );
$revenue      = (float) ( $summary['revenue'] ?? 0 );
$granularity  = (string) ( $summary['series_granularity'] ?? 'day' );
$series       = (array) ( $summary['series'] ?? array() );
$created      = (int) ( $summary['bookings_created'] ?? 0 );
$confirmed    = (int) ( $summary['confirmed'] ?? 0 );
$cancelled    = (int) ( $summary['cancelled'] ?? 0 );
$pending      = (int) ( $summary['pending'] ?? 0 );
$cancel_rate  = (float) ( $summary['cancellation_rate'] ?? 0 );
$confirm_rate = $created > 0 ? round( ( $confirmed / $created ) * 100, 1 ) : 0.0;

$action_labels = array(
	'booking.created'   => __( 'Booking created', 'appointdash' ),
	'booking.confirmed' => __( 'Booking confirmed', 'appointdash' ),
	'booking.cancelled' => __( 'Booking cancelled', 'appointdash' ),
	'booking.updated'   => __( 'Booking updated', 'appointdash' ),
	'customer.created'  => __( 'Customer created', 'appointdash' ),
	'customer.updated'  => __( 'Customer updated', 'appointdash' ),
);

$role_class = static function ( string $role ): string {
	$role = strtolower( $role );
	if ( false !== strpos( $role, 'admin' ) ) {
		return 'appointdash-analytics-role--admin';
	}
	if ( false !== strpos( $role, 'manager' ) ) {
		return 'appointdash-analytics-role--manager';
	}
	if ( false !== strpos( $role, 'agent' ) || false !== strpos( $role, 'staff' ) ) {
		return 'appointdash-analytics-role--agent';
	}
	return 'appointdash-analytics-role--system';
};
?>
<div class="wrap appointdash-admin-wrap appointdash-analytics">
	<?php
	View::partial(
		'page-header',
		array(
			'title'    => __( 'Analytics', 'appointdash' ),
			'subtitle' => __( 'Performance overview and a clear trail of admin activity.', 'appointdash' ),
		)
	);
	?>

	<div class="appointdash-analytics-toolbar">
		<nav class="appointdash-analytics-periods" aria-label="<?php esc_attr_e( 'Report period', 'appointdash' ); ?>">
			<?php foreach ( array( 7, 30, 90 ) as $days ) : ?>
				<?php
				$active = (int) $period === $days;
				$label  = sprintf(
					/* translators: %d: number of days */
					_n( '%d day', '%d days', $days, 'appointdash' ),
					$days
				);
				?>
				<a
					class="appointdash-analytics-periods__btn<?php echo $active ? ' is-active' : ''; ?>"
					href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-analytics&period=' . $days ) ); ?>"
					<?php echo $active ? 'aria-current="page"' : ''; ?>
				><?php echo esc_html( $label ); ?></a>
			<?php endforeach; ?>
		</nav>
		<p class="appointdash-analytics-toolbar__meta">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %s: timezone identifier */
					__( 'Times in %s', 'appointdash' ),
					$timezone
				)
			);
			?>
		</p>
	</div>

	<section class="appointdash-analytics-kpis" aria-label="<?php esc_attr_e( 'Key metrics', 'appointdash' ); ?>">
		<article class="appointdash-analytics-kpi">
			<span class="appointdash-analytics-kpi__icon dashicons dashicons-calendar-alt" aria-hidden="true"></span>
			<div class="appointdash-analytics-kpi__body">
				<span class="appointdash-analytics-kpi__label"><?php esc_html_e( 'Bookings', 'appointdash' ); ?></span>
				<span class="appointdash-analytics-kpi__value"><?php echo esc_html( (string) $created ); ?></span>
				<span class="appointdash-analytics-kpi__hint">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %d: days in selected period */
							__( 'Created in last %d days', 'appointdash' ),
							(int) $period
						)
					);
					?>
				</span>
			</div>
		</article>

		<article class="appointdash-analytics-kpi appointdash-analytics-kpi--ok">
			<span class="appointdash-analytics-kpi__icon dashicons dashicons-yes-alt" aria-hidden="true"></span>
			<div class="appointdash-analytics-kpi__body">
				<span class="appointdash-analytics-kpi__label"><?php esc_html_e( 'Confirmed', 'appointdash' ); ?></span>
				<span class="appointdash-analytics-kpi__value"><?php echo esc_html( (string) $confirmed ); ?></span>
				<span class="appointdash-analytics-kpi__hint">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: confirmation rate percent */
							__( '%s%% of created', 'appointdash' ),
							(string) $confirm_rate
						)
					);
					?>
				</span>
			</div>
		</article>

		<article class="appointdash-analytics-kpi appointdash-analytics-kpi--warn">
			<span class="appointdash-analytics-kpi__icon dashicons dashicons-dismiss" aria-hidden="true"></span>
			<div class="appointdash-analytics-kpi__body">
				<span class="appointdash-analytics-kpi__label"><?php esc_html_e( 'Cancelled', 'appointdash' ); ?></span>
				<span class="appointdash-analytics-kpi__value"><?php echo esc_html( (string) $cancelled ); ?></span>
				<span class="appointdash-analytics-kpi__hint">
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: cancellation rate, 2: pending count */
							__( '%1$s%% rate · %2$d pending', 'appointdash' ),
							(string) $cancel_rate,
							$pending
						)
					);
					?>
				</span>
			</div>
		</article>

		<article class="appointdash-analytics-kpi appointdash-analytics-kpi--money">
			<span class="appointdash-analytics-kpi__icon dashicons dashicons-chart-area" aria-hidden="true"></span>
			<div class="appointdash-analytics-kpi__body">
				<span class="appointdash-analytics-kpi__label"><?php esc_html_e( 'Net revenue', 'appointdash' ); ?></span>
				<span class="appointdash-analytics-kpi__value appointdash-analytics-kpi__value--money">
					<?php echo esc_html( $currency . ' ' . number_format_i18n( $revenue, 2 ) ); ?>
				</span>
				<span class="appointdash-analytics-kpi__hint"><?php esc_html_e( 'Succeeded payments − refunds', 'appointdash' ); ?></span>
			</div>
		</article>
	</section>

	<section class="appointdash-card appointdash-analytics-chart">
		<div class="appointdash-card__header appointdash-analytics-chart__header">
			<div>
				<h2><?php esc_html_e( 'Bookings over time', 'appointdash' ); ?></h2>
				<p class="appointdash-analytics-chart__sub">
					<?php
					echo esc_html(
						'week' === $granularity
							? __( 'Weekly totals for the selected period', 'appointdash' )
							: __( 'Daily bookings for the selected period', 'appointdash' )
					);
					?>
				</p>
			</div>
			<span class="appointdash-analytics-chart__legend">
				<span class="appointdash-analytics-chart__swatch" aria-hidden="true"></span>
				<?php echo esc_html( 'week' === $granularity ? __( 'Per week', 'appointdash' ) : __( 'Per day', 'appointdash' ) ); ?>
			</span>
		</div>
		<div class="appointdash-card__body">
			<?php if ( empty( $series ) ) : ?>
				<div class="appointdash-analytics-empty">
					<p><?php esc_html_e( 'No bookings in this period yet.', 'appointdash' ); ?></p>
				</div>
			<?php else : ?>
				<div
					class="appointdash-analytics-bars appointdash-analytics-bars--<?php echo esc_attr( $granularity ); ?>"
					style="--appointdash-bar-cols: <?php echo esc_attr( (string) max( 1, count( $series ) ) ); ?>;"
				>
					<?php foreach ( $series as $day ) : ?>
						<?php
						$count      = (int) ( $day['count'] ?? 0 );
						$pct        = (int) ( $day['pct'] ?? 0 );
						$show_label = ! empty( $day['show_label'] );
						$show_count = ! empty( $day['show_count'] );
						$title      = (string) ( $day['date'] ?? '' ) . ': ' . (string) $count;
						?>
						<div class="appointdash-analytics-bars__col<?php echo 0 === $count ? ' is-empty' : ''; ?>" title="<?php echo esc_attr( $title ); ?>">
							<span class="appointdash-analytics-bars__count<?php echo $show_count ? '' : ' is-hidden'; ?>">
								<?php echo $show_count ? esc_html( (string) $count ) : ''; ?>
							</span>
							<span class="appointdash-analytics-bars__track">
								<span class="appointdash-analytics-bars__fill" style="height: <?php echo esc_attr( (string) max( $count > 0 ? 6 : 0, $pct ) ); ?>%;"></span>
							</span>
							<span class="appointdash-analytics-bars__label<?php echo $show_label ? '' : ' is-hidden'; ?>">
								<?php echo $show_label ? esc_html( (string) ( $day['label'] ?? '' ) ) : ''; ?>
							</span>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
	</section>

	<section class="appointdash-card appointdash-analytics-activity">
		<div class="appointdash-card__header">
			<div>
				<h2><?php esc_html_e( 'Activity', 'appointdash' ); ?></h2>
				<p class="appointdash-analytics-chart__sub"><?php esc_html_e( 'Recent actions across Admin, Manager, and Agent.', 'appointdash' ); ?></p>
			</div>
		</div>
		<div class="appointdash-card__body appointdash-card__body--flush">
			<?php if ( empty( $entries ) ) : ?>
				<div class="appointdash-analytics-empty">
					<p><?php esc_html_e( 'No activity recorded yet. Booking create, confirm, and cancel actions will show up here.', 'appointdash' ); ?></p>
				</div>
			<?php else : ?>
				<table class="appointdash-table appointdash-analytics-table">
					<thead>
						<tr>
							<th class="appointdash-analytics-table__when"><?php esc_html_e( 'When', 'appointdash' ); ?></th>
							<th><?php esc_html_e( 'Actor', 'appointdash' ); ?></th>
							<th><?php esc_html_e( 'Action', 'appointdash' ); ?></th>
							<th><?php esc_html_e( 'Details', 'appointdash' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $entries as $entry ) : ?>
							<?php
							$uid    = (int) $entry->actor_user_id;
							$who    = $uid > 0 ? ( $actors[ $uid ] ?? __( 'Unknown user', 'appointdash' ) ) : __( 'System', 'appointdash' );
							$when   = DateTimeHelper::format_local_datetime( (string) $entry->created_at_utc, $timezone );
							$action = (string) $entry->action;
							$label  = $action_labels[ $action ] ?? ucwords( str_replace( array( '.', '_' ), ' ', $action ) );
							$role   = (string) $entry->actor_role;
							?>
							<tr>
								<td class="appointdash-analytics-table__when">
									<time datetime="<?php echo esc_attr( (string) $entry->created_at_utc ); ?>"><?php echo esc_html( $when ); ?></time>
								</td>
								<td>
									<div class="appointdash-analytics-actor">
										<span class="appointdash-analytics-actor__name"><?php echo esc_html( $who ); ?></span>
										<span class="appointdash-analytics-role <?php echo esc_attr( $role_class( $role ) ); ?>"><?php echo esc_html( $role ); ?></span>
									</div>
								</td>
								<td>
									<span class="appointdash-analytics-action"><?php echo esc_html( $label ); ?></span>
								</td>
								<td>
									<span class="appointdash-analytics-detail"><?php echo esc_html( (string) $entry->summary ); ?></span>
									<?php if ( 'booking' === (string) $entry->object_type && (int) $entry->object_id > 0 ) : ?>
										<a class="appointdash-analytics-detail__link" href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-bookings&action=view&id=' . (int) $entry->object_id ) ); ?>">
											#<?php echo esc_html( (string) (int) $entry->object_id ); ?>
										</a>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<?php if ( (int) $pagination['total_pages'] > 1 ) : ?>
					<div class="appointdash-analytics-pager">
						<p class="appointdash-analytics-pager__summary">
							<?php
							$from = ( ( (int) $pagination['page'] - 1 ) * (int) $pagination['per_page'] ) + 1;
							$to   = min( (int) $pagination['total'], (int) $pagination['page'] * (int) $pagination['per_page'] );
							echo esc_html(
								sprintf(
									/* translators: 1: from, 2: to, 3: total */
									__( 'Showing %1$d–%2$d of %3$d', 'appointdash' ),
									$from,
									$to,
									(int) $pagination['total']
								)
							);
							?>
						</p>
						<div class="appointdash-analytics-pager__links">
							<?php
							$current = (int) $pagination['page'];
							$pages   = (int) $pagination['total_pages'];
							$shown   = array();
							for ( $i = 1; $i <= $pages; $i++ ) {
								$keep = $pages <= 9
									|| 1 === $i
									|| $i === $pages
									|| abs( $i - $current ) <= 1;
								if ( $keep ) {
									$shown[] = $i;
								}
							}
							$prev = 0;
							foreach ( $shown as $i ) {
								if ( $prev && $i > $prev + 1 ) {
									echo '<span class="appointdash-analytics-pager__ellipsis">…</span>';
								}
								$url = add_query_arg(
									array_merge(
										(array) $pagination['base_args'],
										array( 'paged' => $i )
									),
									admin_url( 'admin.php' )
								);
								printf(
									'<a class="appointdash-analytics-pager__btn%s" href="%s">%s</a>',
									$i === $current ? ' is-active' : '',
									esc_url( $url ),
									esc_html( (string) $i )
								);
								$prev = $i;
							}
							?>
						</div>
					</div>
				<?php endif; ?>
			<?php endif; ?>
		</div>
	</section>
</div>
