<?php
/**
 * Settings form template.
 *
 * @var array<string,mixed>  $settings
 * @var string[]           $timezones
 * @var array<string,string> $currencies
 * @var string             $notice
 * @var string[]           $errors
 * @var string             $tab
 * @var object[]           $holidays
 * @var string             $timezone
 * @var object[]           $email_templates
 * @var array<string,string> $email_template_labels
 * @var array<string,string> $sms_template_labels
 * @var array<string,array<string,int>> $channel_matrix
 * @var string[]            $channel_list
 * @var object[]            $notification_log
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View variables are extracted into this template's scope by View::render(); they are not globals. Functions and hooks here are prefixed.

use AmtekBooking\Admin\View;
use AmtekBooking\Support\DateTime as DateTimeHelper;

$shortcode    = (string) $settings['shortcode_slug'];
$tab          = $tab ?? 'general';
// Tabs are data so an add-on can contribute its own; the host plugin lists
// only the ones it implements.
$appointdash_tabs = array(
	'general'       => __( 'General', 'appointdash' ),
	'widget'        => __( 'Widget', 'appointdash' ),
	'holidays'      => __( 'Company holidays', 'appointdash' ),
	'notifications' => __( 'Notifications', 'appointdash' ),
	'emails'        => __( 'Email templates', 'appointdash' ),
	'payments'      => __( 'Payments', 'appointdash' ),
	'features'      => __( 'Booking features', 'appointdash' ),
	'profiles'      => __( 'Profiles', 'appointdash' ),
);

/**
 * Settings tabs, keyed by slug.
 *
 * @param array<string,string> $tabs Tab slug => label.
 */
$appointdash_tabs = (array) apply_filters( 'appointdash_settings_tabs', $appointdash_tabs );

if ( ! isset( $appointdash_tabs[ $tab ] ) ) {
	$tab = 'general';
}
$sms_template_labels       = $sms_template_labels ?? array();
$channel_matrix            = $channel_matrix ?? array();
$channel_list              = $channel_list ?? array( 'email' );
$notification_log          = $notification_log ?? array();
$appointdash_channel_labels = apply_filters(
	'appointdash_notification_channel_labels',
	array(
		'email' => __( 'Email', 'appointdash' ),
	)
);
$appointdash_log_status_badge      = array(
	'sent'    => 'confirmed',
	'failed'  => 'rejected',
	'skipped' => 'pending',
);
?>
<div class="wrap appointdash-admin-wrap">
	<?php
	View::partial(
		'page-header',
		array(
			'title'    => __( 'Settings', 'appointdash' ),
			'subtitle' => __( 'Business details, holidays, notifications, payments, and booking features.', 'appointdash' ),
		)
	);
	View::partial( 'notices', compact( 'notice', 'errors' ) );
	?>

	<nav class="appointdash-tabs-nav appointdash-tabs-nav--page">
		<?php foreach ( $appointdash_tabs as $appointdash_slug => $appointdash_label ) : ?>
			<?php
			$appointdash_tab_url = 'general' === $appointdash_slug
				? admin_url( 'admin.php?page=appointdash-settings' )
				: admin_url( 'admin.php?page=appointdash-settings&tab=' . $appointdash_slug );
			?>
			<a href="<?php echo esc_url( $appointdash_tab_url ); ?>" class="appointdash-tab-link <?php echo $appointdash_slug === $tab ? 'is-active' : ''; ?>"><?php echo esc_html( $appointdash_label ); ?></a>
		<?php endforeach; ?>
	</nav>

	<?php if ( 'holidays' === $tab ) : ?>
		<div class="appointdash-settings-grid">
			<div class="appointdash-card">
				<div class="appointdash-card__header"><h2><?php esc_html_e( 'Add company closure', 'appointdash' ); ?></h2></div>
				<div class="appointdash-card__body">
					<form method="post" class="appointdash-form">
						<?php wp_nonce_field( 'appointdash_holiday_save', 'appointdash_holiday_nonce' ); ?>
						<input type="hidden" name="appointdash_holiday_save" value="1" />
						<div class="appointdash-field">
							<label for="exception_type"><?php esc_html_e( 'Type', 'appointdash' ); ?></label>
							<select name="exception_type" id="exception_type" class="appointdash-select">
								<option value="day_off"><?php esc_html_e( 'Full day off', 'appointdash' ); ?></option>
								<option value="blocked"><?php esc_html_e( 'Blocked time range', 'appointdash' ); ?></option>
							</select>
						</div>
						<div class="appointdash-field-row">
							<div class="appointdash-field">
								<label for="exception_date"><?php esc_html_e( 'Start date', 'appointdash' ); ?></label>
								<input type="date" name="exception_date" id="exception_date" class="appointdash-input" required />
							</div>
							<div class="appointdash-field">
								<label for="exception_end_date"><?php esc_html_e( 'End date', 'appointdash' ); ?></label>
								<input type="date" name="exception_end_date" id="exception_end_date" class="appointdash-input" />
								<p class="appointdash-help"><?php esc_html_e( 'Leave empty for single day.', 'appointdash' ); ?></p>
							</div>
						</div>
						<div class="appointdash-field-row appointdash-holiday-times" style="display:none;">
							<div class="appointdash-field">
								<label for="exception_start_time"><?php esc_html_e( 'Start time', 'appointdash' ); ?></label>
								<input type="time" name="exception_start_time" id="exception_start_time" class="appointdash-input" value="09:00" />
							</div>
							<div class="appointdash-field">
								<label for="exception_end_time"><?php esc_html_e( 'End time', 'appointdash' ); ?></label>
								<input type="time" name="exception_end_time" id="exception_end_time" class="appointdash-input" value="17:00" />
							</div>
						</div>
						<div class="appointdash-field">
							<label for="exception_reason"><?php esc_html_e( 'Label / reason', 'appointdash' ); ?></label>
							<input type="text" name="exception_reason" id="exception_reason" class="appointdash-input" />
						</div>
						<p class="appointdash-form-actions">
							<button type="submit" class="button button-primary appointdash-btn-primary"><?php esc_html_e( 'Add closure', 'appointdash' ); ?></button>
						</p>
					</form>
				</div>
			</div>

			<div class="appointdash-card">
				<div class="appointdash-card__header"><h2><?php esc_html_e( 'Company holidays & closures', 'appointdash' ); ?></h2></div>
				<div class="appointdash-card__body">
					<table class="appointdash-table widefat">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Type', 'appointdash' ); ?></th>
								<th><?php esc_html_e( 'Date / time', 'appointdash' ); ?></th>
								<th><?php esc_html_e( 'Reason', 'appointdash' ); ?></th>
								<th><?php esc_html_e( 'Actions', 'appointdash' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php if ( empty( $holidays ) ) : ?>
								<tr><td colspan="4"><?php esc_html_e( 'No company holidays configured.', 'appointdash' ); ?></td></tr>
							<?php else : ?>
								<?php foreach ( $holidays as $holiday ) : ?>
									<tr>
										<td><?php echo esc_html( ucfirst( str_replace( '_', ' ', (string) $holiday->exception_type ) ) ); ?></td>
										<td>
											<?php
											if ( 'day_off' === $holiday->exception_type ) {
												echo esc_html( DateTimeHelper::utc_range_to_local_dates( $holiday->starts_at_utc, $holiday->ends_at_utc, $timezone ) );
											} else {
												echo esc_html( DateTimeHelper::utc_range_to_local_dates( $holiday->starts_at_utc, $holiday->ends_at_utc, $timezone ) . ' ' . DateTimeHelper::utc_range_to_local_times( $holiday->starts_at_utc, $holiday->ends_at_utc, $timezone ) );
											}
											?>
										</td>
										<td><?php echo esc_html( (string) ( $holiday->reason ?? '' ) ); ?></td>
										<td>
											<form method="post" style="display:inline;">
												<?php wp_nonce_field( 'appointdash_holiday_delete', 'appointdash_holiday_delete_nonce' ); ?>
												<input type="hidden" name="exception_id" value="<?php echo esc_attr( (string) $holiday->id ); ?>" />
												<button
													type="button"
													class="button-link appointdash-link-danger appointdash-delete-trigger"
													data-confirm="<?php echo esc_attr( __( 'Remove this closure?', 'appointdash' ) ); ?>"
												><?php esc_html_e( 'Delete', 'appointdash' ); ?></button>
											</form>
										</td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				</div>
			</div>
		</div>

	<?php elseif ( 'payments' === $tab ) : ?>
		<form method="post" class="appointdash-form">
			<?php wp_nonce_field( 'appointdash_settings_save', 'appointdash_settings_nonce' ); ?>
			<input type="hidden" name="appointdash_settings_save" value="1" />
			<input type="hidden" name="appointdash_settings_section" value="payments" />

			<div class="appointdash-settings-grid">
				<div class="appointdash-card" id="appointdash-customer-payments">
					<div class="appointdash-card__header">
						<h2><?php esc_html_e( 'Customer payments', 'appointdash' ); ?></h2>
					</div>
					<div class="appointdash-card__body">
						<div class="appointdash-field">
							<label class="appointdash-toggle-field">
								<span class="appointdash-toggle">
									<input type="checkbox" name="customer_payment_required" id="customer_payment_required" value="1" <?php checked( ! empty( $settings['customer_payment_required'] ) ); ?> />
									<span class="appointdash-toggle__track"></span>
								</span>
								<span class="appointdash-toggle-field__text">
									<strong><?php esc_html_e( 'Require payment when booking', 'appointdash' ); ?></strong>
									<span class="appointdash-help" style="margin:4px 0 0;"><?php esc_html_e( 'On: after booking a paid service, checkout is offered right away with Pay now highlighted (an online gateway must be enabled). Customers can still choose Pay later and settle from their dashboard. Free / zero-price services are unchanged.', 'appointdash' ); ?></span>
								</span>
							</label>
						</div>

						<div class="appointdash-field">
							<label for="payment_return_url"><?php esc_html_e( '“Back to site” link', 'appointdash' ); ?></label>
							<input
								name="payment_return_url"
								id="payment_return_url"
								type="url"
								class="appointdash-input"
								inputmode="url"
								value="<?php echo esc_attr( (string) ( $settings['payment_return_url'] ?? '' ) ); ?>"
								placeholder="<?php echo esc_attr( home_url( '/' ) ); ?>"
							/>
							<p class="appointdash-help"><?php esc_html_e( 'Where the “Back to site” link goes on the page customers land on after checkout — usually the page holding your customer dashboard. Leave blank for the site home page.', 'appointdash' ); ?></p>
						</div>
					</div>
				</div>

				<div class="appointdash-card" id="appointdash-payments">
					<div class="appointdash-card__header">
						<h2><?php esc_html_e( 'Stripe', 'appointdash' ); ?></h2>
						<span class="appointdash-card__hint">
							<?php
							if ( ! empty( $stripe['is_configured'] ) ) {
								esc_html_e( 'Configured', 'appointdash' );
							} else {
								esc_html_e( 'Not configured', 'appointdash' );
							}
							?>
						</span>
					</div>
					<div class="appointdash-card__body">
						<p class="appointdash-help" style="margin-top:0;">
							<?php
							esc_html_e( 'Accept pay-later bookings and Stripe checkout, including per-service deposits.', 'appointdash' );
							?>
						</p>

						<div class="appointdash-field">
							<label class="appointdash-toggle-field">
								<span class="appointdash-toggle">
									<input type="checkbox" name="stripe_enabled" id="stripe_enabled" value="1" <?php checked( ! empty( $settings['stripe_enabled'] ) ); ?> />
									<span class="appointdash-toggle__track"></span>
								</span>
								<span class="appointdash-toggle-field__text">
									<strong><?php esc_html_e( 'Enable Stripe checkout', 'appointdash' ); ?></strong>
									<span class="appointdash-help" style="margin:4px 0 0;"><?php esc_html_e( 'Turn off to hide Stripe as a payment option without deleting your saved keys.', 'appointdash' ); ?></span>
								</span>
							</label>
						</div>

						<div class="appointdash-field">
							<label for="stripe_mode"><?php esc_html_e( 'Mode', 'appointdash' ); ?></label>
							<select name="stripe_mode" id="stripe_mode" class="appointdash-input appointdash-input--sm">
								<option value="test" <?php selected( (string) ( $settings['stripe_mode'] ?? 'test' ), 'test' ); ?>><?php esc_html_e( 'Test', 'appointdash' ); ?></option>
								<option value="live" <?php selected( (string) ( $settings['stripe_mode'] ?? 'test' ), 'live' ); ?>><?php esc_html_e( 'Live', 'appointdash' ); ?></option>
							</select>
							<p class="appointdash-help"><?php esc_html_e( 'Use Test mode with your Stripe test-mode keys while you try things out, then switch to Live mode with your live keys when you\'re ready to accept real payments.', 'appointdash' ); ?></p>
						</div>

						<div class="appointdash-field">
							<label for="stripe_publishable_key"><?php esc_html_e( 'Publishable key', 'appointdash' ); ?></label>
							<input
								name="stripe_publishable_key"
								id="stripe_publishable_key"
								type="text"
								class="appointdash-input"
								autocomplete="off"
								value="<?php echo esc_attr( (string) ( $settings['stripe_publishable_key'] ?? '' ) ); ?>"
								placeholder="pk_test_…"
							/>
						</div>

						<div class="appointdash-field">
							<label for="stripe_secret_key"><?php esc_html_e( 'Secret key', 'appointdash' ); ?></label>
							<input
								name="stripe_secret_key"
								id="stripe_secret_key"
								type="password"
								class="appointdash-input"
								autocomplete="new-password"
								value=""
								placeholder="<?php echo ! empty( $stripe['has_secret'] ) ? esc_attr__( '••••••••  (saved — leave blank to keep)', 'appointdash' ) : esc_attr__( 'sk_test_…', 'appointdash' ); ?>"
							/>
							<p class="appointdash-help"><?php esc_html_e( 'Stored encrypted. Leave blank when saving other settings if you do not want to change it.', 'appointdash' ); ?></p>
						</div>

						<div class="appointdash-field">
							<label for="stripe_webhook_secret"><?php esc_html_e( 'Webhook signing secret', 'appointdash' ); ?></label>
							<input
								name="stripe_webhook_secret"
								id="stripe_webhook_secret"
								type="password"
								class="appointdash-input"
								autocomplete="new-password"
								value=""
								placeholder="<?php echo ! empty( $stripe['has_webhook'] ) ? esc_attr__( '••••••••  (saved — leave blank to keep)', 'appointdash' ) : esc_attr__( 'whsec_…', 'appointdash' ); ?>"
							/>
							<p class="appointdash-help"><?php esc_html_e( 'Stored encrypted. From the Stripe Dashboard webhook endpoint you create below.', 'appointdash' ); ?></p>
						</div>

						<div class="appointdash-field">
							<label><?php esc_html_e( 'Webhook endpoint URL', 'appointdash' ); ?></label>
							<code class="appointdash-slug-preview" style="display:block;padding:10px 12px;word-break:break-all;"><?php echo esc_html( (string) $stripe['webhook_url'] ); ?></code>
							<p class="appointdash-help"><?php esc_html_e( 'Create it automatically below, or add this URL as a webhook endpoint in the Stripe Dashboard yourself and paste the signing secret above.', 'appointdash' ); ?></p>
						</div>

						<?php if ( ! empty( $stripe['has_secret'] ) ) : ?>
							<button
								type="button"
								class="button appointdash-btn-outline appointdash-detached-post-btn"
								data-post-action="appointdash_stripe_create_webhook"
								data-post-nonce="<?php echo esc_attr( wp_create_nonce( 'appointdash_stripe_create_webhook' ) ); ?>"
							><?php esc_html_e( 'Create webhook automatically', 'appointdash' ); ?></button>
							<?php if ( ! empty( $stripe['has_webhook'] ) ) : ?>
								<span class="appointdash-help" style="margin-left:8px;"><?php esc_html_e( 'Only needed once — re-running it when a webhook already exists for this URL will show a notice instead of overwriting your saved secret.', 'appointdash' ); ?></span>
							<?php endif; ?>
						<?php else : ?>
							<p class="appointdash-help"><?php esc_html_e( 'Save a secret key above, then automatic webhook creation becomes available.', 'appointdash' ); ?></p>
						<?php endif; ?>
					</div>
				</div>

				<?php
				/**
				 * Extra payment gateways contributed by an add-on.
				 *
				 * @param array<string,mixed> $vars Settings screen variables.
				 */
				do_action( 'appointdash_settings_payment_gateways', get_defined_vars() );
				?>
			</div>

			<p class="appointdash-form-actions">
				<button type="submit" class="button button-primary appointdash-btn-primary"><?php esc_html_e( 'Save Payment Settings', 'appointdash' ); ?></button>
			</p>
		</form>

	<?php elseif ( 'features' === $tab ) : ?>
		<form method="post" class="appointdash-form">
			<?php wp_nonce_field( 'appointdash_settings_save', 'appointdash_settings_nonce' ); ?>
			<input type="hidden" name="appointdash_settings_save" value="1" />
			<input type="hidden" name="appointdash_settings_section" value="features" />

			<div class="appointdash-settings-grid">
				<div class="appointdash-card">
					<div class="appointdash-card__header"><h2><?php esc_html_e( 'Booking rules', 'appointdash' ); ?></h2></div>
					<div class="appointdash-card__body">
						<div class="appointdash-field-row">
							<div class="appointdash-field">
								<label for="cancellation_cutoff_hours"><?php esc_html_e( 'Cancellation cutoff', 'appointdash' ); ?></label>
								<div class="appointdash-input-group">
									<input name="cancellation_cutoff_hours" id="cancellation_cutoff_hours" type="number" min="0" class="appointdash-input appointdash-input--sm" value="<?php echo esc_attr( (string) $settings['cancellation_cutoff_hours'] ); ?>" />
									<span class="appointdash-input-suffix"><?php esc_html_e( 'hours before', 'appointdash' ); ?></span>
								</div>
							</div>
							<div class="appointdash-field">
								<label for="reminder_hours_before"><?php esc_html_e( 'Appointment reminder', 'appointdash' ); ?></label>
								<div class="appointdash-input-group">
									<input name="reminder_hours_before" id="reminder_hours_before" type="number" min="0" class="appointdash-input appointdash-input--sm" value="<?php echo esc_attr( (string) $settings['reminder_hours_before'] ); ?>" />
									<span class="appointdash-input-suffix"><?php esc_html_e( 'hours before', 'appointdash' ); ?></span>
								</div>
							</div>
						</div>
						<div class="appointdash-field" style="margin-top:16px;">
							<label class="appointdash-toggle-field">
								<span class="appointdash-toggle">
									<input type="checkbox" name="auto_accept_bookings" id="auto_accept_bookings" value="1" <?php checked( (string) ( $settings['booking_approval_mode'] ?? 'manual' ), 'auto' ); ?> />
									<span class="appointdash-toggle__track"></span>
								</span>
								<span class="appointdash-toggle-field__text">
									<strong><?php esc_html_e( 'Auto-accept bookings', 'appointdash' ); ?></strong>
									<span class="appointdash-help" style="margin:4px 0 0;"><?php esc_html_e( 'When enabled, new bookings and reschedule requests are confirmed automatically. When off, admin approval is required.', 'appointdash' ); ?></span>
								</span>
							</label>
						</div>
					</div>
				</div>

				<?php
				/**
				 * Cards for booking features an add-on provides.
				 *
				 * @param array<string,mixed> $vars Settings screen variables.
				 */
				do_action( 'appointdash_settings_feature_cards', get_defined_vars() );
				?>
			</div>

			<p class="appointdash-form-actions">
				<button type="submit" class="button button-primary appointdash-btn-primary"><?php esc_html_e( 'Save booking features', 'appointdash' ); ?></button>
			</p>
		</form>

	<?php elseif ( 'profiles' === $tab ) : ?>
		<form method="post" class="appointdash-form">
			<?php wp_nonce_field( 'appointdash_settings_save', 'appointdash_settings_nonce' ); ?>
			<input type="hidden" name="appointdash_settings_save" value="1" />
			<input type="hidden" name="appointdash_settings_section" value="profiles" />

			<div class="appointdash-settings-grid">
				<div class="appointdash-card">
					<div class="appointdash-card__header">
						<h2><?php esc_html_e( 'Agent permissions', 'appointdash' ); ?></h2>
					</div>
					<div class="appointdash-card__body">
						<div class="appointdash-field">
							<label class="appointdash-toggle-field">
								<span class="appointdash-toggle">
									<input
										type="checkbox"
										name="agent_can_add_customers"
										id="agent_can_add_customers"
										value="1"
										<?php checked( ! empty( $settings['agent_can_add_customers'] ) ); ?>
									/>
									<span class="appointdash-toggle__track"></span>
								</span>
								<span class="appointdash-toggle-field__text">
									<strong><?php esc_html_e( 'Allow Agents to add customers', 'appointdash' ); ?></strong>
									<span class="appointdash-help" style="margin:4px 0 0;">
										<?php
										esc_html_e( 'Off by default. When enabled, AppointDash Agents can create customer records but cannot edit, delete, or manage tags.', 'appointdash' );
										?>
									</span>
								</span>
							</label>
						</div>
					</div>
				</div>
			</div>

			<p class="appointdash-form-actions">
				<button type="submit" class="button button-primary appointdash-btn-primary"><?php esc_html_e( 'Save profile settings', 'appointdash' ); ?></button>
			</p>
		</form>

	<?php elseif ( 'notifications' === $tab ) : ?>
		<form method="post" class="appointdash-form">
			<?php wp_nonce_field( 'appointdash_settings_save', 'appointdash_settings_nonce' ); ?>
			<input type="hidden" name="appointdash_settings_save" value="1" />
			<input type="hidden" name="appointdash_settings_section" value="notifications" />

			<div class="appointdash-settings-grid appointdash-settings-grid--full">
				<div class="appointdash-card" id="appointdash-channel-routing">
					<div class="appointdash-card__header">
						<h2><?php esc_html_e( 'Which channel carries each message', 'appointdash' ); ?></h2>
					</div>
					<div class="appointdash-card__body">
						<p class="appointdash-help" style="margin-top:0;">
							<?php esc_html_e( 'Turn a channel off for a message and that message stops going out that way. Alerts to you as the business owner always arrive by email and are not listed here.', 'appointdash' ); ?>
						</p>
						<?php
						?>
						<div style="overflow-x:auto;">
							<table class="appointdash-table">
								<thead>
									<tr>
										<th><?php esc_html_e( 'Message', 'appointdash' ); ?></th>
										<?php foreach ( $channel_list as $appointdash_channel ) : ?>
											<th>
												<?php echo esc_html( $appointdash_channel_labels[ $appointdash_channel ] ?? $appointdash_channel ); ?>
											</th>
										<?php endforeach; ?>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $channel_matrix as $appointdash_type => $appointdash_channels ) : ?>
										<tr>
											<td><?php echo esc_html( $sms_template_labels[ $appointdash_type ] ?? ucfirst( str_replace( '_', ' ', (string) $appointdash_type ) ) ); ?></td>
											<?php foreach ( $channel_list as $appointdash_channel ) : ?>
												<td>
													<label class="appointdash-checkbox-label">
														<input
															type="checkbox"
															name="notification_channels[<?php echo esc_attr( (string) $appointdash_type ); ?>][<?php echo esc_attr( $appointdash_channel ); ?>]"
															value="1"
															<?php checked( ! empty( $appointdash_channels[ $appointdash_channel ] ) ); ?>
														/>
														<span class="screen-reader-text">
															<?php
															printf(
																/* translators: 1: channel name, 2: message name. */
																esc_html__( '%1$s for %2$s', 'appointdash' ),
																esc_html( $appointdash_channel_labels[ $appointdash_channel ] ?? $appointdash_channel ),
																esc_html( $sms_template_labels[ $appointdash_type ] ?? (string) $appointdash_type )
															);
															?>
														</span>
													</label>
												</td>
											<?php endforeach; ?>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					</div>
				</div>

			</div>

			<div class="appointdash-settings-grid appointdash-settings-grid--full">
				<?php
				/**
				 * Cards for notification senders an add-on provides.
				 *
				 * @param array<string,mixed> $vars Settings screen variables.
				 */
				do_action( 'appointdash_settings_notification_cards', get_defined_vars() );
				?>
			</div>

			<p class="appointdash-form-actions">
				<button type="submit" class="button button-primary appointdash-btn-primary"><?php esc_html_e( 'Save notification settings', 'appointdash' ); ?></button>
			</p>
		</form>

		<div class="appointdash-settings-grid appointdash-settings-grid--full">
			<div class="appointdash-card" id="appointdash-notification-log">
				<div class="appointdash-card__header">
					<h2><?php esc_html_e( 'Recent notification log', 'appointdash' ); ?></h2>
				</div>
				<div class="appointdash-card__body">
					<p class="appointdash-help" style="margin-top:0;">
						<?php esc_html_e( 'Email outcomes for bookings — including messages that were deliberately skipped and why.', 'appointdash' ); ?>
					</p>
					<?php if ( empty( $notification_log ) ) : ?>
						<p class="appointdash-help"><?php esc_html_e( 'No notification attempts logged yet.', 'appointdash' ); ?></p>
					<?php else : ?>
						<div class="appointdash-table-scroll">
							<table class="appointdash-table">
								<thead>
									<tr>
										<th><?php esc_html_e( 'When (UTC)', 'appointdash' ); ?></th>
										<th><?php esc_html_e( 'Channel', 'appointdash' ); ?></th>
										<th><?php esc_html_e( 'Message', 'appointdash' ); ?></th>
										<th><?php esc_html_e( 'Recipient', 'appointdash' ); ?></th>
										<th><?php esc_html_e( 'Status', 'appointdash' ); ?></th>
										<th><?php esc_html_e( 'Booking', 'appointdash' ); ?></th>
										<th><?php esc_html_e( 'Detail', 'appointdash' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $notification_log as $appointdash_log_row ) : ?>
										<?php
										$appointdash_log_channel = (string) ( $appointdash_log_row->channel ?? '' );
										$appointdash_log_status  = (string) ( $appointdash_log_row->status ?? '' );
										$appointdash_log_key     = (string) ( $appointdash_log_row->template_key ?? '' );
										$appointdash_log_booking = (int) ( $appointdash_log_row->booking_id ?? 0 );
										$appointdash_log_badge   = $appointdash_log_status_badge[ $appointdash_log_status ] ?? 'inactive';
										?>
										<tr>
											<td><?php echo esc_html( (string) ( $appointdash_log_row->created_at_utc ?? '' ) ); ?></td>
											<td><?php echo esc_html( $appointdash_channel_labels[ $appointdash_log_channel ] ?? $appointdash_log_channel ); ?></td>
											<td><?php echo esc_html( $sms_template_labels[ $appointdash_log_key ] ?? $appointdash_log_key ); ?></td>
											<td><?php echo esc_html( (string) ( $appointdash_log_row->recipient ?? '' ) ); ?></td>
											<td>
												<span class="appointdash-badge appointdash-badge--<?php echo esc_attr( $appointdash_log_badge ); ?>">
													<?php echo esc_html( ucfirst( $appointdash_log_status ) ); ?>
												</span>
											</td>
											<td>
												<?php if ( $appointdash_log_booking > 0 ) : ?>
													<a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-bookings&action=view&booking_id=' . $appointdash_log_booking ) ); ?>">
														#<?php echo esc_html( (string) $appointdash_log_booking ); ?>
													</a>
												<?php else : ?>
													—
												<?php endif; ?>
											</td>
											<td><?php echo esc_html( (string) ( $appointdash_log_row->error_message ?? '' ) ); ?></td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					<?php endif; ?>
				</div>
			</div>
		</div>

	<?php elseif ( 'emails' === $tab ) : ?>
		<form method="post" class="appointdash-form">
			<?php wp_nonce_field( 'appointdash_email_templates_save', 'appointdash_email_templates_nonce' ); ?>
			<input type="hidden" name="appointdash_email_templates_save" value="1" />

			<div class="appointdash-settings-grid">
				<?php
				$email_template_labels = $email_template_labels ?? array();
				foreach ( $email_templates as $tpl ) :
					$tpl_key   = (string) $tpl->template_key;
					$tpl_label = $email_template_labels[ $tpl_key ] ?? ucwords( str_replace( '_', ' ', $tpl_key ) );
					$tpl_help  = ( 'customer_account_setup' === $tpl_key )
						? __( 'Variables: {customer_name}, {customer_email}, {business_name}, {site_name}, {set_password_url}, {login_url}', 'appointdash' )
						: __( 'Variables: {customer_name}, {service} / {service_name}, {staff} / {staff_name}, {date} / {appointment_date}, {time} / {appointment_time}, {business_name}, {meeting_link} (empty when there is no join link)', 'appointdash' );
					?>
					<div class="appointdash-card">
						<div class="appointdash-card__header">
							<h2><?php echo esc_html( $tpl_label ); ?></h2>
							<label class="appointdash-checkbox-label">
								<input type="checkbox" name="templates[<?php echo esc_attr( $tpl_key ); ?>][is_enabled]" value="1" <?php checked( (int) $tpl->is_enabled, 1 ); ?> />
								<?php esc_html_e( 'Enabled', 'appointdash' ); ?>
							</label>
						</div>
						<div class="appointdash-card__body">
							<div class="appointdash-field">
								<label><?php esc_html_e( 'Subject', 'appointdash' ); ?></label>
								<input type="text" name="templates[<?php echo esc_attr( $tpl_key ); ?>][subject]" class="appointdash-input" value="<?php echo esc_attr( (string) $tpl->subject ); ?>" />
							</div>
							<div class="appointdash-field">
								<label><?php esc_html_e( 'Body', 'appointdash' ); ?></label>
								<textarea name="templates[<?php echo esc_attr( $tpl_key ); ?>][body]" class="appointdash-textarea" rows="6"><?php echo esc_textarea( (string) $tpl->body ); ?></textarea>
								<p class="appointdash-help"><?php echo esc_html( $tpl_help ); ?></p>
							</div>
						</div>
					</div>
				<?php endforeach; ?>
			</div>

			<p class="appointdash-form-actions">
				<button type="submit" class="button button-primary appointdash-btn-primary"><?php esc_html_e( 'Save email templates', 'appointdash' ); ?></button>
			</p>
		</form>

	<?php elseif ( 'widget' === $tab ) : ?>
		<?php
		$theme_color = \AmtekBooking\Support\ThemeColor::normalize( (string) ( $settings['theme_color'] ?? \AmtekBooking\Support\ThemeColor::DEFAULT ) );
		$sidebar_bg_color = \AmtekBooking\Support\ThemeColor::normalize(
			(string) ( $settings['sidebar_bg_color'] ?? \AmtekBooking\Support\ThemeColor::DEFAULT_SIDEBAR_BG ),
			\AmtekBooking\Support\ThemeColor::DEFAULT_SIDEBAR_BG
		);
		$banner_bg_color = \AmtekBooking\Support\ThemeColor::normalize(
			(string) ( $settings['banner_bg_color'] ?? \AmtekBooking\Support\ThemeColor::DEFAULT_BANNER_BG ),
			\AmtekBooking\Support\ThemeColor::DEFAULT_BANNER_BG
		);
		$sidebar_text_color = \AmtekBooking\Support\ThemeColor::normalize(
			(string) ( $settings['sidebar_text_color'] ?? \AmtekBooking\Support\ThemeColor::DEFAULT_SIDEBAR_TEXT ),
			\AmtekBooking\Support\ThemeColor::DEFAULT_SIDEBAR_TEXT
		);
		$sidebar_brand_text_color = \AmtekBooking\Support\ThemeColor::normalize(
			(string) ( $settings['sidebar_brand_text_color'] ?? \AmtekBooking\Support\ThemeColor::DEFAULT_SIDEBAR_BRAND_TEXT ),
			\AmtekBooking\Support\ThemeColor::DEFAULT_SIDEBAR_BRAND_TEXT
		);
		$sidebar_icon_color = \AmtekBooking\Support\ThemeColor::normalize(
			(string) ( $settings['sidebar_icon_color'] ?? \AmtekBooking\Support\ThemeColor::DEFAULT_SIDEBAR_ICON ),
			\AmtekBooking\Support\ThemeColor::DEFAULT_SIDEBAR_ICON
		);
		$step_order  = \AmtekBooking\Support\WidgetAppearance::normalize_step_order( $settings['widget_step_order'] ?? null );
		$step_labels = \AmtekBooking\Support\WidgetAppearance::step_labels();
		?>
		<form method="post" class="appointdash-form">
			<?php wp_nonce_field( 'appointdash_settings_save', 'appointdash_settings_nonce' ); ?>
			<input type="hidden" name="appointdash_settings_save" value="1" />
			<input type="hidden" name="appointdash_settings_section" value="widget" />

			<div class="appointdash-settings-grid appointdash-settings-grid--full">
				<div class="appointdash-card" id="appointdash-widget-appearance">
					<div class="appointdash-card__header"><h2><?php esc_html_e( 'Widget appearance', 'appointdash' ); ?></h2></div>
					<div class="appointdash-card__body">
						<div class="appointdash-field">
							<label for="theme_color"><?php esc_html_e( 'Brand color', 'appointdash' ); ?></label>
							<div class="appointdash-color-field">
								<input
									type="color"
									name="theme_color"
									id="theme_color"
									class="appointdash-color-picker"
									value="<?php echo esc_attr( $theme_color ); ?>"
								/>
								<button type="button" class="button appointdash-btn-outline" id="appointdash-theme-color-reset" data-default="<?php echo esc_attr( \AmtekBooking\Support\ThemeColor::DEFAULT ); ?>">
									<?php esc_html_e( 'Reset default', 'appointdash' ); ?>
								</button>
							</div>
							<p class="appointdash-help">
								<?php esc_html_e( 'Applies across admin and the booking widget (buttons, links, accents). Status colors stay the same.', 'appointdash' ); ?>
							</p>
						</div>

						<div class="appointdash-field-row">
							<div class="appointdash-field">
								<label for="sidebar_bg_color"><?php esc_html_e( 'Side menu background', 'appointdash' ); ?></label>
								<div class="appointdash-color-field">
									<input
										type="color"
										name="sidebar_bg_color"
										id="sidebar_bg_color"
										class="appointdash-color-picker"
										value="<?php echo esc_attr( $sidebar_bg_color ); ?>"
									/>
									<button type="button" class="button appointdash-btn-outline appointdash-color-reset" data-target="sidebar_bg_color" data-default="<?php echo esc_attr( \AmtekBooking\Support\ThemeColor::DEFAULT_SIDEBAR_BG ); ?>">
										<?php esc_html_e( 'Reset', 'appointdash' ); ?>
									</button>
								</div>
								<p class="appointdash-help"><?php esc_html_e( 'Background of the AppointDash admin side menu.', 'appointdash' ); ?></p>
							</div>
							<div class="appointdash-field">
								<label for="banner_bg_color"><?php esc_html_e( 'Banner background', 'appointdash' ); ?></label>
								<div class="appointdash-color-field">
									<input
										type="color"
										name="banner_bg_color"
										id="banner_bg_color"
										class="appointdash-color-picker"
										value="<?php echo esc_attr( $banner_bg_color ); ?>"
									/>
									<button type="button" class="button appointdash-btn-outline appointdash-color-reset" data-target="banner_bg_color" data-default="<?php echo esc_attr( \AmtekBooking\Support\ThemeColor::DEFAULT_BANNER_BG ); ?>">
										<?php esc_html_e( 'Reset', 'appointdash' ); ?>
									</button>
								</div>
								<p class="appointdash-help"><?php esc_html_e( 'Background of the mobile top bar (and matching shell banner).', 'appointdash' ); ?></p>
							</div>
						</div>

						<div class="appointdash-field-row">
							<div class="appointdash-field">
								<label for="sidebar_text_color"><?php esc_html_e( 'Menu text color', 'appointdash' ); ?></label>
								<div class="appointdash-color-field">
									<input
										type="color"
										name="sidebar_text_color"
										id="sidebar_text_color"
										class="appointdash-color-picker"
										value="<?php echo esc_attr( $sidebar_text_color ); ?>"
									/>
									<button type="button" class="button appointdash-btn-outline appointdash-color-reset" data-target="sidebar_text_color" data-default="<?php echo esc_attr( \AmtekBooking\Support\ThemeColor::DEFAULT_SIDEBAR_TEXT ); ?>">
										<?php esc_html_e( 'Reset', 'appointdash' ); ?>
									</button>
								</div>
								<p class="appointdash-help"><?php esc_html_e( 'Color of side menu item labels.', 'appointdash' ); ?></p>
							</div>
							<div class="appointdash-field">
								<label for="sidebar_brand_text_color"><?php esc_html_e( 'Brand text color', 'appointdash' ); ?></label>
								<div class="appointdash-color-field">
									<input
										type="color"
										name="sidebar_brand_text_color"
										id="sidebar_brand_text_color"
										class="appointdash-color-picker"
										value="<?php echo esc_attr( $sidebar_brand_text_color ); ?>"
									/>
									<button type="button" class="button appointdash-btn-outline appointdash-color-reset" data-target="sidebar_brand_text_color" data-default="<?php echo esc_attr( \AmtekBooking\Support\ThemeColor::DEFAULT_SIDEBAR_BRAND_TEXT ); ?>">
										<?php esc_html_e( 'Reset', 'appointdash' ); ?>
									</button>
								</div>
								<p class="appointdash-help"><?php esc_html_e( 'Color of the AppointDash name in the side menu and mobile top bar.', 'appointdash' ); ?></p>
							</div>
						</div>

						<div class="appointdash-field">
							<label for="sidebar_icon_color"><?php esc_html_e( 'Menu icon color', 'appointdash' ); ?></label>
							<div class="appointdash-color-field">
								<input
									type="color"
									name="sidebar_icon_color"
									id="sidebar_icon_color"
									class="appointdash-color-picker"
									value="<?php echo esc_attr( $sidebar_icon_color ); ?>"
								/>
								<button type="button" class="button appointdash-btn-outline appointdash-color-reset" data-target="sidebar_icon_color" data-default="<?php echo esc_attr( \AmtekBooking\Support\ThemeColor::DEFAULT_SIDEBAR_ICON ); ?>">
									<?php esc_html_e( 'Reset', 'appointdash' ); ?>
								</button>
							</div>
							<p class="appointdash-help"><?php esc_html_e( 'Color of side menu and top bar icons. Default is black.', 'appointdash' ); ?></p>
						</div>

						<?php $label_rows = \AmtekBooking\Support\Labels::for_form( is_array( $settings ) ? $settings : array() ); ?>
						<div class="appointdash-field">
							<label><?php esc_html_e( 'Labels', 'appointdash' ); ?></label>
							<p class="appointdash-help" style="margin-top:0;"><?php esc_html_e( 'Rename what customers and admins see for these booking steps.', 'appointdash' ); ?></p>
							<table class="appointdash-labels-table">
								<thead>
									<tr>
										<th scope="col"></th>
										<th scope="col"><?php esc_html_e( 'Singular', 'appointdash' ); ?></th>
										<th scope="col"><?php esc_html_e( 'Plural', 'appointdash' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( \AmtekBooking\Support\Labels::DEFAULTS as $label_key => $label_defaults ) : ?>
										<tr>
											<th scope="row"><?php echo esc_html( $label_defaults['singular'] ); ?></th>
											<td>
												<input
													type="text"
													class="appointdash-input"
													name="label_<?php echo esc_attr( $label_key ); ?>_singular"
													maxlength="40"
													value="<?php echo esc_attr( $label_rows[ $label_key ]['singular'] ); ?>"
													placeholder="<?php echo esc_attr( $label_defaults['singular'] ); ?>"
												/>
											</td>
											<td>
												<input
													type="text"
													class="appointdash-input"
													name="label_<?php echo esc_attr( $label_key ); ?>_plural"
													maxlength="40"
													value="<?php echo esc_attr( $label_rows[ $label_key ]['plural'] ); ?>"
													placeholder="<?php echo esc_attr( $label_defaults['plural'] ); ?>"
												/>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>

						<div class="appointdash-field">
							<label><?php esc_html_e( 'Booking step order', 'appointdash' ); ?></label>
							<p class="appointdash-help" style="margin-top:0;">
								<?php esc_html_e( 'Choose whether customers pick a service or staff first. Location stays first; date & time stays last.', 'appointdash' ); ?>
							</p>
							<ul class="appointdash-step-order" id="appointdash-step-order">
								<li class="appointdash-step-order__item appointdash-step-order__item--fixed" data-step="location">
									<span class="appointdash-step-order__label"><?php echo esc_html( $step_labels['location'] ); ?></span>
									<span class="appointdash-step-order__fixed"><?php esc_html_e( 'Fixed', 'appointdash' ); ?></span>
									<input type="hidden" name="widget_step_order[]" value="location" />
								</li>
								<?php
								$pair = array_values(
									array_filter(
										$step_order,
										static fn( string $key ): bool => in_array( $key, array( 'service', 'staff' ), true )
									)
								);
								foreach ( $pair as $step_key ) :
									?>
									<li class="appointdash-step-order__item" data-step="<?php echo esc_attr( $step_key ); ?>">
										<span class="appointdash-step-order__label"><?php echo esc_html( $step_labels[ $step_key ] ?? $step_key ); ?></span>
										<span class="appointdash-step-order__actions">
											<button type="button" class="button appointdash-btn-outline appointdash-step-order__up" aria-label="<?php esc_attr_e( 'Move up', 'appointdash' ); ?>">↑</button>
											<button type="button" class="button appointdash-btn-outline appointdash-step-order__down" aria-label="<?php esc_attr_e( 'Move down', 'appointdash' ); ?>">↓</button>
										</span>
										<input type="hidden" name="widget_step_order[]" value="<?php echo esc_attr( $step_key ); ?>" />
									</li>
								<?php endforeach; ?>
								<li class="appointdash-step-order__item appointdash-step-order__item--fixed" data-step="datetime">
									<span class="appointdash-step-order__label"><?php echo esc_html( $step_labels['datetime'] ); ?></span>
									<span class="appointdash-step-order__fixed"><?php esc_html_e( 'Fixed', 'appointdash' ); ?></span>
									<input type="hidden" name="widget_step_order[]" value="datetime" />
								</li>
							</ul>
						</div>

						<div class="appointdash-field">
							<label><?php esc_html_e( 'Live preview', 'appointdash' ); ?></label>
							<?php
							$preview_palette = \AmtekBooking\Support\ThemeColor::palette( $theme_color );
							$preview_style   = sprintf(
								'--appointdash-primary:%1$s;--appointdash-primary-hover:%2$s;--appointdash-primary-deep:%3$s;--appointdash-primary-soft:%4$s;--appointdash-primary-light:%5$s;--appointdash-primary-ring:%6$s;--appointdash-primary-tint:%7$s;--appointdash-primary-rgb:%8$s;',
								esc_attr( $preview_palette['primary'] ),
								esc_attr( $preview_palette['primary_hover'] ),
								esc_attr( $preview_palette['primary_deep'] ),
								esc_attr( $preview_palette['primary_soft'] ),
								esc_attr( $preview_palette['primary_light'] ),
								esc_attr( $preview_palette['primary_ring'] ),
								esc_attr( $preview_palette['primary_tint'] ),
								esc_attr( $preview_palette['primary_rgb'] )
							);
							?>
							<div class="appointdash-widget-preview" id="appointdash-widget-preview" style="<?php echo $preview_style; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>">
								<div class="appointdash-widget-preview__card">
									<nav class="appointdash-widget-preview__steps" id="appointdash-widget-preview-steps" aria-label="<?php esc_attr_e( 'Booking steps preview', 'appointdash' ); ?>"></nav>
									<p class="appointdash-widget-preview__title"><?php esc_html_e( 'Select a service', 'appointdash' ); ?></p>
									<p class="appointdash-widget-preview__hint"><?php esc_html_e( 'Preview of brand color and step order — not a live booking form.', 'appointdash' ); ?></p>
									<div class="appointdash-widget-preview__list">
										<div class="appointdash-widget-preview__item is-selected">
											<span><?php esc_html_e( 'Example service', 'appointdash' ); ?></span>
											<span class="appointdash-widget-preview__check">✓</span>
										</div>
										<div class="appointdash-widget-preview__item">
											<span><?php esc_html_e( 'Another service', 'appointdash' ); ?></span>
										</div>
									</div>
									<div class="appointdash-widget-preview__actions">
										<button type="button" class="appointdash-widget-preview__btn appointdash-widget-preview__btn--ghost" disabled><?php esc_html_e( 'Back', 'appointdash' ); ?></button>
										<button type="button" class="appointdash-widget-preview__btn appointdash-widget-preview__btn--primary" disabled><?php esc_html_e( 'Next', 'appointdash' ); ?></button>
									</div>
								</div>
							</div>
						</div>
					</div>
				</div>
			</div>

			<p class="appointdash-form-actions">
				<button type="submit" class="button button-primary appointdash-btn-primary"><?php esc_html_e( 'Save widget settings', 'appointdash' ); ?></button>
			</p>
		</form>

	<?php elseif ( 'general' === $tab ) : ?>
	<form method="post" class="appointdash-form">
		<?php wp_nonce_field( 'appointdash_settings_save', 'appointdash_settings_nonce' ); ?>
		<input type="hidden" name="appointdash_settings_save" value="1" />

		<div class="appointdash-settings-grid">
			<div class="appointdash-card">
				<div class="appointdash-card__header"><h2><?php esc_html_e( 'Business', 'appointdash' ); ?></h2></div>
				<div class="appointdash-card__body">
					<div class="appointdash-field">
						<label for="business_name"><?php esc_html_e( 'Business name', 'appointdash' ); ?> <span class="appointdash-required">*</span></label>
						<input name="business_name" id="business_name" type="text" class="appointdash-input" value="<?php echo esc_attr( (string) $settings['business_name'] ); ?>" required />
					</div>
					<div class="appointdash-field">
						<label for="business_email"><?php esc_html_e( 'Business email', 'appointdash' ); ?> <span class="appointdash-required">*</span></label>
						<input name="business_email" id="business_email" type="email" class="appointdash-input" value="<?php echo esc_attr( (string) $settings['business_email'] ); ?>" required />
					</div>
					<div class="appointdash-field">
						<label for="admin_notification_email"><?php esc_html_e( 'Admin notification email', 'appointdash' ); ?> <span class="appointdash-required">*</span></label>
						<input name="admin_notification_email" id="admin_notification_email" type="email" class="appointdash-input" value="<?php echo esc_attr( (string) $settings['admin_notification_email'] ); ?>" required />
						<p class="appointdash-help"><?php esc_html_e( 'New booking alerts are sent here.', 'appointdash' ); ?></p>
					</div>
					<div class="appointdash-field-row">
						<div class="appointdash-field">
							<label for="default_timezone"><?php esc_html_e( 'Default timezone', 'appointdash' ); ?></label>
							<?php
							View::partial(
								'timezone-select',
								array(
									'name'      => 'default_timezone',
									'id'        => 'default_timezone',
									'selected'  => (string) $settings['default_timezone'],
									'timezones' => $timezones,
									'required'  => true,
								)
							);
							?>
							<p class="appointdash-help"><?php esc_html_e( 'Used for admin schedules and as the default for new customers.', 'appointdash' ); ?></p>
						</div>
						<div class="appointdash-field">
							<label for="default_currency"><?php esc_html_e( 'Default currency', 'appointdash' ); ?></label>
							<?php View::partial( 'currency-select', array( 'name' => 'default_currency', 'id' => 'default_currency', 'selected' => (string) $settings['default_currency'], 'currencies' => $currencies ) ); ?>
						</div>
					</div>
				</div>
			</div>

			<div class="appointdash-card">
				<div class="appointdash-card__header">
					<h2><?php esc_html_e( 'Spam & security', 'appointdash' ); ?></h2>
				</div>
				<div class="appointdash-card__body">
				<div class="appointdash-field">
					<label class="appointdash-toggle-field">
						<span class="appointdash-toggle">
							<input type="checkbox" name="spam_honeypot_enabled" id="spam_honeypot_enabled" value="1" <?php checked( ! isset( $settings['spam_honeypot_enabled'] ) || ! empty( $settings['spam_honeypot_enabled'] ) ); ?> />
							<span class="appointdash-toggle__track"></span>
						</span>
						<span class="appointdash-toggle-field__text">
							<strong><?php esc_html_e( 'Honeypot & timing trap', 'appointdash' ); ?></strong>
							<span class="appointdash-help" style="margin:4px 0 0;"><?php esc_html_e( 'Blocks automated bots that fill hidden fields or submit forms instantly. On by default for public register, login, and booking endpoints.', 'appointdash' ); ?></span>
						</span>
					</label>
				</div>
				<div class="appointdash-field">
					<label class="appointdash-toggle-field">
						<span class="appointdash-toggle">
							<input type="checkbox" name="spam_rate_limit_enabled" id="spam_rate_limit_enabled" value="1" <?php checked( ! isset( $settings['spam_rate_limit_enabled'] ) || ! empty( $settings['spam_rate_limit_enabled'] ) ); ?> />
							<span class="appointdash-toggle__track"></span>
						</span>
						<span class="appointdash-toggle-field__text">
							<strong><?php esc_html_e( 'Rate limiting', 'appointdash' ); ?></strong>
							<span class="appointdash-help" style="margin:4px 0 0;"><?php esc_html_e( 'Limits how often the same visitor or account can register, log in, book, or check out. On by default.', 'appointdash' ); ?></span>
						</span>
					</label>
				</div>
				<p class="appointdash-help" style="margin:8px 0 0;">
					<?php esc_html_e( 'Optional CAPTCHA: hook appointdash_spam_captcha_check from a small plugin or theme to require reCAPTCHA/hCaptcha on public forms.', 'appointdash' ); ?>
				</p>
				</div>
			</div>

			<div class="appointdash-card">
				<div class="appointdash-card__header"><h2><?php esc_html_e( 'Booking widget', 'appointdash' ); ?></h2></div>
				<div class="appointdash-card__body">
					<div class="appointdash-field">
						<label for="shortcode_slug"><?php esc_html_e( 'Shortcode tag', 'appointdash' ); ?></label>
						<input name="shortcode_slug" id="shortcode_slug" type="text" class="appointdash-input" value="<?php echo esc_attr( $shortcode ); ?>" required />
						<p class="appointdash-help"><?php esc_html_e( 'Use on any page:', 'appointdash' ); ?> <code id="appointdash-shortcode-preview">[<?php echo esc_html( $shortcode ); ?>]</code></p>
						<p class="appointdash-help"><?php esc_html_e( 'Link confirmation to dashboard:', 'appointdash' ); ?> <code>[<?php echo esc_html( $shortcode ); ?> dashboard_page="/my-appointments"]</code></p>
						<p class="appointdash-help"><?php esc_html_e( 'Customer portal / dashboard:', 'appointdash' ); ?> <code>[appointdash_booking_dashboard]</code> <?php esc_html_e( 'or', 'appointdash' ); ?> <code>[appointdash_booking_portal]</code></p>
						<p class="appointdash-help"><?php esc_html_e( 'Link dashboard to booking form:', 'appointdash' ); ?> <code>[appointdash_booking_dashboard booking_page="/book"]</code></p>
					</div>
				</div>
			</div>

			<div class="appointdash-card">
				<div class="appointdash-card__header">
					<h2><?php esc_html_e( 'Conversion tracking', 'appointdash' ); ?></h2>
				</div>
				<div class="appointdash-card__body">
					<div class="appointdash-field">
						<label for="conversion_tracking_code"><?php esc_html_e( 'Tracking snippet', 'appointdash' ); ?></label>
						<textarea
							name="conversion_tracking_code"
							id="conversion_tracking_code"
							class="appointdash-input"
							rows="8"
							placeholder="<?php esc_attr_e( 'Paste Google Ads / Meta pixel / custom script here…', 'appointdash' ); ?>"
							<?php disabled( ! current_user_can( 'unfiltered_html' ) ); ?>
						><?php echo esc_textarea( (string) ( $settings['conversion_tracking_code'] ?? '' ) ); ?></textarea>
						<span class="appointdash-help" style="margin:4px 0 0;">
							<?php esc_html_e( 'Fired once on the booking confirmation screen. Placeholders: {{booking_id}}, {{value}}, {{currency}}. Leave blank to disable.', 'appointdash' ); ?>
						</span>
						<?php if ( ! current_user_can( 'unfiltered_html' ) ) : ?>
							<span class="appointdash-help" style="margin:4px 0 0;">
								<?php esc_html_e( 'Your account is not allowed to add scripts on this site, so this snippet cannot be edited here. Other settings on this page can still be saved.', 'appointdash' ); ?>
							</span>
						<?php endif; ?>
					</div>
				</div>
			</div>

		</div>

		<p class="appointdash-form-actions">
			<button type="submit" class="button button-primary appointdash-btn-primary"><?php esc_html_e( 'Save Settings', 'appointdash' ); ?></button>
		</p>
	</form>
	<?php else : ?>
		<?php
		/**
		 * Render a settings tab contributed by an add-on.
		 *
		 * Fired for any tab this plugin does not implement itself; the handler
		 * receives the screen's view variables.
		 *
		 * @param string              $tab  Tab slug.
		 * @param array<string,mixed> $vars Settings screen variables.
		 */
		do_action( 'appointdash_render_settings_tab', $tab, get_defined_vars() );
		?>
	<?php endif; ?>

	<?php View::partial( 'pro-note' ); ?>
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
// Settings page scripts are enqueued via SettingsPage::render() → wp_add_inline_script( 'appointdash-admin' ).
?>
