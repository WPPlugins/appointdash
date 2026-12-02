<?php
/**
 * Tools page: CSV import/export + compatibility.
 *
 * @var string $notice
 * @var string[] $errors
 * @var array|null $preview
 * @var object[] $recent_jobs
 * @var object[] $all_staff
 * @var object[] $all_services
 * @var object[] $all_locations
 * @var string $timezone
 * @var bool $can_export
 * @var bool $can_import
 * @var int  $max_series
 * @var array{active:bool,message:string} $wc_status
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View variables are extracted into this template's scope by View::render(); they are not globals. Functions and hooks here are prefixed.

use AmtekBooking\Admin\View;
?>
<div class="wrap appointdash-admin-wrap">
	<?php
	View::partial(
		'page-header',
		array(
			'title'    => __( 'Tools', 'appointdash' ),
			'subtitle' => __( 'Export bookings, import customers or bookings from CSV, and check compatibility.', 'appointdash' ),
		)
	);
	View::partial( 'notices', array( 'notice' => $notice, 'errors' => $errors ?? array() ) );
	?>

	<div class="appointdash-tools-grid">
		<?php if ( $can_export ) : ?>
			<div class="appointdash-card">
				<div class="appointdash-card__header"><h2><?php esc_html_e( 'Export bookings', 'appointdash' ); ?></h2></div>
				<div class="appointdash-card__body">
					<p class="appointdash-help" style="margin-top: 0;"><?php esc_html_e( 'Download a CSV of bookings. Filters match the Bookings list.', 'appointdash' ); ?></p>
					<form method="post">
						<?php wp_nonce_field( 'appointdash_tools_action', 'appointdash_tools_nonce' ); ?>
						<input type="hidden" name="appointdash_export_bookings" value="1" />
						<div class="appointdash-field-row">
							<div class="appointdash-field">
								<label for="status"><?php esc_html_e( 'Status', 'appointdash' ); ?></label>
								<select name="status" id="status" class="appointdash-select">
									<option value=""><?php esc_html_e( 'All', 'appointdash' ); ?></option>
									<option value="pending"><?php esc_html_e( 'Pending', 'appointdash' ); ?></option>
									<option value="confirmed"><?php esc_html_e( 'Confirmed', 'appointdash' ); ?></option>
									<option value="cancelled"><?php esc_html_e( 'Cancelled', 'appointdash' ); ?></option>
									<option value="rejected"><?php esc_html_e( 'Rejected', 'appointdash' ); ?></option>
								</select>
							</div>
							<div class="appointdash-field">
								<label for="staff_id"><?php echo esc_html( \AmtekBooking\Support\Labels::singular( 'staff' ) ); ?></label>
								<select name="staff_id" id="staff_id" class="appointdash-select">
									<option value="0"><?php esc_html_e( 'All staff', 'appointdash' ); ?></option>
									<?php foreach ( $all_staff as $member ) : ?>
										<option value="<?php echo esc_attr( (string) $member->id ); ?>"><?php echo esc_html( (string) $member->display_name ); ?></option>
									<?php endforeach; ?>
								</select>
							</div>
						</div>
						<div class="appointdash-field-row">
							<div class="appointdash-field">
								<label for="service_id"><?php esc_html_e( 'Service', 'appointdash' ); ?></label>
								<select name="service_id" id="service_id" class="appointdash-select">
									<option value="0"><?php esc_html_e( 'All services', 'appointdash' ); ?></option>
									<?php foreach ( $all_services as $service ) : ?>
										<option value="<?php echo esc_attr( (string) $service->id ); ?>"><?php echo esc_html( (string) $service->name ); ?></option>
									<?php endforeach; ?>
								</select>
							</div>
							<div class="appointdash-field">
								<label for="location_id"><?php esc_html_e( 'Location', 'appointdash' ); ?></label>
								<select name="location_id" id="location_id" class="appointdash-select">
									<option value="0"><?php esc_html_e( 'All locations', 'appointdash' ); ?></option>
									<?php foreach ( $all_locations as $location ) : ?>
										<option value="<?php echo esc_attr( (string) $location->id ); ?>"><?php echo esc_html( (string) $location->name ); ?></option>
									<?php endforeach; ?>
								</select>
							</div>
						</div>
						<div class="appointdash-field-row">
							<div class="appointdash-field">
								<label for="date_from"><?php esc_html_e( 'From date', 'appointdash' ); ?></label>
								<input type="date" name="date_from" id="date_from" class="appointdash-input" />
							</div>
							<div class="appointdash-field">
								<label for="date_to"><?php esc_html_e( 'To date', 'appointdash' ); ?></label>
								<input type="date" name="date_to" id="date_to" class="appointdash-input" />
							</div>
						</div>
						<button type="submit" class="button button-primary appointdash-btn-primary">
							<?php esc_html_e( 'Download CSV', 'appointdash' ); ?>
						</button>
					</form>
				</div>
			</div>
		<?php endif; ?>

		<?php if ( $can_import ) : ?>
			<div class="appointdash-card">
				<div class="appointdash-card__header"><h2><?php esc_html_e( 'Import CSV', 'appointdash' ); ?></h2></div>
				<div class="appointdash-card__body">
					<p class="appointdash-help" style="margin-top: 0;">
						<?php esc_html_e( 'Preview validates rows first. Duplicate customer emails are skipped. Booking rows must reference an existing customer email and valid staff/service/time.', 'appointdash' ); ?>
					</p>
					<form method="post" enctype="multipart/form-data">
						<?php wp_nonce_field( 'appointdash_tools_action', 'appointdash_tools_nonce' ); ?>
						<input type="hidden" name="appointdash_import_csv" value="1" />
						<div class="appointdash-field">
							<label for="import_type"><?php esc_html_e( 'Import type', 'appointdash' ); ?></label>
							<select name="import_type" id="import_type" class="appointdash-select" required>
								<option value="customers"><?php esc_html_e( 'Customers', 'appointdash' ); ?></option>
								<option value="bookings"><?php esc_html_e( 'Bookings', 'appointdash' ); ?></option>
							</select>
						</div>
						<div class="appointdash-field">
							<label for="csv_file"><?php esc_html_e( 'CSV file', 'appointdash' ); ?></label>
							<input type="file" name="csv_file" id="csv_file" accept=".csv,text/csv" required />
						</div>
						<div class="appointdash-field">
							<label for="import_mode"><?php esc_html_e( 'Mode', 'appointdash' ); ?></label>
							<select name="import_mode" id="import_mode" class="appointdash-select">
								<option value="preview"><?php esc_html_e( 'Preview only (validate)', 'appointdash' ); ?></option>
								<option value="commit"><?php esc_html_e( 'Import now', 'appointdash' ); ?></option>
							</select>
						</div>
						<button type="submit" class="button button-primary appointdash-btn-primary">
							<?php esc_html_e( 'Upload', 'appointdash' ); ?>
						</button>
					</form>

					<div class="appointdash-sample-csv">
						<p class="appointdash-sample-csv__label"><?php esc_html_e( 'Sample files', 'appointdash' ); ?></p>
						<div class="appointdash-sample-csv__links">
							<a class="button appointdash-btn-outline" href="<?php echo esc_url( APPOINTDASH_ASSETS_URL . 'samples/sample-customers.csv' ); ?>" download>
								<?php esc_html_e( 'Download customers sample', 'appointdash' ); ?>
							</a>
							<a class="button appointdash-btn-outline" href="<?php echo esc_url( APPOINTDASH_ASSETS_URL . 'samples/sample-bookings.csv' ); ?>" download>
								<?php esc_html_e( 'Download bookings sample', 'appointdash' ); ?>
							</a>
						</div>
						<p class="appointdash-help">
							<?php esc_html_e( 'Prefer IDs for reliability. Copy service_id, staff_id, and location_id from the ID column on Services, Staff, and Locations lists. Import customers first (bookings match on customer_email).', 'appointdash' ); ?>
						</p>
					</div>

					<details class="appointdash-tools-help">
						<summary><?php esc_html_e( 'Expected columns', 'appointdash' ); ?></summary>
						<p><strong><?php esc_html_e( 'Customers:', 'appointdash' ); ?></strong> <code>first_name, last_name, email, phone, timezone, status, notes</code></p>
						<p><strong><?php esc_html_e( 'Bookings:', 'appointdash' ); ?></strong> <code>customer_email, service_id, staff_id, location_id, date (YYYY-MM-DD), time (HH:MM), status, customer_note</code></p>
						<?php
						?>
						<p class="appointdash-help">
							<?php esc_html_e( 'You can use service / staff names instead of IDs, but IDs are safer. Find them in the ID column on each admin list.', 'appointdash' ); ?>
						</p>
						<?php
						?>
						<p class="appointdash-help"><?php
						echo esc_html(
							sprintf(
								/* translators: %s: timezone name */
								__( 'Times use the business timezone (%s).', 'appointdash' ),
								$timezone
							)
						);
						?></p>
					</details>
				</div>
			</div>
		<?php endif; ?>
	</div>

	<?php if ( is_array( $preview ) ) : ?>
		<div class="appointdash-card" style="margin-top: 20px;">
			<div class="appointdash-card__header">
				<h2><?php esc_html_e( 'Import preview', 'appointdash' ); ?></h2>
			</div>
			<div class="appointdash-card__body">
				<p>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: type, 2: total, 3: ok, 4: failed */
							__( '%1$s — %2$d rows: %3$d ready, %4$d with issues.', 'appointdash' ),
							ucfirst( (string) ( $preview['import_type'] ?? '' ) ),
							(int) ( $preview['total'] ?? 0 ),
							(int) ( $preview['successful'] ?? 0 ),
							(int) ( $preview['failed'] ?? 0 )
						)
					);
					?>
				</p>
				<?php if ( ! empty( $preview['rows'] ) ) : ?>
					<table class="appointdash-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Line', 'appointdash' ); ?></th>
								<th><?php esc_html_e( 'Row', 'appointdash' ); ?></th>
								<th><?php esc_html_e( 'Result', 'appointdash' ); ?></th>
								<th><?php esc_html_e( 'Notes', 'appointdash' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $preview['rows'] as $row ) : ?>
								<tr>
									<td><?php echo esc_html( (string) ( $row['line'] ?? '' ) ); ?></td>
									<td><?php echo esc_html( (string) ( $row['label'] ?? '' ) ); ?></td>
									<td>
										<?php if ( ! empty( $row['ok'] ) ) : ?>
											<span class="appointdash-badge appointdash-badge--confirmed"><?php esc_html_e( 'OK', 'appointdash' ); ?></span>
										<?php else : ?>
											<span class="appointdash-badge appointdash-badge--cancelled"><?php echo esc_html( (string) ( $row['action'] ?? 'error' ) ); ?></span>
										<?php endif; ?>
									</td>
									<td><?php echo esc_html( implode( ' ', $row['errors'] ?? array() ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>
		</div>
	<?php endif; ?>

	<div class="appointdash-tools-grid" style="margin-top: 20px;">
		<div class="appointdash-card">
			<div class="appointdash-card__header"><h2><?php esc_html_e( 'Recent imports', 'appointdash' ); ?></h2></div>
			<div class="appointdash-card__body appointdash-card__body--flush">
				<?php if ( empty( $recent_jobs ) ) : ?>
					<p class="appointdash-muted" style="padding: 16px;"><?php esc_html_e( 'No import jobs yet.', 'appointdash' ); ?></p>
				<?php else : ?>
					<table class="appointdash-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'When (UTC)', 'appointdash' ); ?></th>
								<th><?php esc_html_e( 'Type', 'appointdash' ); ?></th>
								<th><?php esc_html_e( 'File', 'appointdash' ); ?></th>
								<th><?php esc_html_e( 'Result', 'appointdash' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $recent_jobs as $job ) : ?>
								<tr>
									<td><?php echo esc_html( (string) $job->created_at_utc ); ?></td>
									<td><?php echo esc_html( (string) $job->import_type ); ?></td>
									<td><?php echo esc_html( (string) ( $job->filename ?? '—' ) ); ?></td>
									<td>
										<?php
										echo esc_html(
											sprintf(
												/* translators: 1: ok count, 2: fail count */
												__( '%1$d ok / %2$d failed', 'appointdash' ),
												(int) $job->successful_rows,
												(int) $job->failed_rows
											)
										);
										?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>
		</div>

		<div class="appointdash-card">
			<div class="appointdash-card__header"><h2><?php esc_html_e( 'WooCommerce compatibility', 'appointdash' ); ?></h2></div>
			<div class="appointdash-card__body">
				<p class="appointdash-wc-status <?php echo ! empty( $wc_status['active'] ) ? 'is-active' : 'is-inactive'; ?>">
					<span class="appointdash-status-dot <?php echo ! empty( $wc_status['active'] ) ? 'appointdash-status-dot--green' : 'appointdash-status-dot--grey'; ?>"></span>
					<?php echo ! empty( $wc_status['active'] ) ? esc_html__( 'WooCommerce detected', 'appointdash' ) : esc_html__( 'WooCommerce not detected', 'appointdash' ); ?>
				</p>
				<p class="appointdash-help"><?php echo esc_html( (string) $wc_status['message'] ); ?></p>
				<ul class="appointdash-compat-list">
					<li><?php esc_html_e( 'Namespaced PHP classes — no global WooCommerce name clashes.', 'appointdash' ); ?></li>
					<li><?php esc_html_e( 'Own database tables, REST namespace, and admin capabilities.', 'appointdash' ); ?></li>
					<li><?php esc_html_e( 'No dependency on WooCommerce cart, session, or checkout.', 'appointdash' ); ?></li>
					<li><?php esc_html_e( 'Payment hook reserved: appointdash_booking_payment_placeholder.', 'appointdash' ); ?></li>
				</ul>
			</div>
		</div>
	</div>
</div>
