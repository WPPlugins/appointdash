<?php
/**
 * Booking form template.
 *
 * @var object|null $booking
 * @var object[]    $services
 * @var object[]    $staff_members
 * @var object[]    $locations
 * @var object[]    $customers
 * @var string      $timezone
 * @var string      $local_date
 * @var string      $local_time
 * @var string      $notice
 * @var string      $notice_type
 * @var array{location_staff:array<string,int[]>,location_services:array<string,int[]>,staff_services:array<string,int[]>} $relation_maps
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View variables are extracted into this template's scope by View::render(); they are not globals. Functions and hooks here are prefixed.

use AmtekBooking\Admin\View;
use AmtekBooking\Support\Labels;

$is_edit           = $booking && ! empty( $booking->id );
$label_location    = Labels::singular( 'location' );
$label_service     = Labels::singular( 'service' );
$label_staff       = Labels::singular( 'staff' );
$notice_type       = $notice_type ?? 'success';
$relation_maps     = $relation_maps ?? array(
	'location_staff'    => array(),
	'location_services' => array(),
	'staff_services'    => array(),
);

$form_title = __( 'Create Booking', 'appointdash' );
if ( $is_edit ) {
	$form_title = __( 'Edit Booking', 'appointdash' );
}
?>
<div class="wrap appointdash-admin-wrap">
	<?php
	View::partial(
		'page-header',
		array(
			'title'    => $form_title,
			'subtitle' => __( 'Admin-created bookings use the same slot validation rules as the frontend widget.', 'appointdash' ),
		)
	);
	if ( $notice ) {
		$notice_class = 'error' === $notice_type ? 'notice-error' : 'notice-success';
		echo '<div class="notice ' . esc_attr( $notice_class ) . ' is-dismissible"><p>' . esc_html( $notice ) . '</p></div>';
	}
	?>

	<?php
	?>
		<form
			method="post"
			class="appointdash-form"
			id="appointdash-booking-form"
			data-appointdash-relations="<?php echo esc_attr( wp_json_encode( $relation_maps ) ); ?>"
			data-appointdash-timezone="<?php echo esc_attr( $timezone ); ?>"
			data-appointdash-booking-id="<?php echo esc_attr( $is_edit ? (string) (int) $booking->id : '0' ); ?>"
			data-appointdash-initial-time="<?php echo esc_attr( $local_time ); ?>"
		>
			<?php wp_nonce_field( 'appointdash_booking_action', 'appointdash_booking_nonce' ); ?>
			<input type="hidden" name="booking_id" value="<?php echo esc_attr( $is_edit ? (string) $booking->id : '0' ); ?>" />
			<input type="hidden" name="appointdash_booking_action" value="<?php echo esc_attr( $is_edit ? 'update' : 'create' ); ?>" />
			<?php
			?>

			<div class="appointdash-settings-grid">
				<div class="appointdash-card">
					<div class="appointdash-card__header"><h2><?php esc_html_e( 'Appointment', 'appointdash' ); ?></h2></div>
					<div class="appointdash-card__body">
						<div class="appointdash-field-row">
							<div class="appointdash-field">
								<label for="location_id"><?php echo esc_html( $label_location ); ?></label>
								<select name="location_id" id="location_id" class="appointdash-select appointdash-cascade-location">
									<option value="0"><?php esc_html_e( 'No location', 'appointdash' ); ?></option>
									<?php foreach ( $locations as $location ) : ?>
										<option value="<?php echo esc_attr( (string) $location->id ); ?>" <?php selected( (int) ( $booking->location_id ?? 0 ), (int) $location->id ); ?>><?php echo esc_html( $location->name ); ?></option>
									<?php endforeach; ?>
								</select>
							</div>
							<input type="hidden" name="status" value="<?php echo esc_attr( $is_edit ? (string) $booking->status : 'pending' ); ?>" />
						</div>

						<div class="appointdash-field-row">
							<div class="appointdash-field">
								<label for="staff_id"><?php echo esc_html( $label_staff ); ?></label>
								<select name="staff_id" id="staff_id" class="appointdash-select appointdash-cascade-staff" required>
									<option value=""><?php
									echo esc_html(
										sprintf(
											/* translators: %s: staff label (singular, lowercase) */
											__( 'Select %s', 'appointdash' ),
											Labels::singular_lower( 'staff' )
										)
									);
									?></option>
									<?php foreach ( $staff_members as $staff ) : ?>
										<option value="<?php echo esc_attr( (string) $staff->id ); ?>" <?php selected( (int) ( $booking->staff_id ?? 0 ), (int) $staff->id ); ?>><?php echo esc_html( $staff->display_name ); ?></option>
									<?php endforeach; ?>
								</select>
								<p class="appointdash-help"><?php esc_html_e( 'Updates based on the selected location.', 'appointdash' ); ?></p>
							</div>
							<div class="appointdash-field">
								<label for="service_id"><?php echo esc_html( $label_service ); ?></label>
								<select name="service_id" id="service_id" class="appointdash-select appointdash-cascade-service" required>
									<option value=""><?php
									echo esc_html(
										sprintf(
											/* translators: %s: service label (singular, lowercase) */
											__( 'Select %s', 'appointdash' ),
											Labels::singular_lower( 'service' )
										)
									);
									?></option>
									<?php foreach ( $services as $service ) : ?>
										<option value="<?php echo esc_attr( (string) $service->id ); ?>" <?php selected( (int) ( $booking->service_id ?? 0 ), (int) $service->id ); ?>><?php echo esc_html( $service->name ); ?></option>
									<?php endforeach; ?>
								</select>
								<p class="appointdash-help"><?php esc_html_e( 'Updates based on the selected person.', 'appointdash' ); ?></p>
							</div>
						</div>

						<div class="appointdash-field-row">
							<div class="appointdash-field">
								<label for="booking_date"><?php esc_html_e( 'Date', 'appointdash' ); ?></label>
								<input type="date" name="booking_date" id="booking_date" class="appointdash-input" value="<?php echo esc_attr( $local_date ); ?>" required />
								<p class="appointdash-help"><?php esc_html_e( 'Pick a date, then choose an available time.', 'appointdash' ); ?></p>
							</div>
						</div>
						<div class="appointdash-field">
							<label for="booking_time"><?php esc_html_e( 'Available times', 'appointdash' ); ?></label>
							<input type="hidden" name="booking_time" id="booking_time" value="<?php echo esc_attr( $local_time ); ?>" />
							<div id="appointdash-admin-slots" class="appointdash-admin-slots" aria-live="polite">
								<p class="appointdash-help appointdash-admin-slots__hint"><?php esc_html_e( 'Select staff, service, and date to load available times.', 'appointdash' ); ?></p>
							</div>
							<p class="appointdash-help"><?php
							echo esc_html(
								sprintf(
									/* translators: %s: timezone name */
									__( 'Using plugin timezone: %s', 'appointdash' ),
									$timezone
								)
							);
							?></p>
						</div>


						<?php
						?>
					</div>
				</div>

				<div class="appointdash-card">
					<div class="appointdash-card__header"><h2><?php esc_html_e( 'Customer', 'appointdash' ); ?></h2></div>
					<div class="appointdash-card__body">
						<div class="appointdash-field">
							<label for="customer_id"><?php esc_html_e( 'Customer', 'appointdash' ); ?></label>
							<select name="customer_id" id="customer_id" class="appointdash-select" required>
								<option value=""><?php esc_html_e( 'Select customer', 'appointdash' ); ?></option>
								<?php foreach ( $customers as $customer ) : ?>
									<?php $label = trim( $customer->first_name . ' ' . ( $customer->last_name ?? '' ) ) . ' - ' . $customer->email; ?>
									<option value="<?php echo esc_attr( (string) $customer->id ); ?>" <?php selected( (int) ( $booking->customer_id ?? 0 ), (int) $customer->id ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>

						<div class="appointdash-field">
							<label for="customer_note"><?php esc_html_e( 'Customer note', 'appointdash' ); ?></label>
							<textarea name="customer_note" id="customer_note" class="appointdash-textarea" rows="4"><?php echo esc_textarea( (string) ( $booking->customer_note ?? '' ) ); ?></textarea>
						</div>

						<div class="appointdash-field">
							<label for="admin_note"><?php esc_html_e( 'Admin note', 'appointdash' ); ?></label>
							<textarea name="admin_note" id="admin_note" class="appointdash-textarea" rows="4"><?php echo esc_textarea( (string) ( $booking->admin_note ?? '' ) ); ?></textarea>
						</div>
					</div>
				</div>
			</div>

			<p class="appointdash-form-actions">
				<button type="submit" class="button button-primary appointdash-btn-primary"><?php echo esc_html( $is_edit ? __( 'Update Booking', 'appointdash' ) : __( 'Create Booking', 'appointdash' ) ); ?></button>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-bookings' . ( $is_edit ? '&action=view&id=' . (int) $booking->id : '' ) ) ); ?>" class="button appointdash-btn-outline"><?php esc_html_e( 'Cancel', 'appointdash' ); ?></a>
			</p>
		</form>
	<?php
	?>
</div>
