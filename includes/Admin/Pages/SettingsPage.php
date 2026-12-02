<?php
/**
 * Plugin settings page.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Admin\Pages;

use AmtekBooking\Admin\View;
use AmtekBooking\Core\Capabilities;
use AmtekBooking\Database\Repositories\AvailabilityExceptionRepository;
use AmtekBooking\Database\Repositories\EmailTemplateRepository;
use AmtekBooking\Database\Repositories\NotificationLogRepository;
use AmtekBooking\Database\Repositories\SettingsRepository;
use AmtekBooking\Support\BookingFeatures;
use AmtekBooking\Support\ThemeColor;
use AmtekBooking\Support\WidgetAppearance;
use AmtekBooking\Integrations\Stripe\StripeApi;
use AmtekBooking\Domain\Notification\ChannelSettings;
use AmtekBooking\Support\Phone;
use AmtekBooking\Support\Currencies;
use AmtekBooking\Support\DateTime as DateTimeHelper;
use AmtekBooking\Support\Encryption;
use AmtekBooking\Support\Labels;
use AmtekBooking\Support\Sanitizer;
use AmtekBooking\Support\Timezone;
use AmtekBooking\Support\Validator;
use AmtekBooking\Rest\RestServiceProvider;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SettingsPage {

	private SettingsRepository $settings_repo;
	private AvailabilityExceptionRepository $exception_repo;
	private EmailTemplateRepository $email_templates;

	public function __construct() {
		$this->settings_repo   = new SettingsRepository();
		$this->exception_repo  = new AvailabilityExceptionRepository();
		$this->email_templates = new EmailTemplateRepository();
	}

	public function register_handlers(): void {
		add_action( 'admin_init', array( $this, 'handle_save' ) );
		add_action( 'admin_init', array( $this, 'handle_holiday_save' ) );
		add_action( 'admin_init', array( $this, 'handle_holiday_delete' ) );
		add_action( 'admin_init', array( $this, 'handle_email_templates_save' ) );
		add_action( 'admin_post_appointdash_stripe_create_webhook', array( $this, 'handle_stripe_create_webhook' ) );
	}

	public function handle_save(): void {
		if ( ! isset( $_POST['appointdash_settings_nonce'], $_POST['appointdash_settings_save'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}

		if ( ! isset( $_GET['page'] ) || 'appointdash-settings' !== $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}

		if ( ! current_user_can( 'appointdash_manage_settings' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
		}

		check_admin_referer( 'appointdash_settings_save', 'appointdash_settings_nonce' );

		$section = sanitize_text_field( wp_unslash( $_POST['appointdash_settings_section'] ?? 'general' ) );

		if ( 'payments' === $section ) {
			$this->handle_payments_save();
			return;
		}

		if ( 'features' === $section ) {
			$this->handle_features_save();
			return;
		}

		if ( 'profiles' === $section ) {
			$this->handle_profiles_save();
			return;
		}

		if ( 'notifications' === $section ) {
			$this->handle_notifications_save();
			return;
		}


		if ( 'widget' === $section ) {
			$this->handle_widget_save();
			return;
		}

		$settings = array(
			'business_name'            => sanitize_text_field( wp_unslash( $_POST['business_name'] ?? '' ) ),
			'business_email'           => sanitize_email( wp_unslash( $_POST['business_email'] ?? '' ) ),
			'admin_notification_email' => sanitize_email( wp_unslash( $_POST['admin_notification_email'] ?? '' ) ),
			'default_timezone'         => sanitize_text_field( wp_unslash( $_POST['default_timezone'] ?? 'America/New_York' ) ),
			'default_currency'         => strtoupper( sanitize_text_field( wp_unslash( $_POST['default_currency'] ?? 'USD' ) ) ),
			'shortcode_slug'           => sanitize_title( wp_unslash( $_POST['shortcode_slug'] ?? 'appointdash_booking_widget' ) ),
		);

		// The tracking snippet is raw HTML/JavaScript by design (ad pixels), so only users
		// WordPress itself trusts with unfiltered HTML may change it. For everyone else the
		// stored snippet is left exactly as it is — the field is not read from the request.
		if ( current_user_can( 'unfiltered_html' ) && isset( $_POST['conversion_tracking_code'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Script markup is intentional and gated on the unfiltered_html capability above; sanitize_tracking_code() strips PHP tags and null bytes.
			$settings['conversion_tracking_code'] = self::sanitize_tracking_code( (string) wp_unslash( $_POST['conversion_tracking_code'] ) );
		}

		$settings['spam_honeypot_enabled']   = ! empty( $_POST['spam_honeypot_enabled'] ) ? 1 : 0;
		$settings['spam_rate_limit_enabled'] = ! empty( $_POST['spam_rate_limit_enabled'] ) ? 1 : 0;

		$errors = array_merge(
			Validator::required_string( $settings['business_name'], __( 'Business name', 'appointdash' ) ),
			Validator::email( $settings['business_email'], __( 'Business email', 'appointdash' ), true ),
			Validator::email( $settings['admin_notification_email'], __( 'Admin notification email', 'appointdash' ), true ),
			Validator::timezone( $settings['default_timezone'] ),
			Validator::currency( $settings['default_currency'] ),
			Validator::required_string( $settings['shortcode_slug'], __( 'Shortcode slug', 'appointdash' ) )
		);

		if ( ! empty( $errors ) ) {
			set_transient( 'appointdash_settings_errors_' . get_current_user_id(), $errors, 30 );
			wp_safe_redirect( admin_url( 'admin.php?page=appointdash-settings' ) );
			exit;
		}

		$this->settings_repo->save( $settings );
		set_transient( 'appointdash_settings_notice_' . get_current_user_id(), 'saved', 30 );

		wp_safe_redirect( admin_url( 'admin.php?page=appointdash-settings' ) );
		exit;
	}

	/**
	 * Widget tab — brand colors, labels, and booking step order.
	 */
	private function handle_widget_save(): void {
		if ( ! current_user_can( 'appointdash_manage_settings' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
		}

		check_admin_referer( 'appointdash_settings_save', 'appointdash_settings_nonce' );

		$settings = array(
			'theme_color'              => ThemeColor::normalize( sanitize_text_field( wp_unslash( $_POST['theme_color'] ?? ThemeColor::DEFAULT ) ) ),
			'sidebar_bg_color'         => ThemeColor::normalize(
				sanitize_text_field( wp_unslash( $_POST['sidebar_bg_color'] ?? ThemeColor::DEFAULT_SIDEBAR_BG ) ),
				ThemeColor::DEFAULT_SIDEBAR_BG
			),
			'banner_bg_color'          => ThemeColor::normalize(
				sanitize_text_field( wp_unslash( $_POST['banner_bg_color'] ?? ThemeColor::DEFAULT_BANNER_BG ) ),
				ThemeColor::DEFAULT_BANNER_BG
			),
			'sidebar_text_color'       => ThemeColor::normalize(
				sanitize_text_field( wp_unslash( $_POST['sidebar_text_color'] ?? ThemeColor::DEFAULT_SIDEBAR_TEXT ) ),
				ThemeColor::DEFAULT_SIDEBAR_TEXT
			),
			'sidebar_brand_text_color' => ThemeColor::normalize(
				sanitize_text_field( wp_unslash( $_POST['sidebar_brand_text_color'] ?? ThemeColor::DEFAULT_SIDEBAR_BRAND_TEXT ) ),
				ThemeColor::DEFAULT_SIDEBAR_BRAND_TEXT
			),
			'sidebar_icon_color'       => ThemeColor::normalize(
				sanitize_text_field( wp_unslash( $_POST['sidebar_icon_color'] ?? ThemeColor::DEFAULT_SIDEBAR_ICON ) ),
				ThemeColor::DEFAULT_SIDEBAR_ICON
			),
			'widget_step_order'        => WidgetAppearance::normalize_step_order(
				isset( $_POST['widget_step_order'] )
					? map_deep( wp_unslash( $_POST['widget_step_order'] ), 'sanitize_key' )
					: array()
			),
		);

		$appointdash_label_post = array();
		foreach ( array_keys( Labels::DEFAULTS ) as $appointdash_label_key ) {
			foreach ( array( 'singular', 'plural' ) as $appointdash_label_form ) {
				$appointdash_field = 'label_' . $appointdash_label_key . '_' . $appointdash_label_form;
				if ( isset( $_POST[ $appointdash_field ] ) ) {
					$appointdash_label_post[ $appointdash_field ] = sanitize_text_field( wp_unslash( (string) $_POST[ $appointdash_field ] ) );
				}
			}
		}
		$settings = array_merge( $settings, Labels::from_post( $appointdash_label_post ) );

		$this->settings_repo->save( $settings );
		Labels::flush();
		set_transient( 'appointdash_settings_notice_' . get_current_user_id(), 'saved', 30 );

		wp_safe_redirect( admin_url( 'admin.php?page=appointdash-settings&tab=widget' ) );
		exit;
	}

	/**
	 * Booking features tab save handler — its own <form>, so it must not run the
	 * general-tab validation over fields that were never posted.
	 *
	 * A checkbox that was not on the form posts nothing, which would otherwise
	 * read back as "the owner turned it off".
	 */
	private function handle_features_save(): void {
		if ( ! current_user_can( 'appointdash_manage_settings' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
		}

		check_admin_referer( 'appointdash_settings_save', 'appointdash_settings_nonce' );

		$settings = array(
			'cancellation_cutoff_hours' => absint( wp_unslash( $_POST['cancellation_cutoff_hours'] ?? 24  ) ),
			'reminder_hours_before'     => absint( wp_unslash( $_POST['reminder_hours_before'] ?? 24  ) ),
			'booking_approval_mode'     => ! empty( $_POST['auto_accept_bookings'] ) ? 'auto' : 'manual',
		);


		$this->settings_repo->save( $settings );

		set_transient( 'appointdash_settings_notice_' . get_current_user_id(), 'saved', 30 );

		wp_safe_redirect( admin_url( 'admin.php?page=appointdash-settings&tab=features' ) );
		exit;
	}

	/**
	 * Profiles tab — agent (and future role) permissions.
	 */
	private function handle_profiles_save(): void {
		if ( ! current_user_can( 'appointdash_manage_settings' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
		}

		check_admin_referer( 'appointdash_settings_save', 'appointdash_settings_nonce' );

		$this->settings_repo->save(
			array(
				Capabilities::SETTING_AGENT_CAN_ADD_CUSTOMERS => ! empty( $_POST['agent_can_add_customers'] ) ? 1 : 0,
			)
		);

		set_transient( 'appointdash_settings_notice_' . get_current_user_id(), 'saved', 30 );

		wp_safe_redirect( admin_url( 'admin.php?page=appointdash-settings&tab=profiles' ) );
		exit;
	}

	/**
	 * Allow pixel/snippet HTML while stripping PHP and null bytes.
	 *
	 * Only call this for users holding the unfiltered_html capability.
	 */
	private static function sanitize_tracking_code( string $code ): string {
		$code = str_replace( "\0", '', $code );
		$code = preg_replace( '/<\?(?:php|=)?[\s\S]*?\?>/i', '', $code ) ?? $code;
		return trim( $code );
	}

	/**
	 * Payments tab save handler — separate from handle_save() because it posts from its own
	 * <form> (no business_name/etc. fields present), so it must not run the general-tab validation.
	 */
	private function handle_payments_save(): void {
		if ( ! current_user_can( 'appointdash_manage_settings' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
		}

		check_admin_referer( 'appointdash_settings_save', 'appointdash_settings_nonce' );

		$settings = array(
			'customer_payment_required' => ! empty( $_POST['customer_payment_required'] ) ? 1 : 0,
			'payment_return_url'        => esc_url_raw( trim( sanitize_text_field( wp_unslash( $_POST['payment_return_url'] ?? '' ) ) ) ),
		);

		if ( isset( $_POST['stripe_mode'] ) ) {
			$settings['stripe_enabled']         = ! empty( $_POST['stripe_enabled'] ) ? 1 : 0;
			$settings['stripe_mode']            = Sanitizer::status( sanitize_text_field( wp_unslash( $_POST['stripe_mode'] ) ), array( 'test', 'live' ), 'test' );
			$settings['stripe_publishable_key'] = sanitize_text_field( wp_unslash( $_POST['stripe_publishable_key'] ?? '' ) );

			$stripe_secret_posted = trim( sanitize_text_field( wp_unslash( $_POST['stripe_secret_key'] ?? '' ) ) );
			if ( '' !== $stripe_secret_posted ) {
				$settings['stripe_secret_key_encrypted'] = Encryption::encrypt( $stripe_secret_posted );
			}

			$stripe_webhook_posted = trim( sanitize_text_field( wp_unslash( $_POST['stripe_webhook_secret'] ?? '' ) ) );
			if ( '' !== $stripe_webhook_posted ) {
				$settings['stripe_webhook_secret_encrypted'] = Encryption::encrypt( $stripe_webhook_posted );
			}
		}


		if ( ! empty( $settings ) ) {
			$this->settings_repo->save( $settings );
		}

		set_transient( 'appointdash_settings_notice_' . get_current_user_id(), 'saved', 30 );
		wp_safe_redirect( admin_url( 'admin.php?page=appointdash-settings&tab=payments' ) );
		exit;
	}

	/**
	 * Human labels for the message types, so "booking_approved" is never shown to a site owner.
	 *
	 * @return array<string,string>
	 */
	public static function message_type_labels(): array {
		return array(
			'booking_received'           => __( 'Booking request received', 'appointdash' ),
			'booking_approved'           => __( 'Booking confirmed', 'appointdash' ),
			'booking_rejected'           => __( 'Booking declined', 'appointdash' ),
			'booking_cancelled_customer' => __( 'Booking cancelled', 'appointdash' ),
			'booking_rescheduled'        => __( 'Booking rescheduled', 'appointdash' ),
			'appointment_reminder'       => __( 'Appointment reminder', 'appointdash' ),
		);
	}

	/**
	 * Friendly labels for Settings → Email templates (includes booking + account emails).
	 *
	 * @return array<string,string>
	 */
	public static function email_template_labels(): array {
		return array_merge(
			self::message_type_labels(),
			array(
				'admin_new_booking'                => __( 'Admin: new booking', 'appointdash' ),
				'admin_reschedule_request'         => __( 'Admin: reschedule request', 'appointdash' ),
				'booking_cancelled_admin'          => __( 'Admin: booking cancelled', 'appointdash' ),
				'customer_account_setup'           => __( 'Customer account setup', 'appointdash' ),
			)
		);
	}

	/**
	 * Notifications tab save handler — its own <form>, like Payments, so it must not run
	 * the general-tab validation over fields that were never posted.
	 */
	private function handle_notifications_save(): void {
		if ( ! current_user_can( 'appointdash_manage_settings' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
		}

		check_admin_referer( 'appointdash_settings_save', 'appointdash_settings_nonce' );

		$settings = array();
		$errors   = array();
		$tab      = 'notifications';


		if ( isset( $_POST['notification_channels'] ) && is_array( $_POST['notification_channels'] ) ) {
			// Saved separately: it is its own nested option, not a flat settings key.
			( new ChannelSettings() )->save( map_deep( wp_unslash( $_POST['notification_channels'] ), 'sanitize_text_field' ) );
		}

		if ( ! empty( $errors ) ) {
			set_transient( 'appointdash_settings_errors_' . get_current_user_id(), $errors, 30 );
			wp_safe_redirect( admin_url( 'admin.php?page=appointdash-settings&tab=' . $tab ) );
			exit;
		}

		if ( ! empty( $settings ) ) {
			$this->settings_repo->save( $settings );
		}

		set_transient( 'appointdash_settings_notice_' . get_current_user_id(), 'saved', 30 );
		wp_safe_redirect( admin_url( 'admin.php?page=appointdash-settings&tab=' . $tab ) );
		exit;
	}








	private function redirect_notifications_error( string $message ): void {
		set_transient( 'appointdash_settings_errors_' . get_current_user_id(), array( $message ), 30 );
		wp_safe_redirect( admin_url( 'admin.php?page=appointdash-settings&tab=notifications' ) );
		exit;
	}


	/**
	 * Creates a Stripe webhook endpoint via the API (requires the secret key already saved)
	 * instead of the admin copying the URL into the Stripe Dashboard by hand. The manual
	 * "Webhook signing secret" field stays editable either way — this just fills it in.
	 */
	public function handle_stripe_create_webhook(): void {
		if ( ! current_user_can( 'appointdash_manage_settings' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
		}

		check_admin_referer( 'appointdash_stripe_create_webhook' );

		$api = new StripeApi();
		if ( ! $api->is_configured() ) {
			$this->redirect_payments_error( __( 'Save a Stripe secret key before creating a webhook.', 'appointdash' ) );
		}

		$result = $api->sync_webhook_endpoint(
			rest_url( RestServiceProvider::NAMESPACE . '/stripe/webhook' ),
			array(
				'checkout.session.completed',
				'checkout.session.async_payment_succeeded',
				'checkout.session.async_payment_failed',
				'charge.refunded',
			)
		);

		if ( 'created' === $result['status'] ) {
			$this->settings_repo->save( array( 'stripe_webhook_secret_encrypted' => Encryption::encrypt( (string) $result['secret'] ) ) );
			$this->redirect_payments_tab( 'stripe_webhook_created' );
		}

		if ( 'exists' === $result['status'] ) {
			$this->redirect_payments_error( (string) ( $result['message'] ?? __( 'A webhook for this URL already exists in Stripe.', 'appointdash' ) ) );
		}

		$this->redirect_payments_error( (string) ( $result['message'] ?? __( 'Could not create the Stripe webhook.', 'appointdash' ) ) );
	}


	private function redirect_payments_tab( string $notice_code ): void {
		set_transient( 'appointdash_settings_notice_' . get_current_user_id(), $notice_code, 30 );
		wp_safe_redirect( admin_url( 'admin.php?page=appointdash-settings&tab=payments' ) );
		exit;
	}

	private function redirect_payments_error( string $message ): void {
		set_transient( 'appointdash_settings_errors_' . get_current_user_id(), array( $message ), 30 );
		wp_safe_redirect( admin_url( 'admin.php?page=appointdash-settings&tab=payments' ) );
		exit;
	}

	public function handle_holiday_save(): void {
		if ( ! isset( $_POST['appointdash_holiday_nonce'], $_POST['appointdash_holiday_save'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}

		if ( ! current_user_can( 'appointdash_manage_settings' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
		}

		check_admin_referer( 'appointdash_holiday_save', 'appointdash_holiday_nonce' );

		$exception_type = Sanitizer::status( sanitize_text_field( wp_unslash( $_POST['exception_type'] ?? 'day_off' ) ),
			array( 'day_off', 'blocked' ),
			'day_off'
		);
		$date           = sanitize_text_field( wp_unslash( $_POST['exception_date'] ?? '' ) );
		$end_date       = sanitize_text_field( wp_unslash( $_POST['exception_end_date'] ?? '' ) );
		$start_time     = Sanitizer::time( sanitize_text_field( wp_unslash( $_POST['exception_start_time'] ?? '00:00' ) ) );
		$end_time       = Sanitizer::time( sanitize_text_field( wp_unslash( $_POST['exception_end_time'] ?? '23:59' ) ) );
		$reason         = sanitize_text_field( wp_unslash( $_POST['exception_reason'] ?? '' ) );
		$timezone       = (string) $this->settings_repo->get( 'default_timezone', 'UTC' );

		$errors = Validator::required_string( $date, __( 'Start date', 'appointdash' ) );

		if ( 'day_off' === $exception_type ) {
			if ( '' === $end_date ) {
				$end_date = $date;
			}
			$errors        = array_merge( $errors, Validator::date_range( $date, $end_date ) );
			$starts_at_utc = DateTimeHelper::local_to_utc( $date . ' 00:00:00', $timezone );
			$ends_at_utc   = DateTimeHelper::local_to_utc( $end_date . ' 23:59:59', $timezone );
		} else {
			$starts_at_utc = DateTimeHelper::local_to_utc( $date . ' ' . substr( $start_time, 0, 5 ), $timezone );
			$ends_at_utc   = DateTimeHelper::local_to_utc( $date . ' ' . substr( $end_time, 0, 5 ), $timezone );
			$errors        = array_merge( $errors, Validator::time_range( $start_time, $end_time ) );
			$errors        = array_merge( $errors, Validator::datetime_range( $starts_at_utc, $ends_at_utc ) );
		}

		if ( ! empty( $errors ) ) {
			set_transient( 'appointdash_settings_errors_' . get_current_user_id(), $errors, 30 );
			wp_safe_redirect( admin_url( 'admin.php?page=appointdash-settings&tab=holidays' ) );
			exit;
		}

		$this->exception_repo->create(
			array(
				'owner_type'     => 'global',
				'owner_id'       => null,
				'exception_type' => $exception_type,
				'starts_at_utc'  => $starts_at_utc,
				'ends_at_utc'    => $ends_at_utc,
				'local_date'     => $date,
				'reason'         => $reason ?: null,
				'created_by'     => get_current_user_id(),
			)
		);

		set_transient( 'appointdash_settings_notice_' . get_current_user_id(), 'holiday_added', 30 );
		wp_safe_redirect( admin_url( 'admin.php?page=appointdash-settings&tab=holidays' ) );
		exit;
	}

	public function handle_holiday_delete(): void {
		if ( ! isset( $_POST['appointdash_holiday_delete_nonce'], $_POST['exception_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}

		if ( ! current_user_can( 'appointdash_manage_settings' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
		}

		check_admin_referer( 'appointdash_holiday_delete', 'appointdash_holiday_delete_nonce' );

		$this->exception_repo->delete_global( absint( $_POST['exception_id'] ) );
		set_transient( 'appointdash_settings_notice_' . get_current_user_id(), 'holiday_deleted', 30 );
		wp_safe_redirect( admin_url( 'admin.php?page=appointdash-settings&tab=holidays' ) );
		exit;
	}

	public function handle_email_templates_save(): void {
		if ( ! isset( $_POST['appointdash_email_templates_nonce'], $_POST['appointdash_email_templates_save'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}

		if ( ! current_user_can( 'appointdash_manage_settings' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
		}

		check_admin_referer( 'appointdash_email_templates_save', 'appointdash_email_templates_nonce' );

		$templates = isset( $_POST['templates'] ) && is_array( $_POST['templates'] )
			? map_deep( wp_unslash( $_POST['templates'] ), 'sanitize_textarea_field' )
			: array();
		if ( is_array( $templates ) ) {
			foreach ( $templates as $key => $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$this->email_templates->update_template(
					Sanitizer::text( (string) $key ),
					sanitize_text_field( wp_unslash( $row['subject'] ?? '' ) ),
					sanitize_textarea_field( wp_unslash( $row['body'] ?? '' ) ),
					! empty( $row['is_enabled'] )
				);
			}
		}

		set_transient( 'appointdash_settings_notice_' . get_current_user_id(), 'templates_saved', 30 );
		wp_safe_redirect( admin_url( 'admin.php?page=appointdash-settings&tab=emails' ) );
		exit;
	}








	public function render(): void {
		if ( ! current_user_can( 'appointdash_manage_settings' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage settings.', 'appointdash' ) );
		}

		$admin_post = wp_json_encode( admin_url( 'admin-post.php' ) );
		$settings_js = 'document.getElementById("exception_type")?.addEventListener("change",function(){var times=document.querySelector(".appointdash-holiday-times");if(times)times.style.display=this.value==="blocked"?"flex":"none";});'
			. 'document.querySelectorAll(".appointdash-detached-post-btn").forEach(function(btn){btn.addEventListener("click",function(){var form=document.createElement("form");form.method="post";form.action=' . $admin_post . ';form.style.display="none";'
			. 'var actionInput=document.createElement("input");actionInput.type="hidden";actionInput.name="action";actionInput.value=btn.getAttribute("data-post-action");form.appendChild(actionInput);'
			. 'var nonceInput=document.createElement("input");nonceInput.type="hidden";nonceInput.name="_wpnonce";nonceInput.value=btn.getAttribute("data-post-nonce");form.appendChild(nonceInput);'
			. 'document.body.appendChild(form);form.submit();});});';
		wp_add_inline_script( 'appointdash-admin', $settings_js );

		$errors = get_transient( 'appointdash_settings_errors_' . get_current_user_id() );
		delete_transient( 'appointdash_settings_errors_' . get_current_user_id() );

		$notice_code = get_transient( 'appointdash_settings_notice_' . get_current_user_id() );
		delete_transient( 'appointdash_settings_notice_' . get_current_user_id() );

		$success_notices = array(
			'saved'              => __( 'Settings saved.', 'appointdash' ),
			'holiday_added'      => __( 'Company holiday added.', 'appointdash' ),
			'holiday_deleted'    => __( 'Company holiday removed.', 'appointdash' ),
			'templates_saved'    => __( 'Email templates saved.', 'appointdash' ),
			'stripe_webhook_created' => __( 'Stripe webhook created and signing secret saved.', 'appointdash' ),
		);

		$error_notices = array(
		);

		$notice = '';
		if ( is_string( $notice_code ) && isset( $success_notices[ $notice_code ] ) ) {
			$notice = $success_notices[ $notice_code ];
		}
		if ( is_string( $notice_code ) && isset( $error_notices[ $notice_code ] ) ) {
			if ( ! is_array( $errors ) ) {
				$errors = array();
			}
			$errors[] = $error_notices[ $notice_code ];
		}

		$tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification
		$timezone = (string) $this->settings_repo->get( 'default_timezone', 'UTC' );
		$holidays = $this->exception_repo->get_global();
		$stripe_api = new StripeApi();

		View::render(
			'settings/form',
			array(
				'settings'        => $this->settings_repo->all(),
				'timezones'       => Timezone::choices(),
				'currencies'      => Currencies::options(),
				'notice'          => $notice,
				'errors'          => is_array( $errors ) ? $errors : array(),
				'tab'             => $tab,
				'holidays'        => $holidays,
				'timezone'        => $timezone,
				'email_templates'        => $this->email_templates->all(),
				'email_template_labels'  => self::email_template_labels(),
				'stripe' => array(
					'is_configured' => $stripe_api->is_configured(),
					'has_secret'    => '' !== $stripe_api->secret_key(),
					'has_webhook'   => '' !== $stripe_api->webhook_secret(),
					'webhook_url'   => rest_url( RestServiceProvider::NAMESPACE . '/stripe/webhook' ),
				),
				'channel_matrix'   => ( new ChannelSettings() )->all(),
				'channel_list'     => ChannelSettings::channels(),
				'sms_template_labels' => self::message_type_labels(),
				'notification_log' => ( new NotificationLogRepository() )->recent( 25 ),
			)
		);
	}
}
