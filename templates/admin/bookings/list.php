<?php
/**
 * Bookings list template.
 *
 * @var array<int,array<string,mixed>> $rows
 * @var array<string,mixed>            $filters
 * @var string                         $view
 * @var object[]                       $all_staff
 * @var object[]                       $all_services
 * @var object[]                       $all_locations
 * @var object[]                       $all_customers
 * @var array{location_staff:array<string,int[]>,location_services:array<string,int[]>,staff_services:array<string,int[]>} $relation_maps
 * @var string                         $notice
 * @var bool                           $can_manage
 * @var array{total:int,per_page:int,page:int,total_pages:int,base_args:array<string,mixed>} $pagination
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View variables are extracted into this template's scope by View::render(); they are not globals. Functions and hooks here are prefixed.

use AmtekBooking\Admin\View;
use AmtekBooking\Domain\Customer\CustomerService;

$view           = $view ?? 'active';
$is_archived    = 'archived' === $view;
$is_cancelled   = 'cancelled' === $view;
$is_rejected    = 'rejected' === $view;
$is_past        = 'past' === $view;
$is_active      = 'active' === $view;
$active_url     = admin_url( 'admin.php?page=appointdash-bookings' );
$past_url       = admin_url( 'admin.php?page=appointdash-bookings&view=past' );
$rejected_url   = admin_url( 'admin.php?page=appointdash-bookings&view=rejected' );
$cancelled_url  = admin_url( 'admin.php?page=appointdash-bookings&view=cancelled' );
$archived_url   = admin_url( 'admin.php?page=appointdash-bookings&view=archived' );
$status_options = array( 'pending', 'confirmed', 'completed' );
$all_locations  = $all_locations ?? array();
$all_customers  = $all_customers ?? array();
$relation_maps  = $relation_maps ?? array(
	'location_staff'    => array(),
	'location_services' => array(),
	'staff_services'    => array(),
);
$pagination     = $pagination ?? array(
	'total'       => count( $rows ),
	'per_page'    => 20,
	'page'        => 1,
	'total_pages' => 1,
	'base_args'   => array( 'page' => 'appointdash-bookings' ),
);
$show_status_filter = $is_active || $is_past;
$can_edit_list      = $can_manage && ( $is_active || $is_past );
$can_archive_list   = $can_manage && ( $is_active || $is_past || $is_rejected || $is_cancelled );
$show_checkboxes    = $can_archive_list;
$show_bulk          = $show_checkboxes && ! empty( $rows );

$customer_choices = array();
foreach ( $all_customers as $customer ) {
	$customer_choices[] = array(
		'value' => (string) (int) $customer->id,
		'label' => CustomerService::format_display_name( $customer ) . ' — ' . (string) $customer->email,
	);
}
$has_active_filters = ! empty( $filters['status'] ) || ! empty( $filters['staff_id'] ) || ! empty( $filters['service_id'] ) || ! empty( $filters['location_id'] ) || ! empty( $filters['customer_id'] ) || ! empty( $filters['date_from'] ) || ! empty( $filters['date_to'] ) || ! empty( $filters['reschedule_requested'] );
?>
<div class="wrap appointdash-admin-wrap">
	<?php
	View::partial(
		'page-header',
		array(
			'title'        => __( 'Bookings', 'appointdash' ),
			'subtitle'     => __( 'Manage appointments, approvals, and cancellations.', 'appointdash' ),
			'action_url'   => $can_manage ? admin_url( 'admin.php?page=appointdash-bookings&action=new' ) : null,
			'action_label' => $can_manage ? __( 'Create Booking', 'appointdash' ) : null,
		)
	);
	if ( $notice ) {
		echo '<div class="appointdash-alert appointdash-alert--success"><p>' . esc_html( $notice ) . '</p></div>';
	}
	?>

	<nav class="appointdash-tabs-nav appointdash-tabs-nav--page">
		<a href="<?php echo esc_url( $active_url ); ?>" class="appointdash-tab-link <?php echo $is_active ? 'is-active' : ''; ?>">
			<?php esc_html_e( 'Active', 'appointdash' ); ?>
		</a>
		<a href="<?php echo esc_url( $past_url ); ?>" class="appointdash-tab-link <?php echo $is_past ? 'is-active' : ''; ?>">
			<?php esc_html_e( 'Past', 'appointdash' ); ?>
		</a>
		<a href="<?php echo esc_url( $rejected_url ); ?>" class="appointdash-tab-link <?php echo $is_rejected ? 'is-active' : ''; ?>">
			<?php esc_html_e( 'Rejected', 'appointdash' ); ?>
		</a>
		<a href="<?php echo esc_url( $cancelled_url ); ?>" class="appointdash-tab-link <?php echo $is_cancelled ? 'is-active' : ''; ?>">
			<?php esc_html_e( 'Cancelled', 'appointdash' ); ?>
		</a>
		<a href="<?php echo esc_url( $archived_url ); ?>" class="appointdash-tab-link <?php echo $is_archived ? 'is-active' : ''; ?>">
			<?php esc_html_e( 'Archived', 'appointdash' ); ?>
		</a>
	</nav>

	<div class="appointdash-table-card appointdash-table-card--bookings">
		<form
			method="get"
			class="appointdash-filters"
			id="appointdash-bookings-filters"
			data-appointdash-relations="<?php echo esc_attr( wp_json_encode( $relation_maps ) ); ?>"
		>
			<input type="hidden" name="page" value="appointdash-bookings" />
			<?php if ( ! $is_active ) : ?>
				<input type="hidden" name="view" value="<?php echo esc_attr( $view ); ?>" />
			<?php endif; ?>
			<div class="appointdash-filters__row">
				<?php if ( $show_status_filter ) : ?>
					<select name="status" class="appointdash-select">
						<option value=""><?php esc_html_e( 'All statuses', 'appointdash' ); ?></option>
						<option value="on_schedule" <?php selected( $filters['status'] ?? '', 'on_schedule' ); ?>><?php esc_html_e( 'On schedule (pending + confirmed)', 'appointdash' ); ?></option>
						<?php foreach ( $status_options as $s ) : ?>
							<option value="<?php echo esc_attr( $s ); ?>" <?php selected( $filters['status'] ?? '', $s ); ?>><?php echo esc_html( ucfirst( $s ) ); ?></option>
						<?php endforeach; ?>
					</select>
					<?php if ( $is_active ) : ?>
						<label class="appointdash-filter-check">
							<input type="checkbox" name="reschedule_requested" value="1" <?php checked( ! empty( $filters['reschedule_requested'] ) ); ?> />
							<?php esc_html_e( 'Reschedule requested', 'appointdash' ); ?>
						</label>
					<?php endif; ?>
				<?php endif; ?>
				<?php if ( $can_manage ) : ?>
					<select name="location_id" id="appointdash-filter-location" class="appointdash-select appointdash-cascade-location">
						<option value=""><?php esc_html_e( 'All locations', 'appointdash' ); ?></option>
						<?php foreach ( $all_locations as $location ) : ?>
							<option value="<?php echo esc_attr( (string) $location->id ); ?>" <?php selected( $filters['location_id'] ?? 0, $location->id ); ?>><?php echo esc_html( $location->name ); ?></option>
						<?php endforeach; ?>
					</select>
					<select name="staff_id" id="appointdash-filter-staff" class="appointdash-select appointdash-cascade-staff">
						<option value=""><?php esc_html_e( 'All staff', 'appointdash' ); ?></option>
						<?php foreach ( $all_staff as $member ) : ?>
							<option value="<?php echo esc_attr( (string) $member->id ); ?>" <?php selected( $filters['staff_id'] ?? 0, $member->id ); ?>><?php echo esc_html( $member->display_name ); ?></option>
						<?php endforeach; ?>
					</select>
					<select name="service_id" id="appointdash-filter-service" class="appointdash-select appointdash-cascade-service">
						<option value=""><?php esc_html_e( 'All services', 'appointdash' ); ?></option>
						<?php foreach ( $all_services as $svc ) : ?>
							<option value="<?php echo esc_attr( (string) $svc->id ); ?>" <?php selected( $filters['service_id'] ?? 0, $svc->id ); ?>><?php echo esc_html( $svc->name ); ?></option>
						<?php endforeach; ?>
					</select>
					<div class="appointdash-filter-customer">
						<?php
						View::partial(
							'searchable-select',
							array(
								'name'        => 'customer_id',
								'id'          => 'appointdash-filter-customer',
								'selected'    => ! empty( $filters['customer_id'] ) ? (string) (int) $filters['customer_id'] : '',
								'choices'     => $customer_choices,
								'empty_label' => __( 'All customers', 'appointdash' ),
								'placeholder' => __( 'Search customer…', 'appointdash' ),
								'class'       => 'appointdash-select',
							)
						);
						?>
					</div>
				<?php endif; ?>
			</div>
			<div class="appointdash-filters__row appointdash-filters__row--dates">
				<input type="date" name="date_from" class="appointdash-input" value="<?php echo esc_attr( (string) ( $filters['date_from'] ?? '' ) ); ?>" title="<?php esc_attr_e( 'From date', 'appointdash' ); ?>" />
				<input type="date" name="date_to" class="appointdash-input" value="<?php echo esc_attr( (string) ( $filters['date_to'] ?? '' ) ); ?>" title="<?php esc_attr_e( 'To date', 'appointdash' ); ?>" />
				<button type="submit" class="button appointdash-btn-outline"><?php esc_html_e( 'Filter', 'appointdash' ); ?></button>
				<?php if ( $has_active_filters ) : ?>
					<?php
					$reset_urls = array(
						'past'      => $past_url,
						'rejected'  => $rejected_url,
						'cancelled' => $cancelled_url,
						'archived'  => $archived_url,
					);
					$reset_url = $reset_urls[ $view ] ?? $active_url;
					?>
					<a href="<?php echo esc_url( $reset_url ); ?>" class="button appointdash-btn-outline"><?php esc_html_e( 'Reset', 'appointdash' ); ?></a>
				<?php endif; ?>
			</div>
		</form>

		<?php
		$colspan = $show_checkboxes ? 11 : 10;
		$empty_message = __( 'No bookings found.', 'appointdash' );
		if ( $is_archived ) {
			$empty_message = __( 'No archived bookings found.', 'appointdash' );
		} elseif ( $is_cancelled ) {
			$empty_message = __( 'No cancelled bookings found.', 'appointdash' );
		} elseif ( $is_rejected ) {
			$empty_message = __( 'No rejected bookings found.', 'appointdash' );
		} elseif ( $is_past ) {
			$empty_message = __( 'No past bookings found.', 'appointdash' );
		}
		?>

		<?php if ( $show_checkboxes ) : ?>
			<form method="post" id="appointdash-bookings-bulk-form">
				<?php wp_nonce_field( 'appointdash_booking_action', 'appointdash_booking_nonce' ); ?>
				<input type="hidden" name="appointdash_booking_action" id="appointdash-bulk-action" value="" />
				<?php if ( ! $is_active ) : ?>
					<input type="hidden" name="appointdash_return_view" value="<?php echo esc_attr( $view ); ?>" />
				<?php endif; ?>
				<?php if ( $show_bulk ) : ?>
					<div class="appointdash-bulk-bar">
						<label class="appointdash-checkbox appointdash-bulk-bar__select-all">
							<input type="checkbox" id="appointdash-select-all-bookings" />
							<span><?php esc_html_e( 'Select all', 'appointdash' ); ?></span>
						</label>
						<div class="appointdash-bulk-bar__actions is-hidden" id="appointdash-bulk-actions">
							<?php if ( $is_active ) : ?>
								<button type="button" class="button button-primary appointdash-btn-primary" id="appointdash-bulk-approve">
									<?php esc_html_e( 'Approve selected', 'appointdash' ); ?>
								</button>
							<?php endif; ?>
							<button
								type="button"
								class="button appointdash-btn-danger appointdash-delete-trigger"
								id="appointdash-bulk-archive"
								data-confirm="<?php echo esc_attr( __( 'Archive the selected bookings? They will be moved to the Archived tab and kept in history.', 'appointdash' ) ); ?>"
							>
								<?php esc_html_e( 'Archive selected', 'appointdash' ); ?>
							</button>
						</div>
					</div>
				<?php endif; ?>

				<div class="appointdash-table-scroll">
					<table class="appointdash-table appointdash-table--bookings">
						<thead>
							<tr>
								<th class="appointdash-col-check"><span class="screen-reader-text"><?php esc_html_e( 'Select', 'appointdash' ); ?></span></th>
								<th class="appointdash-col-id"><?php esc_html_e( 'ID', 'appointdash' ); ?></th>
								<th class="appointdash-col-datetime"><?php esc_html_e( 'Date & Time', 'appointdash' ); ?></th>
								<th class="appointdash-col-service"><?php echo esc_html( \AmtekBooking\Support\Labels::singular( 'service' ) ); ?></th>
								<th class="appointdash-col-staff"><?php echo esc_html( \AmtekBooking\Support\Labels::singular( 'staff' ) ); ?></th>
								<th class="appointdash-col-customer"><?php esc_html_e( 'Customer', 'appointdash' ); ?></th>
								<th class="appointdash-col-phone"><?php esc_html_e( 'Phone', 'appointdash' ); ?></th>
								<th class="appointdash-col-note"><?php esc_html_e( 'Note', 'appointdash' ); ?></th>
								<th class="appointdash-col-status"><?php esc_html_e( 'Status', 'appointdash' ); ?></th>
								<th class="appointdash-col-payment"><?php esc_html_e( 'Payment', 'appointdash' ); ?></th>
								<th class="appointdash-col-actions"><?php esc_html_e( 'Actions', 'appointdash' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php if ( empty( $rows ) ) : ?>
								<tr class="appointdash-empty-row"><td colspan="<?php echo esc_attr( (string) $colspan ); ?>"><?php echo esc_html( $empty_message ); ?></td></tr>
							<?php else : ?>
								<?php foreach ( $rows as $row ) : ?>
									<?php
									$booking_row      = $row['booking'];
									$wants_reschedule = ! empty( $booking_row->reschedule_requested_at_utc );
									$customer_note   = trim( (string) ( $booking_row->customer_note ?? '' ) );
									?>
									<tr<?php echo $wants_reschedule ? ' class="appointdash-row--reschedule"' : ''; ?>>
										<td class="appointdash-col-check">
											<input type="checkbox" class="appointdash-booking-check" name="booking_ids[]" value="<?php echo esc_attr( (string) $booking_row->id ); ?>" />
										</td>
										<td class="appointdash-col-id"><span class="appointdash-booking-id">#<?php echo esc_html( (string) $booking_row->id ); ?></span></td>
										<td class="appointdash-col-datetime"><?php echo esc_html( (string) $row['date_time'] ); ?></td>
										<td class="appointdash-col-service"><?php echo esc_html( (string) $row['service_name'] ); ?></td>
										<td class="appointdash-col-staff"><?php echo esc_html( (string) $row['staff_name'] ); ?></td>
										<td class="appointdash-col-customer"><?php echo esc_html( (string) $row['customer_name'] ); ?></td>
										<td class="appointdash-col-phone"><?php echo esc_html( (string) ( $row['customer_phone'] ?? '—' ) ); ?></td>
										<td class="appointdash-col-note">
											<?php if ( '' !== $customer_note ) : ?>
												<span class="appointdash-note-indicator" tabindex="0" data-tooltip="<?php echo esc_attr( $customer_note ); ?>" aria-label="<?php echo esc_attr( $customer_note ); ?>">
													<span class="dashicons dashicons-format-status" aria-hidden="true"></span>
												</span>
											<?php else : ?>
												<span class="appointdash-muted">—</span>
											<?php endif; ?>
										</td>
										<td class="appointdash-col-status">
											<span class="appointdash-badge-group">
												<?php View::partial( 'status-badge', array( 'status' => (string) $booking_row->status ) ); ?>
												<?php
												?>
												<?php if ( $wants_reschedule ) : ?>
													<span class="appointdash-badge appointdash-badge--reschedule"><?php esc_html_e( 'Reschedule', 'appointdash' ); ?></span>
												<?php endif; ?>
											</span>
										</td>
										<td class="appointdash-col-payment">
											<?php
											View::partial(
												'payment-status-badge',
												array(
													'status'       => (string) ( $booking_row->payment_status ?? 'unpaid' ),
													'price_amount' => $booking_row->price_amount ?? null,
												)
											);
											?>
										</td>
										<td class="appointdash-table__actions appointdash-col-actions">
											<a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-bookings&action=view&id=' . $booking_row->id ) ); ?>" class="appointdash-action-btn" title="<?php esc_attr_e( 'View', 'appointdash' ); ?>">
												<span class="dashicons dashicons-visibility"></span>
											</a>
											<?php if ( $can_edit_list ) : ?>
												<a
													href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-bookings&action=edit&id=' . $booking_row->id ) ); ?>"
													class="appointdash-action-btn<?php
													?>"
													title="<?php esc_attr_e( 'Edit', 'appointdash' ); ?>"
													<?php
													?>
												>
													<span class="dashicons dashicons-edit"></span>
												</a>
											<?php endif; ?>
											<button
												type="button"
												class="appointdash-action-btn appointdash-action-btn--danger appointdash-delete-trigger"
												title="<?php esc_attr_e( 'Archive', 'appointdash' ); ?>"
												data-booking-id="<?php echo esc_attr( (string) $booking_row->id ); ?>"
												data-confirm="<?php echo esc_attr( __( 'Archive this booking? It will be kept in history under the Archived tab.', 'appointdash' ) ); ?>"
											>
												<span class="dashicons dashicons-trash"></span>
											</button>
										</td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				</div>
			</form>
		<?php else : ?>
			<div class="appointdash-table-scroll">
				<table class="appointdash-table appointdash-table--bookings">
					<thead>
						<tr>
							<th class="appointdash-col-id"><?php esc_html_e( 'ID', 'appointdash' ); ?></th>
							<th class="appointdash-col-datetime"><?php esc_html_e( 'Date & Time', 'appointdash' ); ?></th>
							<th class="appointdash-col-service"><?php echo esc_html( \AmtekBooking\Support\Labels::singular( 'service' ) ); ?></th>
							<th class="appointdash-col-staff"><?php echo esc_html( \AmtekBooking\Support\Labels::singular( 'staff' ) ); ?></th>
							<th class="appointdash-col-customer"><?php esc_html_e( 'Customer', 'appointdash' ); ?></th>
							<th class="appointdash-col-phone"><?php esc_html_e( 'Phone', 'appointdash' ); ?></th>
							<th class="appointdash-col-note"><?php esc_html_e( 'Note', 'appointdash' ); ?></th>
							<th class="appointdash-col-status"><?php esc_html_e( 'Status', 'appointdash' ); ?></th>
							<th class="appointdash-col-payment"><?php esc_html_e( 'Payment', 'appointdash' ); ?></th>
							<th class="appointdash-col-actions"><?php esc_html_e( 'Actions', 'appointdash' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php if ( empty( $rows ) ) : ?>
							<tr class="appointdash-empty-row"><td colspan="<?php echo esc_attr( (string) $colspan ); ?>"><?php echo esc_html( $empty_message ); ?></td></tr>
						<?php else : ?>
							<?php foreach ( $rows as $row ) : ?>
								<?php
								$booking_row      = $row['booking'];
								$wants_reschedule = ! empty( $booking_row->reschedule_requested_at_utc );
								$customer_note   = trim( (string) ( $booking_row->customer_note ?? '' ) );
								?>
								<tr<?php echo $wants_reschedule ? ' class="appointdash-row--reschedule"' : ''; ?>>
									<td class="appointdash-col-id"><span class="appointdash-booking-id">#<?php echo esc_html( (string) $booking_row->id ); ?></span></td>
									<td class="appointdash-col-datetime"><?php echo esc_html( (string) $row['date_time'] ); ?></td>
									<td class="appointdash-col-service"><?php echo esc_html( (string) $row['service_name'] ); ?></td>
									<td class="appointdash-col-staff"><?php echo esc_html( (string) $row['staff_name'] ); ?></td>
									<td class="appointdash-col-customer"><?php echo esc_html( (string) $row['customer_name'] ); ?></td>
									<td class="appointdash-col-phone"><?php echo esc_html( (string) ( $row['customer_phone'] ?? '—' ) ); ?></td>
									<td class="appointdash-col-note">
										<?php if ( '' !== $customer_note ) : ?>
											<span class="appointdash-note-indicator" tabindex="0" data-tooltip="<?php echo esc_attr( $customer_note ); ?>" aria-label="<?php echo esc_attr( $customer_note ); ?>">
												<span class="dashicons dashicons-format-status" aria-hidden="true"></span>
											</span>
										<?php else : ?>
											<span class="appointdash-muted">—</span>
										<?php endif; ?>
									</td>
									<td class="appointdash-col-status">
										<span class="appointdash-badge-group">
											<?php View::partial( 'status-badge', array( 'status' => (string) $booking_row->status ) ); ?>
											<?php
											?>
											<?php if ( $wants_reschedule ) : ?>
												<span class="appointdash-badge appointdash-badge--reschedule"><?php esc_html_e( 'Reschedule', 'appointdash' ); ?></span>
											<?php endif; ?>
										</span>
									</td>
									<td class="appointdash-col-payment">
										<?php
										View::partial(
											'payment-status-badge',
											array(
												'status'       => (string) ( $booking_row->payment_status ?? 'unpaid' ),
												'price_amount' => $booking_row->price_amount ?? null,
											)
										);
										?>
									</td>
									<td class="appointdash-table__actions appointdash-col-actions">
										<a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-bookings&action=view&id=' . $booking_row->id ) ); ?>" class="appointdash-action-btn" title="<?php esc_attr_e( 'View', 'appointdash' ); ?>">
											<span class="dashicons dashicons-visibility"></span>
										</a>
										<?php if ( $can_edit_list ) : ?>
											<a
												href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-bookings&action=edit&id=' . $booking_row->id ) ); ?>"
												class="appointdash-action-btn<?php
												?>"
												title="<?php esc_attr_e( 'Edit', 'appointdash' ); ?>"
												<?php
												?>
											>
												<span class="dashicons dashicons-edit"></span>
											</a>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>

		<?php if ( (int) $pagination['total'] > 0 ) : ?>
			<div class="appointdash-pagination">
				<p class="appointdash-pagination__summary">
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
				<?php if ( (int) $pagination['total_pages'] > 1 ) : ?>
					<div class="appointdash-pagination__links">
						<?php
						echo wp_kses_post(
							paginate_links(
								array(
									'base'      => add_query_arg( array_merge( $pagination['base_args'], array( 'paged' => '%#%' ) ), admin_url( 'admin.php' ) ),
									'format'    => '',
									'current'   => (int) $pagination['page'],
									'total'     => (int) $pagination['total_pages'],
									'prev_text' => '&laquo;',
									'next_text' => '&raquo;',
									'type'      => 'plain',
								)
							)
						);
						?>
					</div>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</div>

	<?php if ( $can_manage ) : ?>
		<form method="post" id="appointdash-single-delete-form">
			<?php wp_nonce_field( 'appointdash_booking_action', 'appointdash_booking_nonce' ); ?>
			<input type="hidden" name="appointdash_booking_action" value="delete" />
			<input type="hidden" name="booking_id" id="appointdash-single-delete-id" value="" />
			<?php if ( ! $is_active ) : ?>
				<input type="hidden" name="appointdash_return_view" value="<?php echo esc_attr( $view ); ?>" />
			<?php endif; ?>
		</form>

		<div class="appointdash-modal-overlay" id="appointdash-delete-confirm-modal">
			<div class="appointdash-modal-card">
				<p class="appointdash-modal-message" id="appointdash-delete-confirm-message"></p>
				<div class="appointdash-modal-buttons">
					<a href="#" class="button button-primary appointdash-btn-primary appointdash-btn-danger" id="appointdash-delete-confirm-yes"><?php esc_html_e( 'Yes', 'appointdash' ); ?></a>
					<button type="button" class="button appointdash-btn-outline" id="appointdash-delete-confirm-cancel"><?php esc_html_e( 'Cancel', 'appointdash' ); ?></button>
				</div>
			</div>
		</div>

		<?php
		?>
	<?php endif; ?>
</div>
