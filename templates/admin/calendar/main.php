<?php
/**
 * Admin calendar (month / week / day).
 *
 * @var string $view
 * @var array{staff_id:int,service_id:int,location_id:int,status:string} $filters
 * @var array<int,array<string,mixed>> $days
 * @var string[] $weekday_labels
 * @var string $period_label
 * @var string $prev_url
 * @var string $next_url
 * @var string $today_url
 * @var string $month_url
 * @var string $week_url
 * @var string $day_url
 * @var array<string,mixed> $jump_base_args
 * @var string $anchor_date
 * @var object[] $all_staff
 * @var object[] $all_services
 * @var object[] $all_locations
 * @var array{location_staff:array<string,int[]>,location_services:array<string,int[]>,staff_services:array<string,int[]>} $relation_maps
 * @var string[] $status_options
 * @var bool $can_manage
 * @var string $notice
 * @var string[] $errors
 * @var string $timezone
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View variables are extracted into this template's scope by View::render(); they are not globals. Functions and hooks here are prefixed.

use AmtekBooking\Admin\View;

$view           = $view ?? 'month';
$filters        = $filters ?? array( 'staff_id' => 0, 'service_id' => 0, 'location_id' => 0, 'status' => '' );
$days           = $days ?? array();
$weekday_labels = $weekday_labels ?? array();
$anchor_date    = $anchor_date ?? '';
$day_url        = $day_url ?? '';
$jump_base_args = $jump_base_args ?? array( 'page' => 'appointdash-calendar', 'view' => $view );
$relation_maps  = $relation_maps ?? array(
	'location_staff'    => array(),
	'location_services' => array(),
	'staff_services'    => array(),
);
$can_manage     = ! empty( $can_manage );
$notice         = $notice ?? '';
$errors         = $errors ?? array();
$status_labels  = array(
	'pending'   => __( 'Pending', 'appointdash' ),
	'confirmed' => __( 'Confirmed', 'appointdash' ),
	'cancelled' => __( 'Cancelled', 'appointdash' ),
	'rejected'  => __( 'Rejected', 'appointdash' ),
	'completed' => __( 'Completed', 'appointdash' ),
);
$filter_count = 0;
if ( (int) $filters['staff_id'] > 0 ) {
	++$filter_count;
}
if ( (int) $filters['service_id'] > 0 ) {
	++$filter_count;
}
if ( (int) $filters['location_id'] > 0 ) {
	++$filter_count;
}
if ( '' !== (string) $filters['status'] ) {
	++$filter_count;
}
$has_filters = $filter_count > 0;
$reset_url   = add_query_arg(
	array(
		'page' => 'appointdash-calendar',
		'view' => $view,
		'date' => $anchor_date,
	),
	admin_url( 'admin.php' )
);

$today_label = __( 'Today', 'appointdash' );
if ( 'week' === $view ) {
	$today_label = __( 'This week', 'appointdash' );
} elseif ( 'month' === $view ) {
	$today_label = __( 'This month', 'appointdash' );
}

/**
 * Build a day-view URL for a calendar cell.
 *
 * @param string               $date Date Y-m-d.
 * @param array<string,mixed>  $args Base query args.
 */
$day_link = static function ( string $date ) use ( $jump_base_args ): string {
	return add_query_arg(
		array_merge( $jump_base_args, array( 'view' => 'day', 'date' => $date ) ),
		admin_url( 'admin.php' )
	);
};
?>
<div class="wrap appointdash-admin-wrap">
	<?php
	View::partial(
		'page-header',
		array(
			'title'    => __( 'Calendar', 'appointdash' ),
			'subtitle' => __( 'Day, week, and month overview of appointments.', 'appointdash' ),
		)
	);
	?>

	<?php View::partial( 'notices', array( 'notice' => $notice, 'errors' => $errors ) ); ?>

	<div class="appointdash-cal-toolbar">
		<div class="appointdash-cal-tabs" role="tablist">
			<a href="<?php echo esc_url( $month_url ); ?>" class="appointdash-cal-tab<?php echo 'month' === $view ? ' is-active' : ''; ?>"><?php esc_html_e( 'Month', 'appointdash' ); ?></a>
			<a href="<?php echo esc_url( $week_url ); ?>" class="appointdash-cal-tab<?php echo 'week' === $view ? ' is-active' : ''; ?>"><?php esc_html_e( 'Week', 'appointdash' ); ?></a>
			<a href="<?php echo esc_url( $day_url ); ?>" class="appointdash-cal-tab<?php echo 'day' === $view ? ' is-active' : ''; ?>"><?php esc_html_e( 'Day', 'appointdash' ); ?></a>
		</div>
		<div class="appointdash-actions-row appointdash-cal-toolbar__actions">
			<form method="get" class="appointdash-cal-jump" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<?php foreach ( $jump_base_args as $key => $value ) : ?>
					<?php if ( 'date' === $key ) : ?>
						<?php continue; ?>
					<?php endif; ?>
					<input type="hidden" name="<?php echo esc_attr( (string) $key ); ?>" value="<?php echo esc_attr( (string) $value ); ?>" />
				<?php endforeach; ?>
				<label class="screen-reader-text" for="appointdash-cal-jump-date"><?php esc_html_e( 'Go to date', 'appointdash' ); ?></label>
				<input type="date" name="date" id="appointdash-cal-jump-date" class="appointdash-input appointdash-cal-jump__input" value="<?php echo esc_attr( $anchor_date ); ?>" />
				<button type="submit" class="button appointdash-btn-outline"><?php esc_html_e( 'Go', 'appointdash' ); ?></button>
			</form>
			<?php if ( $can_manage ) : ?>
				<button type="button" class="button appointdash-btn-outline" id="appointdash-cal-open-block" aria-haspopup="dialog" aria-expanded="false">
					<span class="dashicons dashicons-clock" style="font-size:16px; width:16px; height:16px; line-height:16px;"></span>
					<?php esc_html_e( 'Block time', 'appointdash' ); ?>
				</button>
			<?php endif; ?>
			<button
				type="button"
				class="button appointdash-cal-filter-btn<?php echo $has_filters ? ' is-active' : ''; ?>"
				id="appointdash-cal-open-filters"
				aria-haspopup="dialog"
				aria-expanded="false"
			>
				<?php esc_html_e( 'Filters', 'appointdash' ); ?>
				<?php if ( $has_filters ) : ?>
					<span class="appointdash-cal-filter-btn__count"><?php echo esc_html( (string) $filter_count ); ?></span>
				<?php endif; ?>
			</button>
			<?php if ( $has_filters ) : ?>
				<a href="<?php echo esc_url( $reset_url ); ?>" class="button appointdash-btn-outline appointdash-cal-filter-reset"><?php esc_html_e( 'Reset', 'appointdash' ); ?></a>
			<?php endif; ?>
			<a href="<?php echo esc_url( $prev_url ); ?>" class="button appointdash-btn-outline"><?php esc_html_e( 'Previous', 'appointdash' ); ?></a>
			<a href="<?php echo esc_url( $today_url ); ?>" class="button appointdash-btn-outline"><?php echo esc_html( $today_label ); ?></a>
			<a href="<?php echo esc_url( $next_url ); ?>" class="button appointdash-btn-outline"><?php esc_html_e( 'Next', 'appointdash' ); ?></a>
		</div>
	</div>

	<div class="appointdash-card" style="margin-bottom:20px;">
		<div class="appointdash-card__header">
			<h2><?php echo esc_html( $period_label ); ?></h2>
			<div class="appointdash-cal-legend" aria-hidden="true">
				<span class="appointdash-cal-legend__item appointdash-cal-legend__item--pending"><?php esc_html_e( 'Pending', 'appointdash' ); ?></span>
				<span class="appointdash-cal-legend__item appointdash-cal-legend__item--confirmed"><?php esc_html_e( 'Confirmed', 'appointdash' ); ?></span>
				<?php
				?>
			</div>
		</div>
		<div class="appointdash-card__body appointdash-card__body--flush">
			<?php if ( 'month' === $view ) : ?>
				<div class="appointdash-month-grid">
					<div class="appointdash-month-grid__head">
						<?php foreach ( $weekday_labels as $label ) : ?>
							<div class="appointdash-month-grid__dow"><?php echo esc_html( $label ); ?></div>
						<?php endforeach; ?>
					</div>
					<div class="appointdash-month-grid__body">
						<?php foreach ( $days as $day ) : ?>
							<div class="appointdash-month-cell<?php echo ! empty( $day['is_today'] ) ? ' is-today' : ''; ?><?php echo ! empty( $day['is_outside'] ) ? ' is-outside' : ''; ?>">
								<div class="appointdash-month-cell__header">
									<a class="appointdash-month-cell__num" href="<?php echo esc_url( $day_link( (string) $day['date'] ) ); ?>" title="<?php esc_attr_e( 'View day', 'appointdash' ); ?>">
										<?php echo esc_html( (string) $day['day_num'] ); ?>
									</a>
									<?php if ( ! empty( $day['items'] ) ) : ?>
										<span class="appointdash-month-cell__count"><?php echo esc_html( (string) count( $day['items'] ) ); ?></span>
									<?php endif; ?>
								</div>
								<div class="appointdash-month-cell__events">
									<?php foreach ( $day['items'] as $item ) : ?>
										<?php
										?>
										<button
											type="button"
											class="appointdash-cal-event appointdash-cal-event--<?php echo esc_attr( (string) $item['status'] ); ?><?php
											?> appointdash-cal-event-trigger"
											data-booking-id="<?php echo esc_attr( (string) $item['booking']->id ); ?>"
											data-status="<?php echo esc_attr( (string) $item['status'] ); ?>"
											data-datetime="<?php echo esc_attr( (string) $item['datetime'] ); ?>"
											data-service="<?php echo esc_attr( (string) $item['service_name'] ); ?>"
											data-staff="<?php echo esc_attr( (string) $item['staff_name'] ); ?>"
											data-customer="<?php echo esc_attr( (string) $item['customer_name'] ); ?>"
											data-location="<?php echo esc_attr( (string) $item['location_name'] ); ?>"
											<?php
											?>
											data-view-url="<?php echo esc_url( (string) $item['view_url'] ); ?>"
											data-edit-url="<?php echo esc_url( (string) $item['edit_url'] ); ?>"
											title="<?php echo esc_attr( (string) $item['service_name'] ); ?>"
										>
											<span class="appointdash-cal-event__time"><?php echo esc_html( (string) $item['time'] ); ?></span>
											<span class="appointdash-cal-event__title"><?php echo esc_html( (string) $item['service_name'] ); ?></span>
											<?php
											?>
										</button>
									<?php endforeach; ?>
									<?php foreach ( ( $day['blocks'] ?? array() ) as $block ) : ?>
										<span class="appointdash-cal-event appointdash-cal-event--blocked" title="<?php echo esc_attr( sprintf( '%s — %s', (string) $block['owner_name'], (string) ( $block['reason'] ?: __( 'Blocked time', 'appointdash' ) ) ) ); ?>">
											<span class="appointdash-cal-event__time"><?php echo esc_html( (string) $block['start'] ); ?></span>
											<span class="appointdash-cal-event__title"><?php esc_html_e( 'Blocked', 'appointdash' ); ?></span>
										</span>
									<?php endforeach; ?>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
			<?php elseif ( 'week' === $view ) : ?>
				<div class="appointdash-week-grid">
					<?php foreach ( $days as $day ) : ?>
						<div class="appointdash-week-col<?php echo ! empty( $day['is_today'] ) ? ' is-today' : ''; ?>">
							<div class="appointdash-week-col__header">
								<a class="appointdash-week-col__link" href="<?php echo esc_url( $day_link( (string) $day['date'] ) ); ?>">
									<span class="appointdash-week-col__label"><?php echo esc_html( (string) $day['label'] ); ?></span>
									<span class="appointdash-week-col__date"><?php echo esc_html( (string) $day['day_label'] ); ?></span>
								</a>
								<span class="appointdash-week-col__count"><?php echo esc_html( (string) count( $day['items'] ) ); ?></span>
							</div>
							<div class="appointdash-week-col__body">
								<?php foreach ( ( $day['blocks'] ?? array() ) as $block ) : ?>
									<div class="appointdash-week-event appointdash-week-event--blocked">
										<span class="appointdash-week-event__time"><?php echo esc_html( (string) $block['start'] . ' – ' . (string) $block['end'] ); ?></span>
										<span class="appointdash-week-event__title"><?php esc_html_e( 'Blocked time', 'appointdash' ); ?></span>
										<span class="appointdash-week-event__meta"><?php echo esc_html( (string) $block['owner_name'] ); ?></span>
									</div>
								<?php endforeach; ?>
								<?php if ( empty( $day['items'] ) && empty( $day['blocks'] ) ) : ?>
									<p class="appointdash-week-empty"><?php esc_html_e( 'No bookings', 'appointdash' ); ?></p>
								<?php else : ?>
									<?php foreach ( $day['items'] as $item ) : ?>
										<?php
										?>
										<button
											type="button"
											class="appointdash-week-event appointdash-week-event--<?php echo esc_attr( (string) $item['status'] ); ?><?php
											?> appointdash-cal-event-trigger"
											data-booking-id="<?php echo esc_attr( (string) $item['booking']->id ); ?>"
											data-status="<?php echo esc_attr( (string) $item['status'] ); ?>"
											data-datetime="<?php echo esc_attr( (string) $item['datetime'] ); ?>"
											data-service="<?php echo esc_attr( (string) $item['service_name'] ); ?>"
											data-staff="<?php echo esc_attr( (string) $item['staff_name'] ); ?>"
											data-customer="<?php echo esc_attr( (string) $item['customer_name'] ); ?>"
											data-location="<?php echo esc_attr( (string) $item['location_name'] ); ?>"
											<?php
											?>
											data-view-url="<?php echo esc_url( (string) $item['view_url'] ); ?>"
											data-edit-url="<?php echo esc_url( (string) $item['edit_url'] ); ?>"
										>
											<span class="appointdash-week-event__time"><?php echo esc_html( (string) $item['time'] ); ?></span>
											<span class="appointdash-week-event__title">
												<?php echo esc_html( (string) $item['service_name'] ); ?>
												<?php
												?>
											</span>
											<span class="appointdash-week-event__meta"><?php echo esc_html( (string) $item['customer_name'] ); ?></span>
											<span class="appointdash-week-event__meta"><?php echo esc_html( (string) $item['staff_name'] ); ?></span>
										</button>
									<?php endforeach; ?>
								<?php endif; ?>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
			<?php else : ?>
				<?php
				$day       = $days[0] ?? null;
				$day_items = is_array( $day ) ? ( $day['items'] ?? array() ) : array();
				?>
				<?php $day_blocks = is_array( $day ) ? ( $day['blocks'] ?? array() ) : array(); ?>
				<div class="appointdash-day-view<?php echo ! empty( $day['is_today'] ) ? ' is-today' : ''; ?>">
					<?php if ( ! empty( $day_blocks ) ) : ?>
						<ul class="appointdash-day-view__list appointdash-day-view__list--blocks">
							<?php foreach ( $day_blocks as $block ) : ?>
								<li>
									<div class="appointdash-day-event appointdash-day-event--blocked">
										<span class="appointdash-day-event__time"><?php echo esc_html( (string) $block['start'] ); ?></span>
										<span class="appointdash-day-event__body">
											<span class="appointdash-day-event__title"><?php esc_html_e( 'Blocked time', 'appointdash' ); ?></span>
											<span class="appointdash-day-event__meta">
												<?php echo esc_html( (string) $block['start'] . ' – ' . (string) $block['end'] . ' · ' . (string) $block['owner_name'] ); ?>
												<?php if ( '' !== (string) $block['reason'] ) : ?>
													· <?php echo esc_html( (string) $block['reason'] ); ?>
												<?php endif; ?>
											</span>
										</span>
										<?php if ( $can_manage ) : ?>
											<a class="appointdash-action-btn appointdash-action-btn--danger appointdash-delete-trigger" href="<?php echo esc_url( (string) $block['delete_url'] ); ?>" data-confirm="<?php echo esc_attr__( 'Remove this blocked time? Those slots become bookable again.', 'appointdash' ); ?>" title="<?php esc_attr_e( 'Remove block', 'appointdash' ); ?>">
												<span class="dashicons dashicons-trash"></span>
											</a>
										<?php endif; ?>
									</div>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
					<?php if ( empty( $day_items ) ) : ?>
						<div class="appointdash-day-view__empty">
							<p><?php esc_html_e( 'No bookings scheduled for this day.', 'appointdash' ); ?></p>
						</div>
					<?php else : ?>
						<ul class="appointdash-day-view__list">
							<?php foreach ( $day_items as $item ) : ?>
								<?php
								?>
								<li>
									<button
										type="button"
										class="appointdash-day-event appointdash-day-event--<?php echo esc_attr( (string) $item['status'] ); ?><?php
										?> appointdash-cal-event-trigger"
										data-booking-id="<?php echo esc_attr( (string) $item['booking']->id ); ?>"
										data-status="<?php echo esc_attr( (string) $item['status'] ); ?>"
										data-datetime="<?php echo esc_attr( (string) $item['datetime'] ); ?>"
										data-service="<?php echo esc_attr( (string) $item['service_name'] ); ?>"
										data-staff="<?php echo esc_attr( (string) $item['staff_name'] ); ?>"
										data-customer="<?php echo esc_attr( (string) $item['customer_name'] ); ?>"
										data-location="<?php echo esc_attr( (string) $item['location_name'] ); ?>"
										<?php
										?>
										data-view-url="<?php echo esc_url( (string) $item['view_url'] ); ?>"
										data-edit-url="<?php echo esc_url( (string) $item['edit_url'] ); ?>"
									>
										<span class="appointdash-day-event__time"><?php echo esc_html( (string) $item['time'] ); ?></span>
										<span class="appointdash-day-event__body">
											<span class="appointdash-day-event__title">
												<?php echo esc_html( (string) $item['service_name'] ); ?>
												<?php
												?>
											</span>
											<span class="appointdash-day-event__meta">
												<?php echo esc_html( (string) $item['customer_name'] ); ?>
												·
												<?php echo esc_html( (string) $item['staff_name'] ); ?>
												·
												<?php echo esc_html( (string) $item['location_name'] ); ?>
											</span>
										</span>
										<span class="appointdash-day-event__status"><?php echo esc_html( $status_labels[ (string) $item['status'] ] ?? (string) $item['status'] ); ?></span>
									</button>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
	</div>
</div>

<div class="appointdash-modal-overlay" id="appointdash-cal-quickview">
	<div class="appointdash-modal-card appointdash-cal-quickview" role="dialog" aria-modal="true" aria-labelledby="appointdash-cal-qv-title">
		<div class="appointdash-cal-quickview__header">
			<h2 id="appointdash-cal-qv-title"><?php esc_html_e( 'Booking', 'appointdash' ); ?></h2>
			<div class="appointdash-cal-quickview__badges">
				<span class="appointdash-cal-qv-badge" id="appointdash-cal-qv-status"></span>
				<?php
				?>
			</div>
		</div>
		<dl class="appointdash-cal-quickview__dl">
			<div><dt><?php esc_html_e( 'When', 'appointdash' ); ?></dt><dd id="appointdash-cal-qv-datetime"></dd></div>
			<div><dt><?php echo esc_html( \AmtekBooking\Support\Labels::singular( 'service' ) ); ?></dt><dd id="appointdash-cal-qv-service"></dd></div>
			<div><dt><?php echo esc_html( \AmtekBooking\Support\Labels::singular( 'staff' ) ); ?></dt><dd id="appointdash-cal-qv-staff"></dd></div>
			<div><dt><?php esc_html_e( 'Customer', 'appointdash' ); ?></dt><dd id="appointdash-cal-qv-customer"></dd></div>
			<div><dt><?php echo esc_html( \AmtekBooking\Support\Labels::singular( 'location' ) ); ?></dt><dd id="appointdash-cal-qv-location"></dd></div>
			<?php
			?>
		</dl>
		<div class="appointdash-modal-buttons appointdash-cal-quickview__actions">
			<a href="#" class="button button-primary appointdash-btn-primary" id="appointdash-cal-qv-view"><?php esc_html_e( 'View details', 'appointdash' ); ?></a>
			<?php if ( $can_manage ) : ?>
				<a href="#" class="button appointdash-btn-outline" id="appointdash-cal-qv-edit"><?php esc_html_e( 'Edit', 'appointdash' ); ?></a>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-bookings' ) ); ?>" id="appointdash-cal-qv-approve-form" class="appointdash-cal-qv-pending-only" style="display:none;margin:0;">
					<?php wp_nonce_field( 'appointdash_booking_action', 'appointdash_booking_nonce' ); ?>
					<input type="hidden" name="booking_id" value="" id="appointdash-cal-qv-booking-id-approve" />
					<input type="hidden" name="appointdash_booking_action" value="approve" />
					<button type="submit" class="button appointdash-btn-outline"><?php esc_html_e( 'Approve', 'appointdash' ); ?></button>
				</form>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-bookings' ) ); ?>" id="appointdash-cal-qv-reject-form" class="appointdash-cal-qv-pending-only" style="display:none;margin:0;">
					<?php wp_nonce_field( 'appointdash_booking_action', 'appointdash_booking_nonce' ); ?>
					<input type="hidden" name="booking_id" value="" id="appointdash-cal-qv-booking-id-reject" />
					<input type="hidden" name="appointdash_booking_action" value="reject" />
					<button type="submit" class="button appointdash-btn-outline"><?php esc_html_e( 'Reject', 'appointdash' ); ?></button>
				</form>
			<?php endif; ?>
			<button type="button" class="button appointdash-btn-outline" id="appointdash-cal-qv-close"><?php esc_html_e( 'Close', 'appointdash' ); ?></button>
		</div>
	</div>
</div>

<div
	class="appointdash-modal-overlay"
	id="appointdash-cal-filters-modal"
	data-appointdash-relations="<?php echo esc_attr( wp_json_encode( $relation_maps ) ); ?>"
>
	<div class="appointdash-modal-card appointdash-cal-filters-modal" role="dialog" aria-modal="true" aria-labelledby="appointdash-cal-filters-title">
		<div class="appointdash-cal-filters-modal__header">
			<h2 id="appointdash-cal-filters-title"><?php esc_html_e( 'Filters', 'appointdash' ); ?></h2>
			<button type="button" class="button-link appointdash-cal-filters-modal__close" id="appointdash-cal-filters-close" aria-label="<?php esc_attr_e( 'Close', 'appointdash' ); ?>">&times;</button>
		</div>
		<form method="get" class="appointdash-cal-filters-form" id="appointdash-cal-filters-form">
			<input type="hidden" name="page" value="appointdash-calendar" />
			<input type="hidden" name="view" value="<?php echo esc_attr( $view ); ?>" />
			<input type="hidden" name="date" value="<?php echo esc_attr( $anchor_date ); ?>" />
			<div class="appointdash-cal-filters-form__fields">
				<label class="appointdash-field">
					<span class="appointdash-label"><?php echo esc_html( \AmtekBooking\Support\Labels::singular( 'location' ) ); ?></span>
					<select name="location_id" id="appointdash-cal-filter-location" class="appointdash-select appointdash-cascade-location">
						<option value=""><?php esc_html_e( 'All locations', 'appointdash' ); ?></option>
						<?php foreach ( $all_locations as $location ) : ?>
							<option value="<?php echo esc_attr( (string) $location->id ); ?>" <?php selected( (int) $filters['location_id'], (int) $location->id ); ?>><?php echo esc_html( (string) $location->name ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label class="appointdash-field">
					<span class="appointdash-label"><?php echo esc_html( \AmtekBooking\Support\Labels::singular( 'staff' ) ); ?></span>
					<select name="staff_id" id="appointdash-cal-filter-staff" class="appointdash-select appointdash-cascade-staff">
						<option value=""><?php esc_html_e( 'All staff', 'appointdash' ); ?></option>
						<?php foreach ( $all_staff as $member ) : ?>
							<option value="<?php echo esc_attr( (string) $member->id ); ?>" <?php selected( (int) $filters['staff_id'], (int) $member->id ); ?>><?php echo esc_html( (string) $member->display_name ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label class="appointdash-field">
					<span class="appointdash-label"><?php echo esc_html( \AmtekBooking\Support\Labels::singular( 'service' ) ); ?></span>
					<select name="service_id" id="appointdash-cal-filter-service" class="appointdash-select appointdash-cascade-service">
						<option value=""><?php esc_html_e( 'All services', 'appointdash' ); ?></option>
						<?php foreach ( $all_services as $service ) : ?>
							<option value="<?php echo esc_attr( (string) $service->id ); ?>" <?php selected( (int) $filters['service_id'], (int) $service->id ); ?>><?php echo esc_html( (string) $service->name ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label class="appointdash-field">
					<span class="appointdash-label"><?php esc_html_e( 'Status', 'appointdash' ); ?></span>
					<select name="status" class="appointdash-select">
						<option value=""><?php esc_html_e( 'Active (pending + confirmed)', 'appointdash' ); ?></option>
						<?php foreach ( $status_options as $status_key ) : ?>
							<option value="<?php echo esc_attr( $status_key ); ?>" <?php selected( (string) $filters['status'], $status_key ); ?>><?php echo esc_html( $status_labels[ $status_key ] ?? $status_key ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
			</div>
			<div class="appointdash-modal-buttons appointdash-cal-filters-modal__actions">
				<button type="submit" class="button button-primary appointdash-btn-primary"><?php esc_html_e( 'Apply filters', 'appointdash' ); ?></button>
				<a href="<?php echo esc_url( $reset_url ); ?>" class="button appointdash-btn-outline"><?php esc_html_e( 'Reset', 'appointdash' ); ?></a>
				<button type="button" class="button appointdash-btn-outline" id="appointdash-cal-filters-cancel"><?php esc_html_e( 'Cancel', 'appointdash' ); ?></button>
			</div>
		</form>
	</div>
</div>

<?php if ( $can_manage ) : ?>
	<?php
	?>

<div class="appointdash-modal-overlay" id="appointdash-cal-block-modal">
	<div class="appointdash-modal-card appointdash-cal-filters-modal" role="dialog" aria-modal="true" aria-labelledby="appointdash-cal-block-title">
		<div class="appointdash-cal-filters-modal__header">
			<h2 id="appointdash-cal-block-title"><?php esc_html_e( 'Block time', 'appointdash' ); ?></h2>
			<button type="button" class="button-link appointdash-cal-filters-modal__close" id="appointdash-cal-block-close" aria-label="<?php esc_attr_e( 'Close', 'appointdash' ); ?>">&times;</button>
		</div>
		<form method="post" class="appointdash-cal-filters-form">
			<?php wp_nonce_field( 'appointdash_block_save', 'appointdash_block_nonce' ); ?>
			<input type="hidden" name="appointdash_block_save" value="1" />
			<input type="hidden" name="redirect_to" value="<?php echo esc_url( add_query_arg( array_merge( $jump_base_args, array( 'date' => $anchor_date ) ), admin_url( 'admin.php' ) ) ); ?>" />

			<p class="appointdash-help" style="margin: 0 0 12px;">
				<?php esc_html_e( 'Makes a time range unavailable without creating a booking — for meetings, deliveries, or maintenance.', 'appointdash' ); ?>
			</p>

			<div class="appointdash-cal-filters-form__fields">
				<label class="appointdash-field">
					<span class="appointdash-label"><?php esc_html_e( 'Block for', 'appointdash' ); ?></span>
					<select name="owner_type" id="appointdash-block-owner-type" class="appointdash-select">
						<option value="staff"><?php esc_html_e( 'A staff member', 'appointdash' ); ?></option>
						<option value="location"><?php esc_html_e( 'A location', 'appointdash' ); ?></option>
					</select>
				</label>

				<label class="appointdash-field" id="appointdash-block-staff-field">
					<span class="appointdash-label"><?php esc_html_e( 'Staff member', 'appointdash' ); ?></span>
					<select name="owner_id" id="appointdash-block-staff" class="appointdash-select">
						<?php foreach ( $all_staff as $member ) : ?>
							<option value="<?php echo esc_attr( (string) $member->id ); ?>" <?php selected( (int) $filters['staff_id'], (int) $member->id ); ?>><?php echo esc_html( (string) $member->display_name ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>

				<label class="appointdash-field" id="appointdash-block-location-field" style="display: none;">
					<span class="appointdash-label"><?php echo esc_html( \AmtekBooking\Support\Labels::singular( 'location' ) ); ?></span>
					<select id="appointdash-block-location" class="appointdash-select" disabled>
						<?php foreach ( $all_locations as $location ) : ?>
							<option value="<?php echo esc_attr( (string) $location->id ); ?>" <?php selected( (int) $filters['location_id'], (int) $location->id ); ?>><?php echo esc_html( (string) $location->name ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>

				<label class="appointdash-field">
					<span class="appointdash-label"><?php esc_html_e( 'Date', 'appointdash' ); ?></span>
					<input type="date" name="block_date" class="appointdash-input" value="<?php echo esc_attr( $anchor_date ); ?>" required />
				</label>

				<label class="appointdash-field">
					<span class="appointdash-label"><?php esc_html_e( 'From', 'appointdash' ); ?></span>
					<input type="time" name="start_time" class="appointdash-input" value="09:00" required />
				</label>

				<label class="appointdash-field">
					<span class="appointdash-label"><?php esc_html_e( 'To', 'appointdash' ); ?></span>
					<input type="time" name="end_time" class="appointdash-input" value="10:00" required />
				</label>

				<label class="appointdash-field">
					<span class="appointdash-label"><?php esc_html_e( 'Reason', 'appointdash' ); ?></span>
					<input type="text" name="reason" class="appointdash-input" placeholder="<?php esc_attr_e( 'Optional note for your team', 'appointdash' ); ?>" />
				</label>
			</div>

			<div class="appointdash-modal-buttons appointdash-cal-filters-modal__actions">
				<button type="submit" class="button button-primary appointdash-btn-primary"><?php esc_html_e( 'Block this time', 'appointdash' ); ?></button>
				<button type="button" class="button appointdash-btn-outline" id="appointdash-cal-block-cancel"><?php esc_html_e( 'Cancel', 'appointdash' ); ?></button>
			</div>
		</form>
	</div>
</div>

	<div class="appointdash-modal-overlay" id="appointdash-delete-confirm-modal">
		<div class="appointdash-modal-card">
			<p class="appointdash-modal-message" id="appointdash-delete-confirm-message"></p>
			<div class="appointdash-modal-buttons">
				<a href="#" class="button button-primary appointdash-btn-primary appointdash-btn-danger" id="appointdash-delete-confirm-yes"><?php esc_html_e( 'Yes, remove', 'appointdash' ); ?></a>
				<button type="button" class="button appointdash-btn-outline" id="appointdash-delete-confirm-cancel"><?php esc_html_e( 'Cancel', 'appointdash' ); ?></button>
			</div>
		</div>
	</div>
<?php endif; ?>
