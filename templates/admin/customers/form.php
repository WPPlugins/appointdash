<?php
/**
 * Customer add/edit template.
 *
 * @var string        $action
 * @var object|null   $item
 * @var string[]      $timezones
 * @var object[]      $bookings
 * @var array<int,string> $staff_map
 * @var array<int,string> $service_map
 * @var object[]      $all_tags
 * @var int[]         $selected_tag_ids
 * @var int           $booking_count
 * @var string        $timezone_display
 * @var string        $notice
 * @var string[]      $errors
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View variables are extracted into this template's scope by View::render(); they are not globals. Functions and hooks here are prefixed.

use AmtekBooking\Admin\View;
use AmtekBooking\Support\DateTime as DateTimeHelper;

$is_edit  = 'edit' === $action && $item;
$timezone = $is_edit ? (string) ( $item->timezone ?? '' ) : (string) $timezone_display;
$confirm   = $booking_count > 0
	? sprintf(
		/* translators: %d: number of bookings */
		__( 'Delete this customer and all of their bookings (%d)? This cannot be undone.', 'appointdash' ),
		$booking_count
	)
	: __( 'Delete this customer? This cannot be undone.', 'appointdash' );
?>
<div class="wrap appointdash-admin-wrap">
	<?php
	View::partial(
		'page-header',
		array(
			'title'      => $is_edit ? __( 'Edit Customer', 'appointdash' ) : __( 'Add Customer', 'appointdash' ),
			'subtitle'   => __( 'Profile details, login email, and admin-only notes.', 'appointdash' ),
			'back_url'   => admin_url( 'admin.php?page=appointdash-customers' ),
			'back_label' => __( 'All customers', 'appointdash' ),
		)
	);
	View::partial( 'notices', compact( 'notice', 'errors' ) );
	?>

	<form method="post" class="appointdash-form" id="appointdash-customer-form">
		<?php wp_nonce_field( 'appointdash_customer_save', 'appointdash_customer_nonce' ); ?>
		<input type="hidden" name="appointdash_customer_save" value="1" />
		<input type="hidden" name="customer_id" value="<?php echo esc_attr( $is_edit ? (string) $item->id : '0' ); ?>" />

		<div class="appointdash-layout">
			<div class="appointdash-layout__main">
				<div class="appointdash-card">
					<div class="appointdash-card__header"><h2><?php esc_html_e( 'Customer details', 'appointdash' ); ?></h2></div>
					<div class="appointdash-card__body">
						<div class="appointdash-field-row">
							<div class="appointdash-field">
								<label for="first_name"><?php esc_html_e( 'First name', 'appointdash' ); ?> <span class="appointdash-required">*</span></label>
								<input name="first_name" id="first_name" type="text" class="appointdash-input appointdash-input--lg" value="<?php echo esc_attr( $is_edit ? (string) $item->first_name : '' ); ?>" required />
							</div>
							<div class="appointdash-field">
								<label for="last_name"><?php esc_html_e( 'Last name', 'appointdash' ); ?></label>
								<input name="last_name" id="last_name" type="text" class="appointdash-input appointdash-input--lg" value="<?php echo esc_attr( $is_edit ? (string) ( $item->last_name ?? '' ) : '' ); ?>" />
							</div>
						</div>

						<div class="appointdash-field-row">
							<div class="appointdash-field">
								<label for="email"><?php esc_html_e( 'Email', 'appointdash' ); ?> <span class="appointdash-required">*</span></label>
								<input name="email" id="email" type="email" class="appointdash-input" value="<?php echo esc_attr( $is_edit ? (string) $item->email : '' ); ?>" required />
								<p class="appointdash-help"><?php esc_html_e( 'Used for login and booking emails.', 'appointdash' ); ?></p>
							</div>
							<div class="appointdash-field">
								<label for="phone"><?php esc_html_e( 'Phone', 'appointdash' ); ?> <span class="appointdash-required">*</span></label>
								<input name="phone" id="phone" type="text" class="appointdash-input" value="<?php echo esc_attr( $is_edit ? (string) ( $item->phone ?? '' ) : '' ); ?>" required />
							</div>
						</div>

						<div class="appointdash-field-row">
							<div class="appointdash-field">
								<label for="timezone"><?php esc_html_e( 'Timezone', 'appointdash' ); ?></label>
								<?php
								View::partial(
									'timezone-select',
									array(
										'name'        => 'timezone',
										'id'          => 'timezone',
										'selected'    => $timezone,
										'timezones'   => $timezones,
										'empty_label' => $is_edit ? __( 'Use business default', 'appointdash' ) : null,
										'required'    => ! $is_edit,
									)
								);
								?>
								<?php if ( ! $is_edit ) : ?>
									<p class="appointdash-help"><?php esc_html_e( 'Pre-selected from the plugin default timezone.', 'appointdash' ); ?></p>
								<?php endif; ?>
							</div>
							<div class="appointdash-field">
								<label for="password">
									<?php echo $is_edit ? esc_html__( 'New password', 'appointdash' ) : esc_html__( 'Password', 'appointdash' ); ?>
								</label>
								<input name="password" id="password" type="password" class="appointdash-input" autocomplete="new-password" />
								<p class="appointdash-help">
									<?php
									echo $is_edit
										? esc_html__( 'Leave blank to keep the current password.', 'appointdash' )
										: esc_html__( 'Optional. Leave blank and use the account setup email so the customer chooses their own password.', 'appointdash' );
									?>
								</p>
							</div>
						</div>

						<?php if ( ! $is_edit ) : ?>
							<div class="appointdash-field">
								<label class="appointdash-checkbox">
									<input type="checkbox" name="send_account_email" value="1" checked />
									<span><?php esc_html_e( 'Send account setup email', 'appointdash' ); ?></span>
								</label>
								<p class="appointdash-help">
									<?php esc_html_e( 'Sends the “Customer account setup” email (Settings → Email templates) with a link for the customer to set their password.', 'appointdash' ); ?>
								</p>
							</div>
						<?php endif; ?>

						<div class="appointdash-field">
							<label for="notes"><?php esc_html_e( 'Admin notes', 'appointdash' ); ?></label>
							<textarea name="notes" id="notes" class="appointdash-textarea" rows="4"><?php echo esc_textarea( $is_edit ? (string) ( $item->notes ?? '' ) : '' ); ?></textarea>
							<p class="appointdash-help"><?php esc_html_e( 'Internal only — never shown to the customer.', 'appointdash' ); ?></p>
						</div>

						<div class="appointdash-field">
							<span class="appointdash-label"><?php esc_html_e( 'Tags', 'appointdash' ); ?></span>
							<?php if ( empty( $all_tags ) ) : ?>
								<p class="appointdash-help" style="margin-top: 0;">
									<?php
									printf(
										/* translators: %s: link to tags page */
										esc_html__( 'No tags yet. %s', 'appointdash' ),
										'<a href="' . esc_url( admin_url( 'admin.php?page=appointdash-customer-tags&action=add' ) ) . '">' . esc_html__( 'Create a tag', 'appointdash' ) . '</a>'
									);
									?>
								</p>
							<?php else : ?>
								<div class="appointdash-tag-checkboxes">
									<?php foreach ( $all_tags as $tag ) : ?>
										<label class="appointdash-checkbox appointdash-tag-checkbox">
											<input
												type="checkbox"
												name="tag_ids[]"
												value="<?php echo esc_attr( (string) $tag->id ); ?>"
												<?php checked( in_array( (int) $tag->id, $selected_tag_ids ?? array(), true ) ); ?>
											/>
											<span class="appointdash-tag-chip" <?php echo ! empty( $tag->color ) ? 'style="--appointdash-tag-color:' . esc_attr( (string) $tag->color ) . '"' : ''; ?>>
												<?php echo esc_html( (string) $tag->name ); ?>
											</span>
										</label>
									<?php endforeach; ?>
								</div>
								<p class="appointdash-help"><?php esc_html_e( 'Admin only — not shown in the public booking UI.', 'appointdash' ); ?></p>
							<?php endif; ?>
						</div>
					</div>
				</div>

				<?php if ( $is_edit ) : ?>
					<div class="appointdash-card" style="margin-top: 24px;">
						<div class="appointdash-card__header">
							<h2>
								<?php
								printf(
									/* translators: %d: booking count */
									esc_html__( 'Bookings (%d)', 'appointdash' ),
									(int) $booking_count
								);
								?>
							</h2>
						</div>
						<div class="appointdash-card__body">
							<?php if ( empty( $bookings ) ) : ?>
								<p class="appointdash-muted"><?php esc_html_e( 'This customer has no bookings yet.', 'appointdash' ); ?></p>
							<?php else : ?>
								<table class="appointdash-table">
									<thead>
										<tr>
											<th><?php esc_html_e( 'Date & Time', 'appointdash' ); ?></th>
											<th><?php esc_html_e( 'Service', 'appointdash' ); ?></th>
											<th><?php echo esc_html( \AmtekBooking\Support\Labels::singular( 'staff' ) ); ?></th>
											<th><?php esc_html_e( 'Status', 'appointdash' ); ?></th>
											<th><?php esc_html_e( 'Actions', 'appointdash' ); ?></th>
										</tr>
									</thead>
									<tbody>
										<?php foreach ( $bookings as $booking ) : ?>
											<?php
											$display_tz = (string) ( $booking->customer_timezone ?: $timezone_display );
											$local      = DateTimeHelper::utc_to_local( (string) $booking->starts_at_utc, $display_tz );
											?>
											<tr>
												<td><?php echo esc_html( $local ); ?></td>
												<td><?php echo esc_html( $service_map[ (int) $booking->service_id ] ?? '—' ); ?></td>
												<td><?php echo esc_html( $staff_map[ (int) $booking->staff_id ] ?? '—' ); ?></td>
												<td><span class="appointdash-badge appointdash-badge--<?php echo esc_attr( (string) $booking->status ); ?>"><?php echo esc_html( ucfirst( (string) $booking->status ) ); ?></span></td>
												<td>
													<a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-bookings&action=view&id=' . (int) $booking->id ) ); ?>">
														<?php esc_html_e( 'View', 'appointdash' ); ?>
													</a>
												</td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
							<?php endif; ?>
						</div>
					</div>
				<?php endif; ?>
			</div>

			<div class="appointdash-layout__side">
				<div class="appointdash-card">
					<div class="appointdash-card__header"><h2><?php esc_html_e( 'Account', 'appointdash' ); ?></h2></div>
					<div class="appointdash-card__body">
						<div class="appointdash-field">
							<label for="status"><?php esc_html_e( 'Status', 'appointdash' ); ?></label>
							<select name="status" id="status" class="appointdash-select">
								<option value="active" <?php selected( ! $is_edit || 'active' === $item->status ); ?>><?php esc_html_e( 'Active', 'appointdash' ); ?></option>
								<option value="blocked" <?php selected( $is_edit && 'blocked' === $item->status ); ?>><?php esc_html_e( 'Blocked', 'appointdash' ); ?></option>
							</select>
							<p class="appointdash-help"><?php esc_html_e( 'Blocked customers keep their history but should not book.', 'appointdash' ); ?></p>
						</div>
						<button type="submit" class="button button-primary appointdash-btn-primary appointdash-btn-block">
							<?php echo $is_edit ? esc_html__( 'Update Customer', 'appointdash' ) : esc_html__( 'Create Customer', 'appointdash' ); ?>
						</button>
						<?php if ( $is_edit ) : ?>
							<p class="appointdash-help" style="margin-top: 14px; margin-bottom: 8px;">
								<?php esc_html_e( 'Need them to choose a password again?', 'appointdash' ); ?>
							</p>
							<a
								class="button appointdash-btn-outline appointdash-btn-block"
								href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=appointdash-customers&action=send_password_email&id=' . (int) $item->id ), 'appointdash_send_password_email_' . (int) $item->id ) ); ?>"
							>
								<?php esc_html_e( 'Send password reset email', 'appointdash' ); ?>
							</a>
							<p class="appointdash-help"><?php esc_html_e( 'Uses WordPress’s default lost-password email.', 'appointdash' ); ?></p>
						<?php endif; ?>
					</div>
				</div>

				<?php if ( $is_edit ) : ?>
					<div class="appointdash-card appointdash-card--danger" style="margin-top: 16px;">
						<div class="appointdash-card__header"><h2><?php esc_html_e( 'Danger zone', 'appointdash' ); ?></h2></div>
						<div class="appointdash-card__body">
							<p class="appointdash-help" style="margin-top: 0; margin-bottom: 12px;">
								<?php
								if ( $booking_count > 0 ) {
									printf(
										/* translators: %d: booking count */
										esc_html__( 'Deleting removes this customer and permanently deletes %d related booking(s).', 'appointdash' ),
										(int) $booking_count
									);
								} else {
									esc_html_e( 'Deleting permanently removes this customer account.', 'appointdash' );
								}
								?>
							</p>
							<a
								class="button appointdash-btn-danger appointdash-delete-trigger"
								href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=appointdash-customers&action=delete&id=' . (int) $item->id ), 'appointdash_delete_customer_' . (int) $item->id ) ); ?>"
								data-confirm="<?php echo esc_attr( $confirm ); ?>"
							>
								<?php esc_html_e( 'Delete customer', 'appointdash' ); ?>
							</a>
						</div>
					</div>
				<?php endif; ?>
			</div>
		</div>
	</form>

	<div class="appointdash-modal-overlay" id="appointdash-delete-confirm-modal">
		<div class="appointdash-modal-card">
			<p class="appointdash-modal-message" id="appointdash-delete-confirm-message"></p>
			<div class="appointdash-modal-buttons">
				<a href="#" class="button button-primary appointdash-btn-primary appointdash-btn-danger" id="appointdash-delete-confirm-yes"><?php esc_html_e( 'Yes, delete', 'appointdash' ); ?></a>
				<button type="button" class="button appointdash-btn-outline" id="appointdash-delete-confirm-cancel"><?php esc_html_e( 'Cancel', 'appointdash' ); ?></button>
			</div>
		</div>
	</div>
</div>
