<?php
/**
 * Admin dashboard template.
 *
 * @var array{today:int,week:int,pending:int,confirmed:int,cancelled:int,cancelled_week:int,reschedule:int,upcoming:int} $stats
 * @var array<int,array<string,mixed>> $today_rows
 * @var array<int,array<string,mixed>> $upcoming_rows
 * @var array<int,array<string,mixed>> $attention
 * @var array<int,array<string,mixed>> $week_preview
 * @var array<string,mixed>|null $next
 * @var string $today_local
 * @var string $week_start_local
 * @var string $week_end_local
 * @var string $upcoming_end_local
 * @var string $week_label
 * @var string $greeting
 * @var string $display_name
 * @var string $business_name
 * @var string $date_heading
 * @var string $timezone
 * @var bool $can_manage
 * @var bool $is_agent
 * @var bool $agent_linked
 * @var string $schedule_url
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View variables are extracted into this template's scope by View::render(); they are not globals. Functions and hooks here are prefixed.

use AmtekBooking\Admin\View;

$needs_attention = (int) $stats['pending'] + (int) $stats['reschedule'];
$is_agent        = ! empty( $is_agent );
$agent_linked    = ! empty( $agent_linked );
$schedule_url    = $schedule_url ?? admin_url( 'admin.php?page=appointdash-staff' );
?>
<div class="wrap appointdash-admin-wrap appointdash-dash<?php echo $is_agent ? ' appointdash-dash--agent' : ''; ?>">
	<header class="appointdash-dash-hero">
		<div class="appointdash-dash-hero__main">
			<p class="appointdash-dash-hero__eyebrow"><?php echo esc_html( $business_name ); ?></p>
			<h1 class="appointdash-dash-hero__title">
				<?php echo esc_html( $greeting ); ?><?php echo $display_name ? ', ' . esc_html( $display_name ) : ''; ?>
			</h1>
			<p class="appointdash-dash-hero__sub">
				<?php if ( $is_agent ) : ?>
					<?php esc_html_e( 'Your schedule and appointments', 'appointdash' ); ?>
					<span class="appointdash-dash-hero__sep">·</span>
				<?php endif; ?>
				<?php echo esc_html( $date_heading ); ?>
				<span class="appointdash-dash-hero__sep">·</span>
				<?php echo esc_html( $timezone ); ?>
			</p>
		</div>
		<div class="appointdash-dash-hero__aside">
			<?php if ( $needs_attention > 0 ) : ?>
				<div class="appointdash-dash-pulse is-alert">
					<span class="appointdash-dash-pulse__dot"></span>
					<span>
						<?php
						echo esc_html(
							sprintf(
								/* translators: %d: items needing attention */
								_n( '%d item needs attention', '%d items need attention', $needs_attention, 'appointdash' ),
								$needs_attention
							)
						);
						?>
					</span>
				</div>
			<?php else : ?>
				<div class="appointdash-dash-pulse is-clear">
					<span class="appointdash-dash-pulse__dot"></span>
					<span><?php esc_html_e( 'Inbox clear — you’re caught up', 'appointdash' ); ?></span>
				</div>
			<?php endif; ?>
			<div class="appointdash-dash-hero__actions">
				<?php if ( $can_manage ) : ?>
					<a class="button button-primary appointdash-btn-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-bookings&action=new' ) ); ?>">
						<?php esc_html_e( 'New booking', 'appointdash' ); ?>
					</a>
					<a class="button appointdash-btn-outline" href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-calendar' ) ); ?>">
						<?php esc_html_e( 'Calendar', 'appointdash' ); ?>
					</a>
				<?php else : ?>
					<a class="button button-primary appointdash-btn-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-bookings' ) ); ?>">
						<?php esc_html_e( 'My bookings', 'appointdash' ); ?>
					</a>
					<?php if ( $agent_linked ) : ?>
						<a class="button appointdash-btn-outline" href="<?php echo esc_url( $schedule_url ); ?>">
							<?php esc_html_e( 'My schedule', 'appointdash' ); ?>
						</a>
					<?php endif; ?>
				<?php endif; ?>
			</div>
		</div>
	</header>

	<?php if ( $is_agent && ! $agent_linked ) : ?>
		<div class="appointdash-alert appointdash-alert--warning" style="margin-bottom: 20px;">
			<p>
				<?php esc_html_e( 'Your WordPress account is not linked to a staff profile yet. Ask an admin to link you on a Staff record so your appointments and schedule appear here.', 'appointdash' ); ?>
			</p>
		</div>
	<?php endif; ?>

	<?php if ( $next ) : ?>
		<a class="appointdash-dash-next" href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-bookings&action=view&id=' . (int) $next['booking']->id ) ); ?>">
			<div class="appointdash-dash-next__badge"><?php esc_html_e( 'Up next', 'appointdash' ); ?></div>
			<div class="appointdash-dash-next__body">
				<div class="appointdash-dash-next__when">
					<span class="appointdash-dash-next__time"><?php echo esc_html( (string) $next['time'] ); ?></span>
					<span class="appointdash-dash-next__date"><?php echo esc_html( (string) $next['date_time'] ); ?></span>
				</div>
				<div class="appointdash-dash-next__meta">
					<strong><?php echo esc_html( (string) $next['customer_name'] ); ?></strong>
					<span><?php echo esc_html( (string) $next['service_name'] ); ?> · <?php echo esc_html( (string) $next['staff_name'] ); ?></span>
				</div>
			</div>
			<span class="appointdash-dash-next__cta"><?php esc_html_e( 'Open', 'appointdash' ); ?> →</span>
		</a>
	<?php endif; ?>

	<section class="appointdash-dash-metrics">
		<a class="appointdash-dash-metric appointdash-dash-metric--today" href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-bookings&status=on_schedule&date_from=' . rawurlencode( $today_local ) . '&date_to=' . rawurlencode( $today_local ) ) ); ?>">
			<span class="appointdash-dash-metric__icon dashicons dashicons-calendar-alt"></span>
			<span class="appointdash-dash-metric__label"><?php esc_html_e( 'Today', 'appointdash' ); ?></span>
			<span class="appointdash-dash-metric__value"><?php echo esc_html( (string) $stats['today'] ); ?></span>
			<span class="appointdash-dash-metric__hint"><?php esc_html_e( 'On the schedule', 'appointdash' ); ?></span>
		</a>
		<a class="appointdash-dash-metric appointdash-dash-metric--week" href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-bookings&status=on_schedule&date_from=' . rawurlencode( $week_start_local ) . '&date_to=' . rawurlencode( $week_end_local ) ) ); ?>">
			<span class="appointdash-dash-metric__icon dashicons dashicons-chart-bar"></span>
			<span class="appointdash-dash-metric__label"><?php esc_html_e( 'This week', 'appointdash' ); ?></span>
			<span class="appointdash-dash-metric__value"><?php echo esc_html( (string) $stats['week'] ); ?></span>
			<span class="appointdash-dash-metric__hint"><?php echo esc_html( $week_label ); ?></span>
		</a>
		<a class="appointdash-dash-metric appointdash-dash-metric--pending<?php echo $stats['pending'] > 0 ? ' is-hot' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-bookings&status=pending' ) ); ?>">
			<span class="appointdash-dash-metric__icon dashicons dashicons-clock"></span>
			<span class="appointdash-dash-metric__label"><?php esc_html_e( 'Pending', 'appointdash' ); ?></span>
			<span class="appointdash-dash-metric__value"><?php echo esc_html( (string) $stats['pending'] ); ?></span>
			<span class="appointdash-dash-metric__hint"><?php esc_html_e( 'Awaiting approval', 'appointdash' ); ?></span>
		</a>
		<a class="appointdash-dash-metric appointdash-dash-metric--cancelled" href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-bookings&view=cancelled' ) ); ?>">
			<span class="appointdash-dash-metric__icon dashicons dashicons-dismiss"></span>
			<span class="appointdash-dash-metric__label"><?php esc_html_e( 'Cancelled', 'appointdash' ); ?></span>
			<span class="appointdash-dash-metric__value"><?php echo esc_html( (string) $stats['cancelled'] ); ?></span>
			<span class="appointdash-dash-metric__hint">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %d: count */
						_n( '%d this week', '%d this week', (int) $stats['cancelled_week'], 'appointdash' ),
						(int) $stats['cancelled_week']
					)
				);
				?>
			</span>
		</a>
	</section>

	<div class="appointdash-dash-layout">
		<div class="appointdash-dash-layout__main">
			<section class="appointdash-card appointdash-dash-panel">
				<div class="appointdash-card__header">
					<div>
						<h2><?php esc_html_e( 'Today’s schedule', 'appointdash' ); ?></h2>
						<p class="appointdash-dash-panel__sub"><?php echo esc_html( $date_heading ); ?></p>
					</div>
					<a class="appointdash-link" href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-bookings&status=on_schedule&date_from=' . rawurlencode( $today_local ) . '&date_to=' . rawurlencode( $today_local ) ) ); ?>">
						<?php esc_html_e( 'Full day', 'appointdash' ); ?>
					</a>
				</div>
				<div class="appointdash-card__body">
					<?php if ( empty( $today_rows ) ) : ?>
						<div class="appointdash-dash-empty">
							<span class="dashicons dashicons-coffee"></span>
							<p><?php esc_html_e( 'No appointments on the books for today.', 'appointdash' ); ?></p>
							<?php if ( $can_manage ) : ?>
								<a class="button appointdash-btn-outline" href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-bookings&action=new' ) ); ?>">
									<?php esc_html_e( 'Book someone in', 'appointdash' ); ?>
								</a>
							<?php endif; ?>
						</div>
					<?php else : ?>
						<ol class="appointdash-dash-timeline">
							<?php foreach ( $today_rows as $row ) : ?>
								<?php
								$status   = (string) $row['booking']->status;
								$initials = '';
								$parts    = preg_split( '/\s+/', trim( (string) $row['customer_name'] ) ) ?: array();
								foreach ( array_slice( $parts, 0, 2 ) as $part ) {
									$initials .= strtoupper( substr( $part, 0, 1 ) );
								}
								if ( '' === $initials ) {
									$initials = '?';
								}
								?>
								<li class="appointdash-dash-timeline__item is-<?php echo esc_attr( $status ); ?><?php echo ! empty( $row['is_past'] ) ? ' is-past' : ''; ?>">
									<div class="appointdash-dash-timeline__rail">
										<span class="appointdash-dash-timeline__time"><?php echo esc_html( (string) $row['time'] ); ?></span>
										<span class="appointdash-dash-timeline__dot"></span>
									</div>
									<a class="appointdash-dash-timeline__card" href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-bookings&action=view&id=' . (int) $row['booking']->id ) ); ?>">
										<span class="appointdash-dash-avatar" aria-hidden="true"><?php echo esc_html( $initials ); ?></span>
										<span class="appointdash-dash-timeline__content">
											<span class="appointdash-dash-timeline__top">
												<strong><?php echo esc_html( (string) $row['customer_name'] ); ?></strong>
												<span class="appointdash-dash-timeline__badges appointdash-badge-group">
													<?php View::partial( 'status-badge', array( 'status' => $status ) ); ?>
													<?php
													?>
												</span>
											</span>
											<span class="appointdash-dash-timeline__chips">
												<span class="appointdash-dash-chip">
													<span class="dashicons dashicons-hammer"></span>
													<?php echo esc_html( (string) $row['service_name'] ); ?>
												</span>
												<span class="appointdash-dash-chip">
													<span class="dashicons dashicons-admin-users"></span>
													<?php echo esc_html( (string) $row['staff_name'] ); ?>
												</span>
											</span>
										</span>
									</a>
								</li>
							<?php endforeach; ?>
						</ol>
					<?php endif; ?>
				</div>
			</section>

			<section class="appointdash-card appointdash-dash-panel">
				<div class="appointdash-card__header">
					<div>
						<h2><?php esc_html_e( 'Coming up', 'appointdash' ); ?></h2>
						<p class="appointdash-dash-panel__sub">
							<?php
							echo esc_html(
								sprintf(
									/* translators: %d: upcoming count */
									_n( '%d appointment in the next 2 weeks', '%d appointments in the next 2 weeks', (int) $stats['upcoming'], 'appointdash' ),
									(int) $stats['upcoming']
								)
							);
							?>
						</p>
					</div>
					<a
						class="appointdash-link"
						href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-bookings&status=on_schedule&date_from=' . rawurlencode( $today_local ) . '&date_to=' . rawurlencode( $upcoming_end_local ) ) ); ?>"
					><?php esc_html_e( 'View all', 'appointdash' ); ?></a>
				</div>
				<div class="appointdash-card__body appointdash-card__body--flush">
					<?php if ( empty( $upcoming_rows ) ) : ?>
						<div class="appointdash-dash-empty appointdash-dash-empty--sm">
							<p><?php esc_html_e( 'Nothing scheduled ahead yet.', 'appointdash' ); ?></p>
						</div>
					<?php else : ?>
						<ul class="appointdash-dash-upcoming">
							<?php foreach ( $upcoming_rows as $row ) : ?>
								<li>
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-bookings&action=view&id=' . (int) $row['booking']->id ) ); ?>">
										<span class="appointdash-dash-upcoming__when">
											<span class="appointdash-dash-upcoming__day"><?php echo esc_html( (string) $row['date'] ); ?></span>
											<span class="appointdash-dash-upcoming__clock"><?php echo esc_html( (string) $row['time'] ); ?></span>
										</span>
										<span class="appointdash-dash-upcoming__info">
											<strong><?php echo esc_html( (string) $row['customer_name'] ); ?></strong>
											<span><?php echo esc_html( (string) $row['service_name'] ); ?> · <?php echo esc_html( (string) $row['staff_name'] ); ?></span>
										</span>
										<span class="appointdash-dash-upcoming__status appointdash-badge-group">
											<?php View::partial( 'status-badge', array( 'status' => (string) $row['booking']->status ) ); ?>
											<?php
											?>
										</span>
									</a>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>
			</section>
		</div>

		<aside class="appointdash-dash-layout__side">
			<section class="appointdash-card appointdash-dash-panel">
				<div class="appointdash-card__header">
					<div>
						<h2><?php esc_html_e( 'Needs attention', 'appointdash' ); ?></h2>
						<p class="appointdash-dash-panel__sub">
							<?php
							echo $is_agent
								? esc_html__( 'Pending & reschedule requests on your bookings', 'appointdash' )
								: esc_html__( 'Approvals & reschedule requests', 'appointdash' );
							?>
						</p>
					</div>
				</div>
				<div class="appointdash-card__body appointdash-card__body--flush">
					<?php if ( empty( $attention ) ) : ?>
						<div class="appointdash-dash-empty appointdash-dash-empty--sm">
							<span class="dashicons dashicons-yes-alt"></span>
							<p><?php esc_html_e( 'Nothing waiting on you right now.', 'appointdash' ); ?></p>
						</div>
					<?php else : ?>
						<ul class="appointdash-dash-attention">
							<?php foreach ( $attention as $row ) : ?>
								<li class="appointdash-dash-attention__item appointdash-dash-attention__item--<?php echo esc_attr( (string) $row['kind'] ); ?>">
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-bookings&action=view&id=' . (int) $row['booking']->id ) ); ?>">
										<span class="appointdash-dash-attention__kind"><?php echo esc_html( (string) $row['label'] ); ?></span>
										<strong><?php echo esc_html( (string) $row['customer_name'] ); ?></strong>
										<span class="appointdash-dash-attention__meta">
											<?php echo esc_html( (string) $row['date_time'] ); ?>
											· <?php echo esc_html( (string) $row['service_name'] ); ?>
										</span>
									</a>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>
			</section>

			<section class="appointdash-card appointdash-dash-panel">
				<div class="appointdash-card__header">
					<div>
						<h2><?php esc_html_e( 'Week activity', 'appointdash' ); ?></h2>
						<p class="appointdash-dash-panel__sub"><?php echo esc_html( $week_label ); ?></p>
					</div>
				</div>
				<div class="appointdash-card__body">
					<div class="appointdash-dash-bars">
						<?php foreach ( $week_preview as $day ) : ?>
							<a
								class="appointdash-dash-bars__col<?php echo ! empty( $day['is_today'] ) ? ' is-today' : ''; ?><?php echo ! empty( $day['is_past'] ) ? ' is-past' : ''; ?>"
								href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-bookings&status=on_schedule&date_from=' . rawurlencode( $day['date'] ) . '&date_to=' . rawurlencode( $day['date'] ) ) ); ?>"
								title="<?php echo esc_attr( $day['date'] . ': ' . (string) $day['count'] ); ?>"
							>
								<span class="appointdash-dash-bars__count"><?php echo esc_html( (string) $day['count'] ); ?></span>
								<span class="appointdash-dash-bars__track">
									<span class="appointdash-dash-bars__fill" style="height: <?php echo esc_attr( (string) max( 8, (int) $day['pct'] ) ); ?>%;"></span>
								</span>
								<span class="appointdash-dash-bars__label"><?php echo esc_html( $day['label'] ); ?></span>
								<span class="appointdash-dash-bars__num"><?php echo esc_html( $day['day_num'] ); ?></span>
							</a>
						<?php endforeach; ?>
					</div>
				</div>
			</section>

			<section class="appointdash-card appointdash-dash-panel appointdash-dash-panel--quiet">
				<div class="appointdash-card__header"><h2><?php esc_html_e( 'Quick links', 'appointdash' ); ?></h2></div>
				<div class="appointdash-card__body">
					<div class="appointdash-dash-links">
						<?php if ( $can_manage ) : ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-bookings&status=pending' ) ); ?>">
								<span class="dashicons dashicons-yes"></span>
								<?php esc_html_e( 'Approve bookings', 'appointdash' ); ?>
								<em><?php echo esc_html( (string) $stats['pending'] ); ?></em>
							</a>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-bookings&view=cancelled' ) ); ?>">
								<span class="dashicons dashicons-undo"></span>
								<?php esc_html_e( 'Cancelled list', 'appointdash' ); ?>
								<em><?php echo esc_html( (string) $stats['cancelled'] ); ?></em>
							</a>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-customers' ) ); ?>">
								<span class="dashicons dashicons-id"></span>
								<?php esc_html_e( 'Customers', 'appointdash' ); ?>
							</a>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-tools' ) ); ?>">
								<span class="dashicons dashicons-database-export"></span>
								<?php esc_html_e( 'Import / export', 'appointdash' ); ?>
							</a>
						<?php else : ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-bookings' ) ); ?>">
								<span class="dashicons dashicons-media-text"></span>
								<?php esc_html_e( 'My bookings', 'appointdash' ); ?>
								<em><?php echo esc_html( (string) $stats['upcoming'] ); ?></em>
							</a>
							<?php if ( $agent_linked ) : ?>
								<a href="<?php echo esc_url( $schedule_url ); ?>">
									<span class="dashicons dashicons-clock"></span>
									<?php esc_html_e( 'My schedule', 'appointdash' ); ?>
								</a>
							<?php endif; ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-bookings&status=pending' ) ); ?>">
								<span class="dashicons dashicons-clock"></span>
								<?php esc_html_e( 'Pending with me', 'appointdash' ); ?>
								<em><?php echo esc_html( (string) $stats['pending'] ); ?></em>
							</a>
						<?php endif; ?>
					</div>
				</div>
			</section>
		</aside>
	</div>
</div>

