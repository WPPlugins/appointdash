<?php
/**
 * Location add/edit template.
 *
 * @var string        $action
 * @var object|null   $item
 * @var object[]      $staff
 * @var object[]      $services
 * @var int[]         $assigned_staff
 * @var int[]         $assigned_services
 * @var object[]      $hours
 * @var object[]      $exceptions
 * @var string        $timezone
 * @var string[]      $weekdays
 * @var string[]      $timezones
 * @var string        $notice
 * @var string[]      $errors
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View variables are extracted into this template's scope by View::render(); they are not globals. Functions and hooks here are prefixed.

use AmtekBooking\Admin\View;
use AmtekBooking\Support\DateTime as DateTimeHelper;

$exceptions = $exceptions ?? array();

$is_edit = 'edit' === $action && $item;
$hours_by_day = array();
foreach ( $hours as $row ) {
	$hours_by_day[ (int) $row->weekday ] = $row;
}
$slug_value = $is_edit ? (string) $item->slug : '';
?>
<div class="wrap appointdash-admin-wrap">
	<?php
	View::partial(
		'page-header',
		array(
			'title'      => $is_edit ? __( 'Edit Location', 'appointdash' ) : __( 'Add Location', 'appointdash' ),
			'subtitle'   => __( 'Address, hours, staff/services, and location holidays.', 'appointdash' ),
			'back_url'   => admin_url( 'admin.php?page=appointdash-locations' ),
			'back_label' => __( 'All locations', 'appointdash' ),
		)
	);
	View::partial( 'notices', compact( 'notice', 'errors' ) );
	?>

	<div class="appointdash-tabs-nav">
		<button type="button" class="appointdash-tab-btn is-active" data-tab="tab-details"><?php esc_html_e( 'Details', 'appointdash' ); ?></button>
		<button type="button" class="appointdash-tab-btn" data-tab="tab-assignments"><?php esc_html_e( 'Staff & Services', 'appointdash' ); ?></button>
		<button type="button" class="appointdash-tab-btn" data-tab="tab-schedule"><?php esc_html_e( 'Hours of Operation', 'appointdash' ); ?></button>
		<?php if ( $is_edit ) : ?>
			<button type="button" class="appointdash-tab-btn" data-tab="tab-exceptions"><?php esc_html_e( 'Holidays & Blocks', 'appointdash' ); ?></button>
		<?php endif; ?>
	</div>

	<div class="appointdash-layout">
		<div class="appointdash-layout__main">
			<form method="post" class="appointdash-form" id="appointdash-location-form">
				<?php wp_nonce_field( 'appointdash_location_save', 'appointdash_location_nonce' ); ?>
				<input type="hidden" name="appointdash_location_save" value="1" />
				<input type="hidden" name="location_id" value="<?php echo esc_attr( $is_edit ? (string) $item->id : '0' ); ?>" />
				<input type="hidden" name="slug" id="slug" value="<?php echo esc_attr( $slug_value ); ?>" />

				<div class="appointdash-tab-panel is-active" id="tab-details">
					<div class="appointdash-card">
						<div class="appointdash-card__header"><h2><?php esc_html_e( 'Location details', 'appointdash' ); ?></h2></div>
						<div class="appointdash-card__body">
							<div class="appointdash-field">
								<label for="name"><?php esc_html_e( 'Location name', 'appointdash' ); ?> <span class="appointdash-required">*</span></label>
								<input name="name" id="name" type="text" class="appointdash-input appointdash-input--lg" value="<?php echo esc_attr( $is_edit ? (string) $item->name : '' ); ?>" required />
								<p class="appointdash-help"><?php esc_html_e( 'Slug is generated automatically from the name.', 'appointdash' ); ?> <code class="appointdash-slug-preview" id="appointdash-slug-preview"><?php echo esc_html( $slug_value ?: 'location-name' ); ?></code></p>
							</div>

							<?php
							View::partial(
								'address-fields',
								array(
									'item' => $is_edit ? $item : null,
								)
							);
							?>

							<div class="appointdash-field">
								<label for="timezone"><?php esc_html_e( 'Timezone', 'appointdash' ); ?></label>
								<?php
								View::partial(
									'timezone-select',
									array(
										'name'      => 'timezone',
										'id'        => 'timezone',
										'selected'  => $timezone,
										'timezones' => $timezones,
										'required'  => true,
									)
								);
								?>
								<p class="appointdash-help"><?php esc_html_e( 'Used for this location\'s hours of operation and slot display.', 'appointdash' ); ?></p>
							</div>
						</div>
					</div>
				</div>

				<div class="appointdash-tab-panel" id="tab-assignments">
					<div class="appointdash-card" style="margin-bottom: 24px;">
						<div class="appointdash-card__header"><h2><?php esc_html_e( 'Staff at this location', 'appointdash' ); ?></h2></div>
						<div class="appointdash-card__body">
							<?php if ( empty( $staff ) ) : ?>
								<p class="appointdash-empty-hint"><?php esc_html_e( 'No staff members yet.', 'appointdash' ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-staff&action=add' ) ); ?>"><?php esc_html_e( 'Add staff', 'appointdash' ); ?></a></p>
							<?php else : ?>
								<div class="appointdash-checklist">
									<?php foreach ( $staff as $member ) : ?>
										<label class="appointdash-check-item">
											<input type="checkbox" name="staff_ids[]" value="<?php echo esc_attr( (string) $member->id ); ?>" <?php checked( in_array( (int) $member->id, $assigned_staff, true ) ); ?> />
											<span><?php echo esc_html( $member->display_name ); ?></span>
										</label>
									<?php endforeach; ?>
								</div>
							<?php endif; ?>
						</div>
					</div>

					<div class="appointdash-card">
						<div class="appointdash-card__header"><h2><?php esc_html_e( 'Services at this location', 'appointdash' ); ?></h2></div>
						<div class="appointdash-card__body">
							<?php if ( empty( $services ) ) : ?>
								<p class="appointdash-empty-hint"><?php esc_html_e( 'No services yet.', 'appointdash' ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-services&action=add' ) ); ?>"><?php esc_html_e( 'Add service', 'appointdash' ); ?></a></p>
							<?php else : ?>
								<div class="appointdash-checklist">
									<?php foreach ( $services as $service ) : ?>
										<label class="appointdash-check-item">
											<input type="checkbox" name="service_ids[]" value="<?php echo esc_attr( (string) $service->id ); ?>" <?php checked( in_array( (int) $service->id, $assigned_services, true ) ); ?> />
											<span><?php echo esc_html( $service->name ); ?></span>
										</label>
									<?php endforeach; ?>
								</div>
							<?php endif; ?>
						</div>
					</div>
				</div>

				<div class="appointdash-tab-panel" id="tab-schedule">
					<div class="appointdash-card">
						<div class="appointdash-card__header">
							<h2><?php esc_html_e( 'Hours of operation', 'appointdash' ); ?></h2>
							<span class="appointdash-card__hint"><?php
							echo esc_html(
								sprintf(
									/* translators: %s: timezone name */
									__( 'Timezone: %s', 'appointdash' ),
									$timezone
								)
							);
							?></span>
						</div>
						<div class="appointdash-schedule-presets">
							<span class="appointdash-schedule-presets-label"><?php esc_html_e( 'Presets:', 'appointdash' ); ?></span>
							<button type="button" class="appointdash-preset-btn" id="appointdash-preset-mon-fri"><?php esc_html_e( 'Standard Mon-Fri (9-5)', 'appointdash' ); ?></button>
							<button type="button" class="appointdash-preset-btn" id="appointdash-preset-weekend"><?php esc_html_e( 'Weekend Only (9-5)', 'appointdash' ); ?></button>
							<button type="button" class="appointdash-preset-btn" id="appointdash-preset-copy-mon"><?php esc_html_e( 'Copy Monday to Weekdays', 'appointdash' ); ?></button>
							<button type="button" class="appointdash-preset-btn" id="appointdash-preset-clear"><?php esc_html_e( 'Clear All', 'appointdash' ); ?></button>
						</div>
						<div class="appointdash-card__body appointdash-card__body--flush">
							<table class="appointdash-schedule-grid">
								<thead>
									<tr>
										<th><?php esc_html_e( 'Day', 'appointdash' ); ?></th>
										<th><?php esc_html_e( 'Open', 'appointdash' ); ?></th>
										<th><?php esc_html_e( 'Hours', 'appointdash' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $weekdays as $day_num => $day_label ) : ?>
										<?php
										$hour_row    = $hours_by_day[ $day_num ] ?? null;
										$hour_active = $hour_row ? (int) $hour_row->is_active : 0;
										$hour_start  = $hour_row ? substr( (string) $hour_row->start_time, 0, 5 ) : '09:00';
										$hour_end    = $hour_row ? substr( (string) $hour_row->end_time, 0, 5 ) : '17:00';
										$row_class   = $hour_active ? '' : ' appointdash-schedule-row--off';
										?>
										<tr class="appointdash-schedule-row<?php echo esc_attr( $row_class ); ?>" data-day="<?php echo esc_attr( (string) $day_num ); ?>">
											<td class="appointdash-schedule-day"><?php echo esc_html( $day_label ); ?></td>
											<td>
												<label class="appointdash-toggle">
													<input type="checkbox" class="appointdash-day-toggle" name="working_hours[<?php echo esc_attr( (string) $day_num ); ?>][active]" value="1" <?php checked( $hour_active ); ?> />
													<span class="appointdash-toggle__track"></span>
												</label>
											</td>
											<td class="appointdash-schedule-times">
												<input type="time" name="working_hours[<?php echo esc_attr( (string) $day_num ); ?>][start]" value="<?php echo esc_attr( $hour_start ); ?>" <?php disabled( ! $hour_active ); ?> />
												<span>–</span>
												<input type="time" name="working_hours[<?php echo esc_attr( (string) $day_num ); ?>][end]" value="<?php echo esc_attr( $hour_end ); ?>" <?php disabled( ! $hour_active ); ?> />
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					</div>
				</div>
			</form>

			<?php if ( $is_edit ) : ?>
				<div class="appointdash-tab-panel" id="tab-exceptions">
					<div class="appointdash-card" style="margin-bottom: 24px;">
						<div class="appointdash-card__header"><h2><?php esc_html_e( 'Existing Holidays & Blocks', 'appointdash' ); ?></h2></div>
						<div class="appointdash-card__body">
							<p class="appointdash-help" style="margin-top: 0;"><?php esc_html_e( 'These apply only to this location. Other locations stay bookable. Company holidays from Settings still apply on top.', 'appointdash' ); ?></p>
							<?php if ( ! empty( $exceptions ) ) : ?>
								<div class="appointdash-exception-list">
									<?php foreach ( $exceptions as $exception ) : ?>
										<div class="appointdash-exception-item">
											<div>
												<strong><?php echo esc_html( str_replace( '_', ' ', (string) $exception->exception_type ) ); ?></strong>
												<?php if ( 'day_off' === $exception->exception_type ) : ?>
													<span class="appointdash-meta"><?php echo esc_html( DateTimeHelper::utc_range_to_local_dates( (string) $exception->starts_at_utc, (string) $exception->ends_at_utc, $timezone ) ); ?></span>
												<?php else : ?>
													<span class="appointdash-meta"><?php echo esc_html( (string) $exception->local_date ); ?></span>
												<?php endif; ?>
												<?php if ( 'blocked' === $exception->exception_type ) : ?>
													<span class="appointdash-meta"><?php echo esc_html( DateTimeHelper::utc_range_to_local_times( (string) $exception->starts_at_utc, (string) $exception->ends_at_utc, $timezone ) ); ?></span>
												<?php endif; ?>
												<?php if ( $exception->reason ) : ?>
													<span class="appointdash-meta">— <?php echo esc_html( (string) $exception->reason ); ?></span>
												<?php endif; ?>
											</div>
											<form method="post" style="display:inline;">
												<?php wp_nonce_field( 'appointdash_location_save', 'appointdash_location_nonce' ); ?>
												<input type="hidden" name="appointdash_exception_delete" value="1" />
												<input type="hidden" name="location_id" value="<?php echo esc_attr( (string) $item->id ); ?>" />
												<input type="hidden" name="exception_id" value="<?php echo esc_attr( (string) $exception->id ); ?>" />
												<button type="submit" class="button-link appointdash-action--danger"><?php esc_html_e( 'Remove', 'appointdash' ); ?></button>
											</form>
										</div>
									<?php endforeach; ?>
								</div>
							<?php else : ?>
								<p class="appointdash-empty-hint" style="margin: 0;"><?php esc_html_e( 'No location holidays or blocked slots registered.', 'appointdash' ); ?></p>
							<?php endif; ?>
						</div>
					</div>

					<div class="appointdash-card">
						<div class="appointdash-card__header"><h2><?php esc_html_e( 'Add Holiday / Block', 'appointdash' ); ?></h2></div>
						<div class="appointdash-card__body">
							<form method="post" class="appointdash-exception-form" id="appointdash-exception-form" data-label-start="<?php esc_attr_e( 'Start date', 'appointdash' ); ?>" data-label-date="<?php esc_attr_e( 'Date', 'appointdash' ); ?>">
								<?php wp_nonce_field( 'appointdash_location_save', 'appointdash_location_nonce' ); ?>
								<input type="hidden" name="appointdash_exception_save" value="1" />
								<input type="hidden" name="location_id" value="<?php echo esc_attr( (string) $item->id ); ?>" />

								<div class="appointdash-field">
									<label for="exception_type"><?php esc_html_e( 'Exception Type', 'appointdash' ); ?></label>
									<select name="exception_type" id="exception_type" class="appointdash-select">
										<option value="day_off"><?php esc_html_e( 'Full day off / holiday', 'appointdash' ); ?></option>
										<option value="blocked"><?php esc_html_e( 'Blocked time slot', 'appointdash' ); ?></option>
									</select>
								</div>

								<div class="appointdash-field appointdash-exception-start-date">
									<label for="exception_date" id="exception_date_label"><?php esc_html_e( 'Start date', 'appointdash' ); ?></label>
									<input type="date" name="exception_date" id="exception_date" class="appointdash-input" required />
									<div class="appointdash-date-presets" style="margin-top: 8px;">
										<button type="button" class="appointdash-date-preset" data-value="today"><?php esc_html_e( 'Today', 'appointdash' ); ?></button>
										<button type="button" class="appointdash-date-preset" data-value="tomorrow"><?php esc_html_e( 'Tomorrow', 'appointdash' ); ?></button>
										<button type="button" class="appointdash-date-preset" data-value="next-monday"><?php esc_html_e( 'Next Mon', 'appointdash' ); ?></button>
										<button type="button" class="appointdash-date-preset" data-value="next-friday"><?php esc_html_e( 'Next Fri', 'appointdash' ); ?></button>
									</div>
								</div>

								<div class="appointdash-field appointdash-exception-end-date">
									<label for="exception_end_date"><?php esc_html_e( 'End date', 'appointdash' ); ?></label>
									<input type="date" name="exception_end_date" id="exception_end_date" class="appointdash-input" />
									<p class="appointdash-help"><?php esc_html_e( 'Leave empty for a single day, or pick a later date for a multi-day closure.', 'appointdash' ); ?></p>
								</div>

								<div class="appointdash-field appointdash-exception-times">
									<label><?php esc_html_e( 'Time range', 'appointdash' ); ?></label>
									<div class="appointdash-schedule-times">
										<input type="time" name="exception_start_time" value="09:00" />
										<span>–</span>
										<input type="time" name="exception_end_time" value="17:00" />
									</div>
								</div>

								<div class="appointdash-field">
									<label for="exception_reason"><?php esc_html_e( 'Note / Reason', 'appointdash' ); ?></label>
									<input type="text" name="exception_reason" id="exception_reason" class="appointdash-input" placeholder="<?php esc_attr_e( 'e.g. Renovation, local holiday', 'appointdash' ); ?>" />
								</div>

								<button type="submit" class="button appointdash-btn-primary" style="margin-top: 10px;"><?php esc_html_e( 'Add Exception', 'appointdash' ); ?></button>
							</form>
						</div>
					</div>
				</div>
			<?php endif; ?>
		</div>

		<div class="appointdash-layout__side">
			<div class="appointdash-card">
				<div class="appointdash-card__header"><h2><?php esc_html_e( 'Publish', 'appointdash' ); ?></h2></div>
				<div class="appointdash-card__body">
					<div class="appointdash-field">
						<label for="status"><?php esc_html_e( 'Status', 'appointdash' ); ?></label>
						<select name="status" id="status" class="appointdash-select" form="appointdash-location-form">
							<option value="active" <?php selected( ! $is_edit || 'active' === $item->status ); ?>><?php esc_html_e( 'Active', 'appointdash' ); ?></option>
							<option value="inactive" <?php selected( $is_edit && 'inactive' === $item->status ); ?>><?php esc_html_e( 'Inactive', 'appointdash' ); ?></option>
						</select>
						<p class="appointdash-help"><?php esc_html_e( 'Inactive locations are hidden from booking.', 'appointdash' ); ?></p>
					</div>
					<div class="appointdash-field">
						<label for="sort_order"><?php esc_html_e( 'Sort order', 'appointdash' ); ?></label>
						<input name="sort_order" id="sort_order" type="number" min="0" class="appointdash-input appointdash-input--sm" form="appointdash-location-form" value="<?php echo esc_attr( $is_edit ? (string) $item->sort_order : '0' ); ?>" />
					</div>
					<button type="submit" class="button button-primary appointdash-btn-primary appointdash-btn-block" form="appointdash-location-form"><?php echo $is_edit ? esc_html__( 'Update Location', 'appointdash' ) : esc_html__( 'Create Location', 'appointdash' ); ?></button>
				</div>
			</div>
		</div>
	</div>
</div>
