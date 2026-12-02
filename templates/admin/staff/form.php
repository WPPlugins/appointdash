<?php
/**
 * Staff add/edit template.
 *
 * @var string        $action
 * @var object|null   $item
 * @var object[]      $services
 * @var int[]         $assigned
 * @var object[]      $hours
 * @var object[]      $breaks
 * @var object[]      $exceptions
 * @var string        $timezone
 * @var string[]      $weekdays
 * @var object[]      $wp_users
 * @var array<int,string> $linked_wp_users Map of WP user ID => staff label already using that login
 * @var string        $notice
 * @var string[]      $errors
 * @var bool          $own_schedule_only
 * @var bool          $agent_profile_panel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View variables are extracted into this template's scope by View::render(); they are not globals. Functions and hooks here are prefixed.

use AmtekBooking\Admin\View;
use AmtekBooking\Support\DateTime as DateTimeHelper;

$is_edit           = 'edit' === $action && $item;
$own_schedule_only = ! empty( $own_schedule_only );
$agent_profile_panel = ! empty( $agent_profile_panel ) && $own_schedule_only;
$hours_by_day = array();
foreach ( $hours as $row ) {
	$hours_by_day[ (int) $row->weekday ] = $row;
}
$breaks_by_day = array();
foreach ( $breaks as $row ) {
	$breaks_by_day[ (int) $row->weekday ] = $row;
}
$photo_id  = $is_edit && ! empty( $item->photo_id ) ? (int) $item->photo_id : 0;
$photo_url = $photo_id ? wp_get_attachment_image_url( $photo_id, 'thumbnail' ) : '';
$linked_wp_users = is_array( $linked_wp_users ?? null ) ? $linked_wp_users : array();
?>
<div class="wrap appointdash-admin-wrap">
	<?php
	View::partial(
		'page-header',
		array(
			'title'      => $own_schedule_only
				? ( $agent_profile_panel
					? __( 'My Profile', 'appointdash' )
					: __( 'My Schedule', 'appointdash' ) )
				: ( $is_edit
					? sprintf(
						/* translators: %s: configured staff singular label */
						__( 'Edit %s', 'appointdash' ),
						\AmtekBooking\Support\Labels::staff_singular()
					)
					: sprintf(
						/* translators: %s: configured staff singular label */
						__( 'Add %s', 'appointdash' ),
						\AmtekBooking\Support\Labels::staff_singular()
					) ),
			'subtitle'   => $own_schedule_only
				? ( $agent_profile_panel
					? __( 'Connect Google Calendar and video meeting apps for your bookings.', 'appointdash' )
					: __( 'Update your weekly hours, breaks, and time off.', 'appointdash' ) )
				: __( 'Profile, services, weekly schedule, and time off.', 'appointdash' ),
			'back_url'   => $own_schedule_only ? '' : admin_url( 'admin.php?page=appointdash-staff' ),
			'back_label' => $own_schedule_only
				? ''
				: sprintf(
					/* translators: %s: configured staff plural label (lowercase) */
					__( 'All %s', 'appointdash' ),
					\AmtekBooking\Support\Labels::staff_plural_lower()
				),
		)
	);
	View::partial( 'notices', compact( 'notice', 'errors' ) );
	?>

	<?php if ( ! $agent_profile_panel ) : ?>
	<div class="appointdash-tabs-nav">
		<?php if ( ! $own_schedule_only ) : ?>
			<button type="button" class="appointdash-tab-btn is-active" data-tab="tab-profile"><?php esc_html_e( 'Profile Details', 'appointdash' ); ?></button>
			<button type="button" class="appointdash-tab-btn" data-tab="tab-services"><?php esc_html_e( 'Services Assigned', 'appointdash' ); ?></button>
			<button type="button" class="appointdash-tab-btn" data-tab="tab-schedule"><?php esc_html_e( 'Weekly Schedule', 'appointdash' ); ?></button>
			<?php if ( $is_edit ) : ?>
				<button type="button" class="appointdash-tab-btn" data-tab="tab-exceptions"><?php esc_html_e( 'Time Off & Blocks', 'appointdash' ); ?></button>
			<?php endif; ?>
		<?php else : ?>
			<button type="button" class="appointdash-tab-btn is-active" data-tab="tab-schedule"><?php esc_html_e( 'Weekly Schedule', 'appointdash' ); ?></button>
			<?php if ( $is_edit ) : ?>
				<button type="button" class="appointdash-tab-btn" data-tab="tab-exceptions"><?php esc_html_e( 'Time Off & Blocks', 'appointdash' ); ?></button>
			<?php endif; ?>
		<?php endif; ?>
	</div>
	<?php endif; ?>

	<div class="appointdash-layout">
		<div class="appointdash-layout__main">
			<?php if ( $agent_profile_panel && $is_edit ) : ?>
				<?php
				if ( ! empty( $appointdash_staff_aux_forms ) ) {
					$appointdash_staff_aux_allowed = array(
						'form'  => array(
							'id'     => true,
							'method' => true,
							'action' => true,
							'hidden' => true,
						),
						'input' => array(
							'type'  => true,
							'name'  => true,
							'value' => true,
							'id'    => true,
						),
					);
					echo wp_kses( $appointdash_staff_aux_forms, $appointdash_staff_aux_allowed );
				}
				?>
			<?php else : ?>
			<form method="post" class="appointdash-form" id="appointdash-staff-form">
				<?php wp_nonce_field( 'appointdash_staff_save', 'appointdash_staff_nonce' ); ?>
				<input type="hidden" name="appointdash_staff_save" value="1" />
				<input type="hidden" name="staff_id" value="<?php echo esc_attr( $is_edit ? (string) $item->id : '0' ); ?>" />
				<?php if ( ! $own_schedule_only ) : ?>
				<!-- Tab 1: Profile & Info -->
				<div class="appointdash-tab-panel is-active" id="tab-profile">
					<div class="appointdash-card">
						<div class="appointdash-card__header"><h2><?php esc_html_e( 'Profile', 'appointdash' ); ?></h2></div>
						<div class="appointdash-card__body">
							<div class="appointdash-profile-row">
								<div class="appointdash-photo-picker" id="appointdash-photo-picker">
									<div class="appointdash-photo-picker__preview" id="appointdash-photo-preview">
										<?php if ( $photo_url ) : ?>
											<img src="<?php echo esc_url( $photo_url ); ?>" alt="" />
										<?php else : ?>
											<span class="dashicons dashicons-admin-users"></span>
										<?php endif; ?>
									</div>
									<input type="hidden" name="photo_id" id="photo_id" value="<?php echo esc_attr( (string) $photo_id ); ?>" />
									<button type="button" class="button" id="appointdash-photo-select"><?php esc_html_e( 'Choose photo', 'appointdash' ); ?></button>
									<button type="button" class="button-link appointdash-photo-remove<?php echo $photo_id ? '' : ' hidden'; ?>" id="appointdash-photo-remove"><?php esc_html_e( 'Remove', 'appointdash' ); ?></button>
								</div>

								<div class="appointdash-profile-fields">
									<div class="appointdash-field">
										<label for="display_name"><?php esc_html_e( 'Display name', 'appointdash' ); ?> <span class="appointdash-required">*</span></label>
										<input name="display_name" id="display_name" type="text" class="appointdash-input appointdash-input--lg" value="<?php echo esc_attr( $is_edit ? (string) $item->display_name : '' ); ?>" required />
									</div>
									<div class="appointdash-field-row">
										<div class="appointdash-field">
											<label for="email"><?php esc_html_e( 'Email', 'appointdash' ); ?></label>
											<input name="email" id="email" type="email" class="appointdash-input" value="<?php echo esc_attr( $is_edit ? (string) $item->email : '' ); ?>" placeholder="email@example.com" />
										</div>
										<div class="appointdash-field">
											<label for="phone"><?php esc_html_e( 'Phone', 'appointdash' ); ?></label>
											<input name="phone" id="phone" type="tel" class="appointdash-input" value="<?php echo esc_attr( $is_edit ? (string) $item->phone : '' ); ?>" placeholder="+1 555 000 0000" />
										</div>
									</div>
								</div>
							</div>

							<div class="appointdash-field">
								<label for="bio"><?php esc_html_e( 'Bio', 'appointdash' ); ?></label>
								<textarea name="bio" id="bio" class="appointdash-textarea" rows="3" placeholder="<?php esc_attr_e( 'Short public bio shown to customers…', 'appointdash' ); ?>"><?php echo esc_textarea( $is_edit ? (string) $item->bio : '' ); ?></textarea>
							</div>

							<div class="appointdash-field">
								<label for="wp_user_id"><?php esc_html_e( 'Linked WordPress account', 'appointdash' ); ?></label>
								<select name="wp_user_id" id="wp_user_id" class="appointdash-select">
									<option value="0"><?php esc_html_e( 'No login account', 'appointdash' ); ?></option>
									<?php foreach ( $wp_users as $user ) : ?>
										<?php
										$user_id       = (int) $user->ID;
										$linked_label  = $linked_wp_users[ $user_id ] ?? '';
										$is_taken      = '' !== $linked_label;
										$option_label  = $user->display_name . ' — ' . $user->user_email;
										if ( $is_taken ) {
											$option_label .= ' — ' . sprintf(
												/* translators: %s: staff name (#id) */
												__( 'already linked to %s', 'appointdash' ),
												$linked_label
											);
										}
										?>
										<option
											value="<?php echo esc_attr( (string) $user_id ); ?>"
											<?php selected( $is_edit && (int) $item->wp_user_id === $user_id ); ?>
											<?php disabled( $is_taken ); ?>
										>
											<?php echo esc_html( $option_label ); ?>
										</option>
									<?php endforeach; ?>
								</select>
								<p class="appointdash-help"><?php esc_html_e( 'Each WordPress login can be linked to only one staff profile. Accounts already linked elsewhere are disabled in this list.', 'appointdash' ); ?></p>
							</div>
						</div>
					</div>

					<?php if ( $is_edit ) : ?>
						<?php
						?>
					<?php endif; ?>
				</div>

				<!-- Tab 2: Assigned Services -->
				<div class="appointdash-tab-panel" id="tab-services">
					<div class="appointdash-card">
						<div class="appointdash-card__header"><h2><?php esc_html_e( 'Assigned Services', 'appointdash' ); ?></h2></div>
						<div class="appointdash-card__body">
							<?php if ( empty( $services ) ) : ?>
								<p class="appointdash-empty-hint"><?php esc_html_e( 'No services created yet.', 'appointdash' ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-services&action=add' ) ); ?>"><?php esc_html_e( 'Create service', 'appointdash' ); ?></a></p>
							<?php else : ?>
								<p class="appointdash-help" style="margin-bottom: 16px;"><?php esc_html_e( 'Check the services this staff member is certified to perform:', 'appointdash' ); ?></p>
								<div class="appointdash-checklist">
									<?php foreach ( $services as $service ) : ?>
										<label class="appointdash-check-item">
											<input type="checkbox" name="service_ids[]" value="<?php echo esc_attr( (string) $service->id ); ?>" <?php checked( in_array( (int) $service->id, $assigned, true ) ); ?> />
											<span><?php echo esc_html( $service->name ); ?></span>
										</label>
									<?php endforeach; ?>
								</div>
							<?php endif; ?>
						</div>
					</div>
				</div>
				<?php endif; ?>

				<!-- Tab 3: Weekly Schedule -->
				<div class="appointdash-tab-panel<?php echo $own_schedule_only ? ' is-active' : ''; ?>" id="tab-schedule">
					<div class="appointdash-card">
						<div class="appointdash-card__header">
							<h2><?php esc_html_e( 'Weekly schedule', 'appointdash' ); ?></h2>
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
						<!-- Schedule Presets toolbar -->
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
										<th><?php esc_html_e( 'Working', 'appointdash' ); ?></th>
										<th><?php esc_html_e( 'Hours', 'appointdash' ); ?></th>
										<th><?php esc_html_e( 'Break', 'appointdash' ); ?></th>
										<th><?php esc_html_e( 'Break time', 'appointdash' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $weekdays as $day_num => $day_label ) : ?>
										<?php
										$hour_row     = $hours_by_day[ $day_num ] ?? null;
										$break_row    = $breaks_by_day[ $day_num ] ?? null;
										$hour_active  = $hour_row ? (int) $hour_row->is_active : 0;
										$hour_start   = $hour_row ? substr( (string) $hour_row->start_time, 0, 5 ) : '09:00';
										$hour_end     = $hour_row ? substr( (string) $hour_row->end_time, 0, 5 ) : '17:00';
										$break_active = $break_row ? (int) $break_row->is_active : 0;
										$break_start  = $break_row ? substr( (string) $break_row->start_time, 0, 5 ) : '12:00';
										$break_end    = $break_row ? substr( (string) $break_row->end_time, 0, 5 ) : '13:00';
										$row_class    = $hour_active ? '' : ' appointdash-schedule-row--off';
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
											<td>
												<label class="appointdash-toggle">
													<input type="checkbox" class="appointdash-break-toggle" name="breaks[<?php echo esc_attr( (string) $day_num ); ?>][active]" value="1" <?php checked( $break_active ); ?> <?php disabled( ! $hour_active ); ?> />
													<span class="appointdash-toggle__track"></span>
												</label>
											</td>
											<td class="appointdash-schedule-times">
												<input type="time" name="breaks[<?php echo esc_attr( (string) $day_num ); ?>][start]" value="<?php echo esc_attr( $break_start ); ?>" <?php disabled( ! $break_active || ! $hour_active ); ?> />
												<span>–</span>
												<input type="time" name="breaks[<?php echo esc_attr( (string) $day_num ); ?>][end]" value="<?php echo esc_attr( $break_end ); ?>" <?php disabled( ! $break_active || ! $hour_active ); ?> />
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					</div>
				</div>
			</form>
			<?php
			if ( ! empty( $appointdash_staff_aux_forms ) ) {
				$appointdash_staff_aux_allowed = array(
					'form'  => array(
						'id'     => true,
						'method' => true,
						'action' => true,
						'hidden' => true,
					),
					'input' => array(
						'type'  => true,
						'name'  => true,
						'value' => true,
						'id'    => true,
					),
				);
				echo wp_kses( $appointdash_staff_aux_forms, $appointdash_staff_aux_allowed );
			}
			?>

			<!-- Tab 4: Time Off & Blocks (separate forms — cannot nest inside staff form) -->
			<?php if ( $is_edit ) : ?>
				<div class="appointdash-tab-panel" id="tab-exceptions">
					<div class="appointdash-card" style="margin-bottom: 24px;">
						<div class="appointdash-card__header"><h2><?php esc_html_e( 'Existing Time Off & Blocks', 'appointdash' ); ?></h2></div>
						<div class="appointdash-card__body">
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
												<?php wp_nonce_field( 'appointdash_staff_save', 'appointdash_staff_nonce' ); ?>
												<input type="hidden" name="appointdash_exception_delete" value="1" />
												<input type="hidden" name="staff_id" value="<?php echo esc_attr( (string) $item->id ); ?>" />
												<input type="hidden" name="exception_id" value="<?php echo esc_attr( (string) $exception->id ); ?>" />
												<button type="submit" class="button-link appointdash-action--danger"><?php esc_html_e( 'Remove', 'appointdash' ); ?></button>
											</form>
										</div>
									<?php endforeach; ?>
								</div>
							<?php else : ?>
								<p class="appointdash-empty-hint" style="margin: 0;"><?php esc_html_e( 'No holidays or blocked slots registered.', 'appointdash' ); ?></p>
							<?php endif; ?>
						</div>
					</div>

					<div class="appointdash-card">
						<div class="appointdash-card__header"><h2><?php esc_html_e( 'Add Exception', 'appointdash' ); ?></h2></div>
						<div class="appointdash-card__body">
							<form method="post" class="appointdash-exception-form" id="appointdash-exception-form" data-label-start="<?php esc_attr_e( 'Start date', 'appointdash' ); ?>" data-label-date="<?php esc_attr_e( 'Date', 'appointdash' ); ?>">
								<?php wp_nonce_field( 'appointdash_staff_save', 'appointdash_staff_nonce' ); ?>
								<input type="hidden" name="appointdash_exception_save" value="1" />
								<input type="hidden" name="staff_id" value="<?php echo esc_attr( (string) $item->id ); ?>" />

								<div class="appointdash-field">
									<label for="exception_type"><?php esc_html_e( 'Exception Type', 'appointdash' ); ?></label>
									<select name="exception_type" id="exception_type" class="appointdash-select">
										<option value="day_off"><?php esc_html_e( 'Full day off / vacation', 'appointdash' ); ?></option>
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
									<p class="appointdash-help"><?php esc_html_e( 'Leave empty for a single day, or pick a later date for multi-day vacation.', 'appointdash' ); ?></p>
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
									<input type="text" name="exception_reason" id="exception_reason" class="appointdash-input" placeholder="<?php esc_attr_e( 'e.g. Doctor appointment, public holiday', 'appointdash' ); ?>" />
								</div>

								<button type="submit" class="button appointdash-btn-primary" style="margin-top: 10px;"><?php esc_html_e( 'Add Exception', 'appointdash' ); ?></button>
							</form>
						</div>
					</div>
				</div>
			<?php endif; ?>
			<?php endif; /* ! agent_profile_panel */ ?>
		</div>

		<?php if ( ! $agent_profile_panel ) : ?>
		<!-- Sidebar -->
		<div class="appointdash-layout__side">
			<div class="appointdash-card">
				<div class="appointdash-card__header"><h2><?php echo $own_schedule_only ? esc_html__( 'Save', 'appointdash' ) : esc_html__( 'Publish', 'appointdash' ); ?></h2></div>
				<div class="appointdash-card__body">
					<?php if ( ! $own_schedule_only ) : ?>
						<div class="appointdash-field">
							<label for="status"><?php esc_html_e( 'Status', 'appointdash' ); ?></label>
							<select name="status" id="status" class="appointdash-select" form="appointdash-staff-form">
								<option value="active" <?php selected( ! $is_edit || 'active' === $item->status ); ?>><?php esc_html_e( 'Active', 'appointdash' ); ?></option>
								<option value="inactive" <?php selected( $is_edit && 'inactive' === $item->status ); ?>><?php esc_html_e( 'Inactive', 'appointdash' ); ?></option>
							</select>
							<p class="appointdash-help"><?php esc_html_e( 'Inactive staff are omitted from booking.', 'appointdash' ); ?></p>
						</div>
						<div class="appointdash-field">
							<label for="sort_order"><?php esc_html_e( 'Sort order', 'appointdash' ); ?></label>
							<input name="sort_order" id="sort_order" type="number" min="0" class="appointdash-input appointdash-input--sm" form="appointdash-staff-form" value="<?php echo esc_attr( $is_edit ? (string) $item->sort_order : '0' ); ?>" />
							<p class="appointdash-help"><?php esc_html_e( 'Low sort order staff display first.', 'appointdash' ); ?></p>
						</div>
						<button type="submit" class="button button-primary appointdash-btn-primary appointdash-btn-block" form="appointdash-staff-form"><?php
						echo $is_edit
							? esc_html( sprintf(
								/* translators: %s: configured staff singular label */
								__( 'Update %s', 'appointdash' ),
								\AmtekBooking\Support\Labels::staff_singular()
							) )
							: esc_html( sprintf(
								/* translators: %s: configured staff singular label */
								__( 'Create %s', 'appointdash' ),
								\AmtekBooking\Support\Labels::staff_singular()
							) );
						?></button>
					<?php else : ?>
						<p class="appointdash-help" style="margin-top:0;"><?php echo esc_html( $is_edit ? (string) $item->display_name : '' ); ?></p>
						<p class="appointdash-help"><?php esc_html_e( 'You can update weekly hours and breaks. Profile and services are managed by an admin.', 'appointdash' ); ?></p>
						<button type="submit" class="button button-primary appointdash-btn-primary appointdash-btn-block" form="appointdash-staff-form"><?php esc_html_e( 'Save schedule', 'appointdash' ); ?></button>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php endif; ?>
	</div>
</div>
