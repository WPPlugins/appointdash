<?php
/**
 * Service add/edit template.
 *
 * @var string              $action
 * @var object|null         $item
 * @var object[]            $staff
 * @var int[]               $assigned
 * @var array<string,string> $currencies
 * @var object[]            $exceptions
 * @var object[]            $schedule
 * @var array<int,string>   $weekdays
 * @var string              $timezone
 * @var string              $notice
 * @var string[]            $errors
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$duration_options_installed = $duration_options_installed ?? false;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View variables are extracted into this template's scope by View::render(); they are not globals. Functions and hooks here are prefixed.

use AmtekBooking\Admin\View;
use AmtekBooking\Support\DateTime as DateTimeHelper;

$schedule           = $schedule ?? array();
$durations          = array_values( (array) ( $durations ?? array() ) );
$weekdays           = $weekdays ?? array();

// Rows exist only for days the service is offered, so any row at all means the
// service is restricted to set times. A zero-length row (start == end) is a single
// advertised start rather than an opening, which is how a timetable is stored.
$schedule_by_day  = array();
$schedule_times   = array();
$schedule_is_list = false;
foreach ( $schedule as $schedule_row ) {
	$weekday = (int) $schedule_row->weekday;
	$row_start = substr( (string) $schedule_row->start_time, 0, 5 );

	if ( $row_start === substr( (string) $schedule_row->end_time, 0, 5 ) ) {
		$schedule_is_list          = true;
		$schedule_times[ $weekday ] = $schedule_times[ $weekday ] ?? array();
		$schedule_times[ $weekday ][] = $row_start;
		continue;
	}

	$schedule_by_day[ $weekday ] = $schedule_row;
}
$schedule_limited = ! empty( $schedule_by_day ) || ! empty( $schedule_times );
$schedule_mode    = $schedule_is_list ? 'times' : 'window';
$is_edit            = 'edit' === $action && $item;
$slug_value    = $is_edit ? (string) $item->slug : '';
$currency      = $is_edit ? (string) $item->price_currency : 'USD';
$duration      = $is_edit ? (int) $item->duration_minutes : 30;
$buffer_before = $is_edit ? (int) $item->buffer_before_minutes : 0;
$buffer_after  = $is_edit ? (int) $item->buffer_after_minutes : 0;
$interval      = $is_edit ? (int) $item->slot_interval_minutes : 30;
$exceptions    = $exceptions ?? array();
$timezone      = $timezone ?? 'UTC';
$photo_id      = $is_edit && ! empty( $item->photo_id ) ? (int) $item->photo_id : 0;
$photo_url     = $photo_id ? wp_get_attachment_image_url( $photo_id, 'thumbnail' ) : '';
?>
<div class="wrap appointdash-admin-wrap">
	<?php
	View::partial(
		'page-header',
		array(
			'title'      => $is_edit ? __( 'Edit Service', 'appointdash' ) : __( 'Add Service', 'appointdash' ),
			'subtitle'   => __( 'Configure duration, pricing, staff assignments, and closures.', 'appointdash' ),
			'back_url'   => admin_url( 'admin.php?page=appointdash-services' ),
			'back_label' => __( 'All services', 'appointdash' ),
		)
	);
	View::partial( 'notices', compact( 'notice', 'errors' ) );
	?>

	<div class="appointdash-tabs-nav">
		<button type="button" class="appointdash-tab-btn is-active" data-tab="tab-details"><?php esc_html_e( 'Details & Pricing', 'appointdash' ); ?></button>
		<button type="button" class="appointdash-tab-btn" data-tab="tab-timing"><?php esc_html_e( 'Timing Rules', 'appointdash' ); ?></button>
		<button type="button" class="appointdash-tab-btn" data-tab="tab-group"><?php esc_html_e( 'Group Bookings', 'appointdash' ); ?></button>
		<button type="button" class="appointdash-tab-btn" data-tab="tab-staff"><?php esc_html_e( 'Assigned Staff', 'appointdash' ); ?></button>
		<?php if ( $is_edit ) : ?>
			<button type="button" class="appointdash-tab-btn" data-tab="tab-closures"><?php esc_html_e( 'Closures', 'appointdash' ); ?></button>
		<?php endif; ?>
	</div>

	<div class="appointdash-layout">
		<div class="appointdash-layout__main">
			<form method="post" class="appointdash-form" id="appointdash-service-form">
				<?php wp_nonce_field( 'appointdash_service_save', 'appointdash_service_nonce' ); ?>
				<input type="hidden" name="appointdash_service_save" value="1" />
				<input type="hidden" name="service_id" value="<?php echo esc_attr( $is_edit ? (string) $item->id : '0' ); ?>" />
				<input type="hidden" name="slug" id="slug" value="<?php echo esc_attr( $slug_value ); ?>" />

				<!-- Tab 1: Details & Pricing -->
				<div class="appointdash-tab-panel is-active" id="tab-details">
					<div class="appointdash-card" style="margin-bottom: 24px;">
						<div class="appointdash-card__header">
							<h2><?php esc_html_e( 'Service Details', 'appointdash' ); ?></h2>
						</div>
						<div class="appointdash-card__body">
							<div class="appointdash-profile-row">
								<div class="appointdash-photo-picker" id="appointdash-photo-picker">
									<div class="appointdash-photo-picker__preview" id="appointdash-photo-preview">
										<?php if ( $photo_url ) : ?>
											<img src="<?php echo esc_url( $photo_url ); ?>" alt="" />
										<?php else : ?>
											<span class="dashicons dashicons-format-image"></span>
										<?php endif; ?>
									</div>
									<input type="hidden" name="photo_id" id="photo_id" value="<?php echo esc_attr( (string) $photo_id ); ?>" />
									<button type="button" class="button" id="appointdash-photo-select"><?php esc_html_e( 'Choose photo', 'appointdash' ); ?></button>
									<button type="button" class="button-link appointdash-photo-remove<?php echo $photo_id ? '' : ' hidden'; ?>" id="appointdash-photo-remove"><?php esc_html_e( 'Remove', 'appointdash' ); ?></button>
								</div>
							</div>

							<div class="appointdash-field">
								<label for="name"><?php esc_html_e( 'Service name', 'appointdash' ); ?> <span class="appointdash-required">*</span></label>
								<input name="name" id="name" type="text" class="appointdash-input appointdash-input--lg" value="<?php echo esc_attr( $is_edit ? (string) $item->name : '' ); ?>" placeholder="<?php esc_attr_e( 'e.g. Consultation, Haircut, Dental checkup', 'appointdash' ); ?>" required />
								<p class="appointdash-help"><?php esc_html_e( 'Slug is generated automatically from the name.', 'appointdash' ); ?> <code class="appointdash-slug-preview" id="appointdash-slug-preview"><?php echo esc_html( $slug_value ?: 'service-name' ); ?></code></p>
							</div>

							<?php
							?>

							<div class="appointdash-field">
								<label for="description"><?php esc_html_e( 'Description', 'appointdash' ); ?></label>
								<textarea name="description" id="description" class="appointdash-textarea" rows="4" placeholder="<?php esc_attr_e( 'What customers should know about this service…', 'appointdash' ); ?>"><?php echo esc_textarea( $is_edit ? (string) $item->description : '' ); ?></textarea>
							</div>
						</div>
					</div>

					<?php $is_virtual = $is_edit && ! empty( $item->is_virtual ); ?>
					<div class="appointdash-card" style="margin-bottom: 24px;">
						<div class="appointdash-card__header">
							<h2><?php esc_html_e( 'Online session', 'appointdash' ); ?></h2>
						</div>
						<div class="appointdash-card__body">
							<div class="appointdash-field" style="margin-bottom:0;">
								<label class="appointdash-checkbox">
									<input type="checkbox" name="is_virtual" value="1" <?php checked( $is_virtual ); ?> />
									<span><?php esc_html_e( 'This is an online session', 'appointdash' ); ?></span>
								</label>
								<p class="appointdash-help"><?php esc_html_e( 'Mark this service as an online session.', 'appointdash' ); ?></p>
							</div>
						</div>
					</div>

					<div class="appointdash-card">
						<div class="appointdash-card__header">
							<h2><?php esc_html_e( 'Pricing', 'appointdash' ); ?></h2>
						</div>
						<div class="appointdash-card__body">
							<div class="appointdash-field-row appointdash-field-row--price">
								<div class="appointdash-field">
									<label for="price_amount"><?php esc_html_e( 'Price', 'appointdash' ); ?></label>
									<input name="price_amount" id="price_amount" type="number" step="0.01" min="0" class="appointdash-input" placeholder="0.00" value="<?php echo esc_attr( $is_edit && null !== $item->price_amount ? (string) $item->price_amount : '' ); ?>" />
								</div>
								<div class="appointdash-field">
									<label for="price_currency"><?php esc_html_e( 'Currency', 'appointdash' ); ?></label>
									<?php View::partial( 'currency-select', array( 'name' => 'price_currency', 'id' => 'price_currency', 'selected' => $currency, 'currencies' => $currencies ) ); ?>
								</div>
							</div>
						</div>
					</div>

					<div class="appointdash-card">
						<div class="appointdash-card__header">
							<h2><?php esc_html_e( 'Deposit', 'appointdash' ); ?></h2>
						</div>
						<div class="appointdash-card__body">
							<?php $deposit_type = $is_edit ? (string) ( $item->deposit_type ?? 'none' ) : 'none'; ?>
							<div class="appointdash-field-row appointdash-field-row--price">
								<div class="appointdash-field">
									<label for="deposit_type"><?php esc_html_e( 'Deposit type', 'appointdash' ); ?></label>
									<select name="deposit_type" id="deposit_type" class="appointdash-input">
										<option value="none" <?php selected( $deposit_type, 'none' ); ?>><?php esc_html_e( 'No deposit — full payment due', 'appointdash' ); ?></option>
										<option value="percentage" <?php selected( $deposit_type, 'percentage' ); ?>><?php esc_html_e( 'Percentage of price', 'appointdash' ); ?></option>
										<option value="fixed" <?php selected( $deposit_type, 'fixed' ); ?>><?php esc_html_e( 'Fixed amount', 'appointdash' ); ?></option>
									</select>
								</div>
								<div class="appointdash-field">
									<label for="deposit_value"><?php esc_html_e( 'Deposit value', 'appointdash' ); ?></label>
									<input name="deposit_value" id="deposit_value" type="number" step="0.01" min="0" class="appointdash-input" placeholder="0.00" value="<?php echo esc_attr( $is_edit ? (string) ( $item->deposit_value ?? '0' ) : '0' ); ?>" />
								</div>
							</div>
							<p class="appointdash-help"><?php esc_html_e( 'Percentage: 0–100. Fixed: an amount in the service currency. The remaining balance is tracked on each booking and can be marked paid from the booking detail screen.', 'appointdash' ); ?></p>
						</div>
					</div>
				</div>

				<!-- Tab 2: Timing Rules -->
				<div class="appointdash-tab-panel" id="tab-timing">
					<div class="appointdash-card">
						<div class="appointdash-card__header">
							<h2><?php esc_html_e( 'Timing Rules', 'appointdash' ); ?></h2>
						</div>
						<div class="appointdash-card__body">
							<div class="appointdash-field">
								<label><?php esc_html_e( 'Duration', 'appointdash' ); ?> <span class="appointdash-required">*</span></label>
								<div class="appointdash-preset-group" data-target="#duration_minutes">
									<?php foreach ( array( 15, 30, 45, 60, 90, 120 ) as $mins ) : ?>
										<button type="button" class="appointdash-preset<?php echo $duration === $mins ? ' is-active' : ''; ?>" data-value="<?php echo esc_attr( (string) $mins ); ?>"><?php echo esc_html( (string) $mins ); ?> <?php esc_html_e( 'min', 'appointdash' ); ?></button>
									<?php endforeach; ?>
								</div>
								<input name="duration_minutes" id="duration_minutes" type="number" min="1" class="appointdash-input appointdash-input--sm" value="<?php echo esc_attr( (string) $duration ); ?>" required />
							</div>

							<div class="appointdash-field">
								<label><?php esc_html_e( 'Buffer Before', 'appointdash' ); ?></label>
								<div class="appointdash-preset-group" data-target="#buffer_before_minutes">
									<button type="button" class="appointdash-preset<?php echo 0 === $buffer_before ? ' is-active' : ''; ?>" data-value="0"><?php esc_html_e( 'None', 'appointdash' ); ?></button>
									<?php foreach ( array( 5, 10, 15, 30, 45 ) as $mins ) : ?>
										<button type="button" class="appointdash-preset<?php echo $buffer_before === $mins ? ' is-active' : ''; ?>" data-value="<?php echo esc_attr( (string) $mins ); ?>"><?php echo esc_html( (string) $mins ); ?> <?php esc_html_e( 'min', 'appointdash' ); ?></button>
									<?php endforeach; ?>
								</div>
								<div class="appointdash-input-group">
									<input name="buffer_before_minutes" id="buffer_before_minutes" type="number" min="0" class="appointdash-input appointdash-input--sm" value="<?php echo esc_attr( (string) $buffer_before ); ?>" />
									<span class="appointdash-input-suffix"><?php esc_html_e( 'minutes buffer before appointments', 'appointdash' ); ?></span>
								</div>
							</div>

							<div class="appointdash-field">
								<label><?php esc_html_e( 'Buffer After', 'appointdash' ); ?></label>
								<div class="appointdash-preset-group" data-target="#buffer_after_minutes">
									<button type="button" class="appointdash-preset<?php echo 0 === $buffer_after ? ' is-active' : ''; ?>" data-value="0"><?php esc_html_e( 'None', 'appointdash' ); ?></button>
									<?php foreach ( array( 5, 10, 15, 30, 45 ) as $mins ) : ?>
										<button type="button" class="appointdash-preset<?php echo $buffer_after === $mins ? ' is-active' : ''; ?>" data-value="<?php echo esc_attr( (string) $mins ); ?>"><?php echo esc_html( (string) $mins ); ?> <?php esc_html_e( 'min', 'appointdash' ); ?></button>
									<?php endforeach; ?>
								</div>
								<div class="appointdash-input-group">
									<input name="buffer_after_minutes" id="buffer_after_minutes" type="number" min="0" class="appointdash-input appointdash-input--sm" value="<?php echo esc_attr( (string) $buffer_after ); ?>" />
									<span class="appointdash-input-suffix"><?php esc_html_e( 'minutes buffer after appointments', 'appointdash' ); ?></span>
								</div>
							</div>

							<div class="appointdash-field">
								<label><?php esc_html_e( 'Slot Interval', 'appointdash' ); ?> <span class="appointdash-required">*</span></label>
								<div class="appointdash-preset-group" data-target="#slot_interval_minutes">
									<?php foreach ( array( 15, 30, 45, 60, 90, 120 ) as $mins ) : ?>
										<button type="button" class="appointdash-preset<?php echo $interval === $mins ? ' is-active' : ''; ?>" data-value="<?php echo esc_attr( (string) $mins ); ?>"><?php echo esc_html( (string) $mins ); ?> <?php esc_html_e( 'min', 'appointdash' ); ?></button>
									<?php endforeach; ?>
								</div>
								<div class="appointdash-input-group">
									<input name="slot_interval_minutes" id="slot_interval_minutes" type="number" min="1" class="appointdash-input appointdash-input--sm" value="<?php echo esc_attr( (string) $interval ); ?>" required />
									<span class="appointdash-input-suffix"><?php esc_html_e( 'minutes interval in time slot picker', 'appointdash' ); ?></span>
								</div>
							</div>
						</div>
					</div>

					<?php if ( ! empty( $duration_options_installed ) ) : ?>
					<div class="appointdash-card">
						<div class="appointdash-card__header">
							<h2><?php esc_html_e( 'Length options', 'appointdash' ); ?></h2>
						</div>
						<div class="appointdash-card__body">
						<p class="appointdash-help" style="margin-top: 0;"><?php esc_html_e( 'Offer the same service at more than one length — a 30 minute massage and a 60 minute one — each with its own price. Leave this empty and the service is always booked at the duration above. Group sessions ignore these: everyone in a class is in it for the same time.', 'appointdash' ); ?></p>
						<table class="appointdash-duration-options" id="appointdash-duration-options">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Name', 'appointdash' ); ?></th>
									<th><?php esc_html_e( 'Minutes', 'appointdash' ); ?></th>
									<th><?php esc_html_e( 'Price', 'appointdash' ); ?></th>
									<th><span class="screen-reader-text"><?php esc_html_e( 'Remove', 'appointdash' ); ?></span></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $durations as $duration_index => $duration_option ) : ?>
									<tr class="appointdash-duration-option">
										<td><input type="text" class="appointdash-input" name="duration_options[<?php echo esc_attr( (string) $duration_index ); ?>][label]" value="<?php echo esc_attr( (string) $duration_option->label ); ?>" /></td>
										<td><input type="number" min="1" class="appointdash-input appointdash-input--sm" name="duration_options[<?php echo esc_attr( (string) $duration_index ); ?>][minutes]" value="<?php echo esc_attr( (string) (int) $duration_option->duration_minutes ); ?>" /></td>
										<td><input type="number" min="0" step="0.01" class="appointdash-input appointdash-input--sm" name="duration_options[<?php echo esc_attr( (string) $duration_index ); ?>][price]" value="<?php echo esc_attr( null === $duration_option->price_amount ? '' : (string) $duration_option->price_amount ); ?>" /></td>
										<td><button type="button" class="appointdash-duration-option__remove" aria-label="<?php esc_attr_e( 'Remove this option', 'appointdash' ); ?>">&times;</button></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
						<button type="button" class="button appointdash-btn-outline" id="appointdash-add-duration-option"><?php esc_html_e( 'Add a length', 'appointdash' ); ?></button>
						</div>
					</div>
					<?php endif; ?>

					<div class="appointdash-card">
						<div class="appointdash-card__header">
							<h2><?php esc_html_e( 'When this service is offered', 'appointdash' ); ?></h2>
						</div>
						<div class="appointdash-card__body">
							<div class="appointdash-field">
								<label class="appointdash-checkbox">
									<input type="checkbox" name="limit_schedule" id="limit_schedule" value="1" <?php checked( $schedule_limited ); ?> />
									<span><?php esc_html_e( 'Only offer this service at set days and times', 'appointdash' ); ?></span>
								</label>
								<p class="appointdash-help"><?php esc_html_e( 'Use this for classes and sessions that run to a timetable — a Tuesday evening yoga class, or a treatment only offered on Saturday mornings. Leave it off and the service can be booked whenever its staff and location are available.', 'appointdash' ); ?></p>
							</div>
							<div class="appointdash-field" id="appointdash-schedule-mode" <?php echo $schedule_limited ? '' : 'hidden'; ?>>
								<label><?php esc_html_e( 'How the times work', 'appointdash' ); ?></label>
								<label class="appointdash-checkbox">
									<input type="radio" name="schedule_mode" value="window" <?php checked( 'window' === $schedule_mode ); ?> />
									<span><?php esc_html_e( 'Open between two times, and let the slot interval fill in the rest', 'appointdash' ); ?></span>
								</label>
								<label class="appointdash-checkbox">
									<input type="radio" name="schedule_mode" value="times" <?php checked( 'times' === $schedule_mode ); ?> />
									<span><?php esc_html_e( 'Run at set start times only', 'appointdash' ); ?></span>
								</label>
								<p class="appointdash-help"><?php esc_html_e( 'Set start times suit a timetable with gaps in it — a 9:00 class and a 16:00 class, with nothing offered in between.', 'appointdash' ); ?></p>
							</div>
						</div>
						<div class="appointdash-card__body appointdash-card__body--flush" id="appointdash-service-schedule" <?php echo $schedule_limited ? '' : 'hidden'; ?>>
							<table class="appointdash-schedule-grid" id="appointdash-schedule-window" <?php echo 'window' === $schedule_mode ? '' : 'hidden'; ?>>
								<thead>
									<tr>
										<th><?php esc_html_e( 'Day', 'appointdash' ); ?></th>
										<th><?php esc_html_e( 'Offered', 'appointdash' ); ?></th>
										<th><?php esc_html_e( 'Times', 'appointdash' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $weekdays as $day_num => $day_label ) : ?>
										<?php
										$day_row    = $schedule_by_day[ $day_num ] ?? null;
										$day_active = $day_row ? 1 : 0;
										$day_start  = $day_row ? substr( (string) $day_row->start_time, 0, 5 ) : '09:00';
										$day_end    = $day_row ? substr( (string) $day_row->end_time, 0, 5 ) : '17:00';
										?>
										<tr class="appointdash-schedule-row<?php echo $day_active ? '' : ' appointdash-schedule-row--off'; ?>" data-day="<?php echo esc_attr( (string) $day_num ); ?>">
											<td class="appointdash-schedule-day"><?php echo esc_html( $day_label ); ?></td>
											<td>
												<label class="appointdash-toggle">
													<input type="checkbox" class="appointdash-day-toggle" name="service_hours[<?php echo esc_attr( (string) $day_num ); ?>][active]" value="1" <?php checked( $day_active ); ?> />
													<span class="appointdash-toggle__track"></span>
												</label>
											</td>
											<td class="appointdash-schedule-times">
												<input type="time" name="service_hours[<?php echo esc_attr( (string) $day_num ); ?>][start]" value="<?php echo esc_attr( $day_start ); ?>" <?php disabled( ! $day_active ); ?> />
												<span>&ndash;</span>
												<input type="time" name="service_hours[<?php echo esc_attr( (string) $day_num ); ?>][end]" value="<?php echo esc_attr( $day_end ); ?>" <?php disabled( ! $day_active ); ?> />
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
							<table class="appointdash-schedule-grid" id="appointdash-schedule-times" <?php echo 'times' === $schedule_mode ? '' : 'hidden'; ?>>
								<thead>
									<tr>
										<th><?php esc_html_e( 'Day', 'appointdash' ); ?></th>
										<th><?php esc_html_e( 'Start times', 'appointdash' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $weekdays as $day_num => $day_label ) : ?>
										<?php $day_times = $schedule_times[ $day_num ] ?? array(); ?>
										<tr class="appointdash-timetable-row" data-day="<?php echo esc_attr( (string) $day_num ); ?>">
											<td class="appointdash-schedule-day"><?php echo esc_html( $day_label ); ?></td>
											<td>
												<div class="appointdash-timetable__list" data-role="times">
													<?php foreach ( $day_times as $day_time ) : ?>
														<span class="appointdash-timetable__time">
															<input type="hidden" name="service_times[<?php echo esc_attr( (string) $day_num ); ?>][]" value="<?php echo esc_attr( $day_time ); ?>" />
															<?php echo esc_html( $day_time ); ?>
															<button type="button" class="appointdash-timetable__remove" aria-label="<?php esc_attr_e( 'Remove this time', 'appointdash' ); ?>">&times;</button>
														</span>
													<?php endforeach; ?>
												</div>
												<div class="appointdash-timetable__add">
													<select class="appointdash-input appointdash-input--sm" data-role="time-picker">
														<?php for ( $mins = 0; $mins < 1440; $mins += 15 ) : ?>
															<?php $opt = sprintf( '%02d:%02d', intdiv( $mins, 60 ), $mins % 60 ); ?>
															<option value="<?php echo esc_attr( $opt ); ?>" <?php selected( '09:00' === $opt ); ?>><?php echo esc_html( $opt ); ?></option>
														<?php endfor; ?>
													</select>
													<button type="button" class="button appointdash-btn-outline" data-role="add-time"><?php esc_html_e( 'Add', 'appointdash' ); ?></button>
												</div>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
							<p class="appointdash-help" style="padding: 12px 16px 0;"><?php esc_html_e( 'These times narrow the opening, they never widen it: a slot still has to fall inside the staff member’s working hours and the location’s opening hours, and time off still applies.', 'appointdash' ); ?></p>
						</div>
					</div>

				</div>

			<div class="appointdash-tab-panel" id="tab-group">
				<div class="appointdash-card">
					<div class="appointdash-card__header">
						<h2><?php esc_html_e( 'Group Bookings', 'appointdash' ); ?></h2>
					</div>
					<div class="appointdash-card__body">
						<?php $capacity = $is_edit ? max( 1, (int) ( $item->capacity ?? 1 ) ) : 1; ?>
						<div class="appointdash-field">
							<label for="capacity"><?php esc_html_e( 'Places per time slot', 'appointdash' ); ?></label>
							<div class="appointdash-input-group">
								<input name="capacity" id="capacity" type="number" min="1" class="appointdash-input appointdash-input--sm" value="<?php echo esc_attr( (string) $capacity ); ?>" />
								<span class="appointdash-input-suffix"><?php esc_html_e( 'customers can book the same slot', 'appointdash' ); ?></span>
							</div>
							<p class="appointdash-help"><?php esc_html_e( 'Leave at 1 for one-to-one appointments. Set 2 or more for classes and group sessions: each customer gets their own booking and the slot closes once every place is taken.', 'appointdash' ); ?></p>
						</div>
						<div class="appointdash-field">
							<label for="max_per_booking"><?php esc_html_e( 'Places one customer can book', 'appointdash' ); ?></label>
							<div class="appointdash-input-group">
								<input name="max_per_booking" id="max_per_booking" type="number" min="1" class="appointdash-input appointdash-input--sm" value="<?php echo esc_attr( (string) ( $is_edit ? max( 1, (int) ( $item->max_per_booking ?? 1 ) ) : 1 ) ); ?>" />
								<span class="appointdash-input-suffix"><?php esc_html_e( 'places per booking', 'appointdash' ); ?></span>
							</div>
							<?php
							$places_help = __( 'Lets someone book for friends or family in one go. Leave at 1 to allow a single place each. The price is multiplied by the number of places; the appointment length is not.', 'appointdash' );
							?>
							<p class="appointdash-help"><?php echo esc_html( $places_help ); ?></p>
						</div>
					</div>
				</div>
			</div>

				<!-- Tab: Assigned Staff -->
				<div class="appointdash-tab-panel" id="tab-staff">
					<div class="appointdash-card">
						<div class="appointdash-card__header">
							<h2><?php esc_html_e( 'Assigned Staff', 'appointdash' ); ?></h2>
						</div>
						<div class="appointdash-card__body">
							<?php if ( empty( $staff ) ) : ?>
								<p class="appointdash-empty-hint"><?php esc_html_e( 'No staff members created yet.', 'appointdash' ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-staff&action=add' ) ); ?>"><?php esc_html_e( 'Add staff member', 'appointdash' ); ?></a></p>
							<?php else : ?>
								<p class="appointdash-help" style="margin-bottom: 16px;"><?php esc_html_e( 'Select the team members authorized to perform this service:', 'appointdash' ); ?></p>
								<div class="appointdash-checklist">
									<?php foreach ( $staff as $member ) : ?>
										<label class="appointdash-check-item">
											<input type="checkbox" name="staff_ids[]" value="<?php echo esc_attr( (string) $member->id ); ?>" <?php checked( in_array( (int) $member->id, $assigned, true ) ); ?> />
											<span><?php echo esc_html( $member->display_name ); ?></span>
										</label>
									<?php endforeach; ?>
								</div>
							<?php endif; ?>
						</div>
					</div>
				</div>
			</form>

			<?php if ( $is_edit ) : ?>
				<div class="appointdash-tab-panel" id="tab-closures">
					<div class="appointdash-card" style="margin-bottom: 24px;">
						<div class="appointdash-card__header"><h2><?php esc_html_e( 'Existing Closures', 'appointdash' ); ?></h2></div>
						<div class="appointdash-card__body">
							<p class="appointdash-help" style="margin-top: 0;"><?php esc_html_e( 'Service closures hide this service even when staff are otherwise available. Company holidays from Settings still apply on top.', 'appointdash' ); ?></p>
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
												<?php wp_nonce_field( 'appointdash_service_save', 'appointdash_service_nonce' ); ?>
												<input type="hidden" name="appointdash_exception_delete" value="1" />
												<input type="hidden" name="service_id" value="<?php echo esc_attr( (string) $item->id ); ?>" />
												<input type="hidden" name="exception_id" value="<?php echo esc_attr( (string) $exception->id ); ?>" />
												<button type="submit" class="button-link appointdash-action--danger"><?php esc_html_e( 'Remove', 'appointdash' ); ?></button>
											</form>
										</div>
									<?php endforeach; ?>
								</div>
							<?php else : ?>
								<p class="appointdash-empty-hint" style="margin: 0;"><?php esc_html_e( 'No service closures registered.', 'appointdash' ); ?></p>
							<?php endif; ?>
						</div>
					</div>

					<div class="appointdash-card">
						<div class="appointdash-card__header"><h2><?php esc_html_e( 'Add Closure', 'appointdash' ); ?></h2></div>
						<div class="appointdash-card__body">
							<form method="post" class="appointdash-exception-form" id="appointdash-exception-form" data-label-start="<?php esc_attr_e( 'Start date', 'appointdash' ); ?>" data-label-date="<?php esc_attr_e( 'Date', 'appointdash' ); ?>">
								<?php wp_nonce_field( 'appointdash_service_save', 'appointdash_service_nonce' ); ?>
								<input type="hidden" name="appointdash_exception_save" value="1" />
								<input type="hidden" name="service_id" value="<?php echo esc_attr( (string) $item->id ); ?>" />

								<div class="appointdash-field">
									<label for="exception_type"><?php esc_html_e( 'Closure Type', 'appointdash' ); ?></label>
									<select name="exception_type" id="exception_type" class="appointdash-select">
										<option value="day_off"><?php esc_html_e( 'Full day closure', 'appointdash' ); ?></option>
										<option value="blocked"><?php esc_html_e( 'Time range closure', 'appointdash' ); ?></option>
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
									<input type="text" name="exception_reason" id="exception_reason" class="appointdash-input" placeholder="<?php esc_attr_e( 'e.g. Equipment maintenance', 'appointdash' ); ?>" />
								</div>

								<button type="submit" class="button appointdash-btn-primary" style="margin-top: 10px;"><?php esc_html_e( 'Add Closure', 'appointdash' ); ?></button>
							</form>
						</div>
					</div>
				</div>
			<?php endif; ?>
		</div>

		<!-- Sidebar (Publish panel always visible) -->
		<div class="appointdash-layout__side">
			<div class="appointdash-card">
				<div class="appointdash-card__header"><h2><?php esc_html_e( 'Publish', 'appointdash' ); ?></h2></div>
				<div class="appointdash-card__body">
					<div class="appointdash-field">
						<label for="status"><?php esc_html_e( 'Status', 'appointdash' ); ?></label>
						<select name="status" id="status" class="appointdash-select" form="appointdash-service-form">
							<option value="active" <?php selected( ! $is_edit || 'active' === $item->status ); ?>><?php esc_html_e( 'Active', 'appointdash' ); ?></option>
							<option value="inactive" <?php selected( $is_edit && 'inactive' === $item->status ); ?>><?php esc_html_e( 'Inactive', 'appointdash' ); ?></option>
						</select>
						<p class="appointdash-help"><?php esc_html_e( 'Inactive services are hidden from clients.', 'appointdash' ); ?></p>
					</div>
					<div class="appointdash-field">
						<label for="sort_order"><?php esc_html_e( 'Sort order', 'appointdash' ); ?></label>
						<input name="sort_order" id="sort_order" type="number" min="0" class="appointdash-input appointdash-input--sm" form="appointdash-service-form" value="<?php echo esc_attr( $is_edit ? (string) $item->sort_order : '0' ); ?>" />
						<p class="appointdash-help"><?php esc_html_e( 'Low sort order services are listed first.', 'appointdash' ); ?></p>
					</div>
					<button type="submit" class="button button-primary appointdash-btn-primary appointdash-btn-block" form="appointdash-service-form"><?php echo $is_edit ? esc_html__( 'Update Service', 'appointdash' ) : esc_html__( 'Create Service', 'appointdash' ); ?></button>
				</div>
			</div>
		</div>
	</div>
</div>
