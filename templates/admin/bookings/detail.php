<?php
/**
 * Booking detail template.
 *
 * @var object      $booking
 * @var object|null $service
 * @var object|null $staff
 * @var object|null $customer
 * @var object[]    $customer_tags
 * @var object[]    $status_log
 * @var string      $date_time
 * @var string      $reschedule_requested_at
 * @var string      $proposed_date_time
 * @var string      $notice
 * @var bool        $can_manage
 * @var bool        $can_lifecycle
 * @var string      $timezone
 * @var object[]    $payments
 * @var float       $remaining_balance
 * @var string      $payment_link
 * @var array<string,string> $available_gateways
 * @var int         $group_capacity
 * @var array<int,array{booking:object,customer:object|null,seats:int}> $group_roster
 * @var int         $group_seats_taken
 * @var int         $group_seats_left
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$pay_links_installed = $pay_links_installed ?? false;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View variables are extracted into this template's scope by View::render(); they are not globals. Functions and hooks here are prefixed.

use AmtekBooking\Admin\View;
use AmtekBooking\Domain\Customer\CustomerService;
use AmtekBooking\Support\DateTime as DateTimeHelper;

$can_manage    = ! empty( $can_manage );
$can_lifecycle = ! empty( $can_lifecycle ) || $can_manage;

$has_reschedule      = ! empty( $booking->reschedule_requested_at_utc );
$timezone            = $timezone ?? 'UTC';
$payments            = $payments ?? array();
$remaining_balance   = (float) ( $remaining_balance ?? 0.0 );
$payment_link        = (string) ( $payment_link ?? '' );
$available_gateways  = $available_gateways ?? array();
$group_capacity      = (int) ( $group_capacity ?? 1 );
$group_roster        = $group_roster ?? array();
$group_seats_taken   = (int) ( $group_seats_taken ?? count( $group_roster ) );
$group_seats_left    = (int) ( $group_seats_left ?? 0 );
?>
<div class="wrap appointdash-admin-wrap">
	<?php
	View::partial(
		'page-header',
		array(
			'title'      => sprintf(
				/* translators: %d: booking ID */
				__( 'Booking #%d', 'appointdash' ),
				(int) $booking->id
			),
			'subtitle'   => __( 'Appointment details and actions.', 'appointdash' ),
			'back_url'   => admin_url( 'admin.php?page=appointdash-bookings' ),
			'back_label' => __( 'Back to bookings', 'appointdash' ),
		)
	);
	if ( $notice ) {
		echo '<div class="appointdash-alert appointdash-alert--success"><p>' . esc_html( $notice ) . '</p></div>';
	}
	?>

	<div class="appointdash-detail-layout">
		<div class="appointdash-detail-stack">
			<div class="appointdash-card">
				<div class="appointdash-card__header">
					<h2><?php esc_html_e( 'Details', 'appointdash' ); ?></h2>
					<div class="appointdash-card__header-badges">
						<?php View::partial( 'status-badge', array( 'status' => (string) $booking->status ) ); ?>
						<?php if ( $has_reschedule ) : ?>
							<span class="appointdash-badge appointdash-badge--reschedule"><?php esc_html_e( 'Reschedule pending', 'appointdash' ); ?></span>
						<?php endif; ?>
					</div>
				</div>
				<div class="appointdash-card__body">
					<table class="appointdash-detail-table">
						<tr><th><?php esc_html_e( 'Date & Time', 'appointdash' ); ?></th><td><?php echo esc_html( $date_time ); ?></td></tr>
						<tr><th><?php echo esc_html( \AmtekBooking\Support\Labels::singular( 'service' ) ); ?></th><td><?php echo esc_html( $service ? $service->name : '—' ); ?></td></tr>
						<tr><th><?php echo esc_html( \AmtekBooking\Support\Labels::singular( 'staff' ) ); ?></th><td><?php echo esc_html( $staff ? $staff->display_name : '—' ); ?></td></tr>
						<tr><th><?php esc_html_e( 'Customer', 'appointdash' ); ?></th><td><?php echo esc_html( CustomerService::format_display_name( $customer ) ); ?></td></tr>
						<?php if ( $customer ) : ?>
							<tr><th><?php esc_html_e( 'Email', 'appointdash' ); ?></th><td><?php echo esc_html( $customer->email ); ?></td></tr>
							<tr><th><?php esc_html_e( 'Phone', 'appointdash' ); ?></th><td><?php echo esc_html( ! empty( $customer->phone ) ? (string) $customer->phone : '—' ); ?></td></tr>
							<?php if ( ! empty( $customer_tags ) ) : ?>
								<tr>
									<th><?php esc_html_e( 'Tags', 'appointdash' ); ?></th>
									<td>
										<span class="appointdash-tag-list">
											<?php foreach ( $customer_tags as $tag ) : ?>
												<span class="appointdash-tag-chip" <?php echo ! empty( $tag->color ) ? 'style="--appointdash-tag-color:' . esc_attr( (string) $tag->color ) . '"' : ''; ?>>
													<?php echo esc_html( (string) $tag->name ); ?>
												</span>
											<?php endforeach; ?>
										</span>
									</td>
								</tr>
							<?php endif; ?>
						<?php endif; ?>
						<?php if ( max( 1, (int) ( $booking->seats ?? 1 ) ) > 1 ) : ?>
							<tr><th><?php esc_html_e( 'Places', 'appointdash' ); ?></th><td><?php echo esc_html( (string) (int) $booking->seats ); ?></td></tr>
						<?php endif; ?>
						<?php
						?>
						<?php if ( $booking->customer_note ) : ?>
							<tr><th><?php esc_html_e( 'Customer note', 'appointdash' ); ?></th><td><?php echo esc_html( (string) $booking->customer_note ); ?></td></tr>
						<?php endif; ?>
						<?php if ( $booking->admin_note ) : ?>
							<tr><th><?php esc_html_e( 'Admin note', 'appointdash' ); ?></th><td><?php echo esc_html( (string) $booking->admin_note ); ?></td></tr>
						<?php endif; ?>
						<?php
						?>
						<?php
						?>
					</table>
				</div>
			</div>

			<?php
			?>

			<?php if ( $group_capacity > 1 ) : ?>
				<div class="appointdash-card">
					<div class="appointdash-card__header">
						<h2><?php esc_html_e( 'Session roster', 'appointdash' ); ?></h2>
						<span class="appointdash-meta">
							<?php
							echo esc_html(
								sprintf(
									/* translators: 1: places taken, 2: total places in the session */
									__( '%1$d of %2$d places taken', 'appointdash' ),
									(int) $group_seats_taken,
									(int) $group_capacity
								)
							);
							?>
						</span>
					</div>
					<div class="appointdash-card__body appointdash-card__body--flush">
						<table class="appointdash-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Customer', 'appointdash' ); ?></th>
									<th><?php esc_html_e( 'Places', 'appointdash' ); ?></th>
									<th><?php esc_html_e( 'Contact', 'appointdash' ); ?></th>
									<th><?php esc_html_e( 'Status', 'appointdash' ); ?></th>
									<th></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $group_roster as $seat ) : ?>
									<?php
									$seat_booking  = $seat['booking'];
									$seat_customer = $seat['customer'];
									$seat_name     = $seat_customer
										? trim( (string) $seat_customer->first_name . ' ' . (string) ( $seat_customer->last_name ?? '' ) )
										: __( 'Unknown customer', 'appointdash' );
									?>
									<tr<?php echo (int) $seat_booking->id === (int) $booking->id ? ' class="is-current"' : ''; ?>>
										<td><?php echo esc_html( $seat_name ); ?></td>
										<td><?php echo esc_html( (string) max( 1, (int) ( $seat['seats'] ?? 1 ) ) ); ?></td>
										<td>
											<?php if ( $seat_customer ) : ?>
												<div><?php echo esc_html( (string) $seat_customer->email ); ?></div>
												<?php if ( ! empty( $seat_customer->phone ) ) : ?>
													<div class="appointdash-meta"><?php echo esc_html( (string) $seat_customer->phone ); ?></div>
												<?php endif; ?>
											<?php else : ?>
												<span class="appointdash-meta">&mdash;</span>
											<?php endif; ?>
										</td>
										<td><?php View::partial( 'status-badge', array( 'status' => (string) $seat_booking->status ) ); ?></td>
										<td>
											<?php if ( (int) $seat_booking->id !== (int) $booking->id ) : ?>
												<a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-bookings&action=view&id=' . (int) $seat_booking->id ) ); ?>"><?php esc_html_e( 'View', 'appointdash' ); ?></a>
											<?php else : ?>
												<span class="appointdash-meta"><?php esc_html_e( 'Current', 'appointdash' ); ?></span>
											<?php endif; ?>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
					<div class="appointdash-card__body">
						<p class="appointdash-help"><?php esc_html_e( 'Each place is its own booking. Cancelling or rescheduling one attendee frees their place and leaves the rest of the session untouched.', 'appointdash' ); ?></p>
					</div>
				</div>
			<?php endif; ?>

			<?php if ( $has_reschedule ) : ?>
				<div class="appointdash-card appointdash-card--reschedule">
					<div class="appointdash-card__header">
						<h2><?php esc_html_e( 'Reschedule request', 'appointdash' ); ?></h2>
					</div>
					<div class="appointdash-card__body">
						<div class="appointdash-reschedule-compare">
							<div class="appointdash-reschedule-compare__col">
								<span class="appointdash-reschedule-compare__label"><?php esc_html_e( 'Current', 'appointdash' ); ?></span>
								<strong class="appointdash-reschedule-compare__value"><?php echo esc_html( $date_time ); ?></strong>
							</div>
							<div class="appointdash-reschedule-compare__arrow" aria-hidden="true">→</div>
							<div class="appointdash-reschedule-compare__col">
								<span class="appointdash-reschedule-compare__label"><?php esc_html_e( 'Requested', 'appointdash' ); ?></span>
								<strong class="appointdash-reschedule-compare__value">
									<?php echo esc_html( $proposed_date_time ?: '—' ); ?>
								</strong>
							</div>
						</div>
						<?php if ( ! empty( $reschedule_requested_at ) ) : ?>
							<p class="appointdash-help" style="margin:12px 0 0;">
								<?php
								echo esc_html(
									sprintf(
										/* translators: %s: local date/time */
										__( 'Requested on %s', 'appointdash' ),
										$reschedule_requested_at
									)
								);
								?>
							</p>
						<?php endif; ?>
						<?php if ( $can_lifecycle && ! empty( $booking->proposed_starts_at_utc ) ) : ?>
							<div class="appointdash-actions-row" style="margin-top:16px;gap:8px;">
								<form method="post" style="display:inline;">
									<?php wp_nonce_field( 'appointdash_booking_action', 'appointdash_booking_nonce' ); ?>
									<input type="hidden" name="booking_id" value="<?php echo esc_attr( (string) $booking->id ); ?>" />
									<input type="hidden" name="appointdash_booking_action" value="approve_reschedule" />
									<button type="submit" class="button button-primary appointdash-btn-primary"><?php esc_html_e( 'Approve reschedule', 'appointdash' ); ?></button>
								</form>
								<form method="post" style="display:inline;">
									<?php wp_nonce_field( 'appointdash_booking_action', 'appointdash_booking_nonce' ); ?>
									<input type="hidden" name="booking_id" value="<?php echo esc_attr( (string) $booking->id ); ?>" />
									<input type="hidden" name="appointdash_booking_action" value="reject_reschedule" />
									<button type="submit" class="button appointdash-btn-outline"><?php esc_html_e( 'Reject', 'appointdash' ); ?></button>
								</form>
							</div>
						<?php elseif ( $can_lifecycle ) : ?>
							<p class="appointdash-help" style="margin-top:12px;">
								<?php esc_html_e( 'No proposed time was submitted. Edit the booking to choose a new date and time.', 'appointdash' ); ?>
							</p>
						<?php endif; ?>
					</div>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $status_log ) ) : ?>
				<div class="appointdash-card">
					<div class="appointdash-card__header"><h2><?php esc_html_e( 'Status history', 'appointdash' ); ?></h2></div>
					<div class="appointdash-card__body appointdash-card__body--flush">
						<table class="appointdash-table">
							<thead><tr><th><?php esc_html_e( 'Date', 'appointdash' ); ?></th><th><?php esc_html_e( 'Change', 'appointdash' ); ?></th><th><?php esc_html_e( 'Note', 'appointdash' ); ?></th></tr></thead>
							<tbody>
								<?php foreach ( $status_log as $entry ) : ?>
									<tr>
										<td><?php echo esc_html( (string) $entry->created_at_utc ); ?></td>
										<td><?php echo esc_html( ( $entry->old_status ?: '—' ) . ' → ' . $entry->new_status ); ?></td>
										<td><?php echo esc_html( (string) ( $entry->note ?? '' ) ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</div>
			<?php endif; ?>
		</div>

		<div class="appointdash-detail-stack">
			<?php
			$can_cancel_booking = $can_lifecycle && in_array( (string) $booking->status, array( 'pending', 'confirmed' ), true );
			$show_manage_card   = $can_lifecycle && 'archived' !== (string) $booking->status;
			$show_pending_card  = $can_lifecycle && 'pending' === (string) $booking->status;
			?>

			<?php if ( $show_pending_card ) : ?>
				<div class="appointdash-card">
					<div class="appointdash-card__header"><h2><?php esc_html_e( 'Review', 'appointdash' ); ?></h2></div>
					<div class="appointdash-card__body appointdash-detail-side-actions">
						<?php if ( 'pending' === (string) $booking->status ) : ?>
							<form method="post">
								<?php wp_nonce_field( 'appointdash_booking_action', 'appointdash_booking_nonce' ); ?>
								<input type="hidden" name="booking_id" value="<?php echo esc_attr( (string) $booking->id ); ?>" />
								<input type="hidden" name="appointdash_booking_action" value="approve" />
								<button type="submit" class="button button-primary appointdash-btn-primary appointdash-btn-block"><?php esc_html_e( 'Approve', 'appointdash' ); ?></button>
							</form>
							<form method="post" class="appointdash-detail-side-reject">
								<?php wp_nonce_field( 'appointdash_booking_action', 'appointdash_booking_nonce' ); ?>
								<input type="hidden" name="booking_id" value="<?php echo esc_attr( (string) $booking->id ); ?>" />
								<input type="hidden" name="appointdash_booking_action" value="reject" />
								<input type="text" name="reject_note" class="appointdash-input" placeholder="<?php esc_attr_e( 'Rejection note (optional)', 'appointdash' ); ?>" />
								<button type="submit" class="button appointdash-btn-outline appointdash-btn-block"><?php esc_html_e( 'Reject', 'appointdash' ); ?></button>
							</form>
						<?php endif; ?>

						<?php
						?>
					</div>
				</div>
			<?php endif; ?>

			<?php if ( $show_manage_card ) : ?>
				<div class="appointdash-card">
					<div class="appointdash-card__header"><h2><?php esc_html_e( 'Manage booking', 'appointdash' ); ?></h2></div>
					<div class="appointdash-card__body appointdash-detail-side-actions">
						<a
							href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-bookings&action=edit&id=' . (int) $booking->id ) ); ?>"
							class="button appointdash-btn-outline appointdash-btn-block<?php
							?>"
							<?php
							?>
						><?php esc_html_e( 'Edit booking details', 'appointdash' ); ?></a>

						<?php if ( $can_cancel_booking ) : ?>
							<p class="appointdash-help" style="margin:0;">
								<?php esc_html_e( 'Cancel this appointment if it should not take place.', 'appointdash' ); ?>
							</p>
							<form method="post">
								<?php wp_nonce_field( 'appointdash_booking_action', 'appointdash_booking_nonce' ); ?>
								<input type="hidden" name="booking_id" value="<?php echo esc_attr( (string) $booking->id ); ?>" />
								<input type="hidden" name="appointdash_booking_action" value="cancel" />
								<button
									type="button"
									class="button appointdash-btn-outline appointdash-btn-block appointdash-delete-trigger"
									data-confirm="<?php echo esc_attr( __( 'Cancel this booking?', 'appointdash' ) ); ?>"
								><?php esc_html_e( 'Cancel booking', 'appointdash' ); ?></button>
							</form>
						<?php endif; ?>

						<?php
						?>
					</div>
				</div>
			<?php endif; ?>

			<?php
			?>

			<?php
			$paid_total     = (float) ( $paid_total ?? 0 );
			$refunded_total = (float) ( $refunded_total ?? 0 );
			$net_paid       = $paid_total - $refunded_total;
			$has_refundable = $net_paid > 0.01;
			$has_due        = ( (float) ( $booking->price_amount ?? 0 ) - $net_paid ) > 0.01;
			$gateway_refunds_installed = ! empty( $gateway_refunds_installed );
			?>
			<?php if ( $can_manage && 'archived' !== (string) $booking->status ) : ?>
				<div class="appointdash-card">
					<div class="appointdash-card__header"><h2><?php esc_html_e( 'Payment', 'appointdash' ); ?></h2></div>
					<div class="appointdash-card__body appointdash-detail-side-actions">
						<p class="appointdash-help" style="margin-top:0;">
							<?php
							echo esc_html(
								sprintf(
									/* translators: %s: payment status */
									__( 'Status: %s', 'appointdash' ),
									ucwords( str_replace( '_', ' ', (string) $booking->payment_status ) )
								)
							);
							?>
						</p>

						<?php if ( $remaining_balance > 0.01 ) : ?>
							<p class="appointdash-help" style="margin:0 0 12px;">
								<?php
								echo esc_html(
									sprintf(
										/* translators: 1: remaining balance, 2: currency */
										__( 'Remaining balance: %1$s %2$s', 'appointdash' ),
										number_format( $remaining_balance, 2 ),
										(string) ( $booking->price_currency ?? '' )
									)
								);
								?>
							</p>
						<?php endif; ?>

						<?php if ( '' !== $payment_link ) : ?>
							<div class="appointdash-alert appointdash-alert--success" style="margin:0 0 12px;flex-direction:column;align-items:stretch;">
								<p style="margin:0 0 8px;"><?php esc_html_e( 'Send this link to the customer to complete payment:', 'appointdash' ); ?></p>
								<input
									type="text"
									readonly
									id="appointdash-payment-link-input"
									class="appointdash-input"
									style="width:100%;margin-bottom:8px;"
									value="<?php echo esc_attr( $payment_link ); ?>"
									onclick="this.select();"
								/>
								<div style="display:flex;gap:8px;flex-wrap:wrap;">
									<button
										type="button"
										class="button appointdash-btn-outline appointdash-copy-payment-link"
										data-copy-target="appointdash-payment-link-input"
										style="flex:1;white-space:nowrap;"
									><?php esc_html_e( 'Copy', 'appointdash' ); ?></button>
									<a
										href="<?php echo esc_url( $payment_link ); ?>"
										target="_blank"
										rel="noopener"
										class="button appointdash-btn-outline"
										style="flex:1;white-space:nowrap;text-align:center;"
									><?php esc_html_e( 'Open link', 'appointdash' ); ?></a>
								</div>
							</div>
							<?php /* Copy script enqueued via BookingsPage::render_detail() → wp_add_inline_script( 'appointdash-admin' ). */ ?>
						<?php endif; ?>

						<?php
						?>

						<?php if ( ! empty( $payments ) ) : ?>
							<ul style="margin:0 0 12px;padding-left:18px;">
								<?php
								?>
								<?php foreach ( $payments as $payment ) : ?>
									<li>
										<?php
										echo esc_html(
											sprintf(
												/* translators: 1: type, 2: gateway, 3: amount, 4: currency, 5: status */
												__( '%1$s via %2$s — %3$s %4$s (%5$s)', 'appointdash' ),
												ucfirst( (string) $payment->type ),
												ucfirst( (string) $payment->gateway ),
												number_format( (float) $payment->amount, 2 ),
												(string) $payment->currency,
												(string) $payment->status
											)
										);
										?>
										<?php
										?>
										<?php
										$refundable_gateway = 'stripe' === (string) $payment->gateway;
										$refundable_status  = in_array( (string) $payment->status, array( 'succeeded', 'partially_refunded' ), true );
										if ( $gateway_refunds_installed && $refundable_gateway && $refundable_status && 'refund' !== (string) $payment->type ) :
											?>
											— <form method="post" style="display:inline;">
												<?php wp_nonce_field( 'appointdash_booking_action', 'appointdash_booking_nonce' ); ?>
												<input type="hidden" name="booking_id" value="<?php echo esc_attr( (string) $booking->id ); ?>" />
												<input type="hidden" name="payment_id" value="<?php echo esc_attr( (string) $payment->id ); ?>" />
												<input type="hidden" name="appointdash_booking_action" value="refund_payment" />
												<button
													type="button"
													class="button-link appointdash-delete-trigger"
													data-confirm="<?php echo esc_attr( __( 'Issue a full refund through the payment gateway for this capture?', 'appointdash' ) ); ?>"
												><?php esc_html_e( 'Refund via gateway', 'appointdash' ); ?></button>
											</form>
										<?php endif; ?>
									</li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>

						<?php if ( $has_due ) : ?>
							<form method="post">
								<?php wp_nonce_field( 'appointdash_booking_action', 'appointdash_booking_nonce' ); ?>
								<input type="hidden" name="booking_id" value="<?php echo esc_attr( (string) $booking->id ); ?>" />
								<input type="hidden" name="appointdash_booking_action" value="mark_paid" />
								<button type="submit" class="button button-primary appointdash-btn-primary appointdash-btn-block"><?php esc_html_e( 'Mark as paid', 'appointdash' ); ?></button>
							</form>
						<?php endif; ?>

						<?php if ( $has_refundable ) : ?>
							<form method="post">
								<?php wp_nonce_field( 'appointdash_booking_action', 'appointdash_booking_nonce' ); ?>
								<input type="hidden" name="booking_id" value="<?php echo esc_attr( (string) $booking->id ); ?>" />
								<input type="hidden" name="appointdash_booking_action" value="mark_refunded" />
								<button
									type="button"
									class="button appointdash-btn-outline appointdash-btn-block appointdash-delete-trigger"
									data-confirm="<?php echo esc_attr( __( 'Mark this booking as refunded? This is a local status update only — it does not contact the payment gateway.', 'appointdash' ) ); ?>"
								><?php esc_html_e( 'Mark as refunded', 'appointdash' ); ?></button>
							</form>
						<?php endif; ?>

						<?php if ( ! $has_due && ! $has_refundable && empty( $payments ) ) : ?>
							<p class="appointdash-help" style="margin:0;"><?php esc_html_e( 'No payment due on this booking.', 'appointdash' ); ?></p>
						<?php endif; ?>
					</div>
				</div>
			<?php endif; ?>

			<?php if ( $can_manage && 'archived' !== $booking->status ) : ?>
				<div class="appointdash-card appointdash-card--danger">
					<div class="appointdash-card__header"><h2><?php esc_html_e( 'Danger zone', 'appointdash' ); ?></h2></div>
					<div class="appointdash-card__body">
						<p class="appointdash-help" style="margin-top:0;margin-bottom:12px;"><?php esc_html_e( 'Archive this booking to remove it from the active list. History is kept under the Archived tab.', 'appointdash' ); ?></p>
						<form method="post" id="appointdash-delete-booking-form">
							<?php wp_nonce_field( 'appointdash_booking_action', 'appointdash_booking_nonce' ); ?>
							<input type="hidden" name="booking_id" value="<?php echo esc_attr( (string) $booking->id ); ?>" />
							<input type="hidden" name="appointdash_booking_action" value="delete" />
							<button
								type="button"
								class="button appointdash-btn-danger appointdash-btn-block appointdash-delete-trigger"
								data-confirm="<?php echo esc_attr( __( 'Archive this booking? It will be kept in history under the Archived tab.', 'appointdash' ) ); ?>"
							><?php esc_html_e( 'Archive booking', 'appointdash' ); ?></button>
						</form>
					</div>
				</div>
			<?php endif; ?>
		</div>
	</div>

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
</div>
