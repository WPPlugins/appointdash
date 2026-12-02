<?php
/**
 * Database installer, seeder, and migration runner.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Core;

use AmtekBooking\Database\Schema;
use AmtekBooking\Support\ThemeColor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange

/**
 * Creates tables, seeds default data, and tracks the schema version.
 */
final class Installer {

	/**
	 * Option key holding the installed database schema version.
	 */
	private const DB_VERSION_OPTION = 'appointdash_db_version';

	/**
	 * Option key holding the plugin settings array.
	 */
	private const SETTINGS_OPTION = 'appointdash_settings';

	/**
	 * Run the full installation routine.
	 *
	 * Safe to call repeatedly; dbDelta and the seeders are idempotent.
	 */
	public static function install(): void {
		self::create_tables();
		self::seed_email_templates();
		self::fix_email_template_copy();
		self::seed_settings();
		self::migrate_default_shortcode_slug();
		self::migrate_default_timezone();
		self::migrate_customer_wp_roles();
		self::migrate_default_theme_colors();

		update_option( self::DB_VERSION_OPTION, APPOINTDASH_DB_VERSION );

		$names = Schema::table_names();
		sort( $names );
		update_option( 'appointdash_schema_fingerprint', hash( 'sha256', implode( "\n", $names ) ), false );

		/**
		 * Fires after the installer has created tables and seeded defaults.
		 */
		do_action( 'appointdash_installed' );
	}

	/**
	 * Run the installer only when the stored schema version is out of date.
	 */
	public static function maybe_upgrade(): void {
		// Keep custom roles/caps in sync on upgrades without requiring reactivation.
		Capabilities::install();
		self::migrate_customer_wp_roles();
		self::migrate_default_shortcode_slug();

		$installed = get_option( self::DB_VERSION_OPTION );

		if ( APPOINTDASH_DB_VERSION === $installed && self::schema_is_current() ) {
			return;
		}

		self::install();
	}

	/**
	 * Create any tables this package should have, even when the schema version
	 * option was already written by an earlier package.
	 */
	public static function ensure_schema(): void {
		if ( self::schema_is_current() && get_option( self::DB_VERSION_OPTION ) === APPOINTDASH_DB_VERSION ) {
			return;
		}

		self::install();
	}

	/**
	 * True when the stored table list matches the tables this package registers.
	 */
	private static function schema_is_current(): bool {
		$names = Schema::table_names();
		sort( $names );

		return hash( 'sha256', implode( "\n", $names ) ) === (string) get_option( 'appointdash_schema_fingerprint', '' );
	}

	/**
	 * Create or update all plugin tables via dbDelta().
	 */
	private static function create_tables(): void {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		foreach ( Schema::get_create_statements() as $statement ) {
			dbDelta( $statement );
		}
	}

	/**
	 * Insert default email templates without overwriting customized ones.
	 */
	private static function seed_email_templates(): void {
		global $wpdb;

		$table = Schema::table_name( 'email_templates' );
		$now   = gmdate( 'Y-m-d H:i:s' );

		foreach ( self::default_email_templates() as $key => $template ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
			$exists = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT id FROM %i WHERE template_key = %s',
					$table,
					$key
				)
			);

			if ( $exists ) {
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->insert(
				$table,
				array(
					'template_key'   => $key,
					'subject'        => $template['subject'],
					'body'           => $template['body'],
					'is_enabled'     => 1,
					'updated_at_utc' => $now,
				),
				array( '%s', '%s', '%s', '%d', '%s' )
			);
		}
	}

	/**
	 * One-time copy fixes for seeded templates that shipped with wrong wording.
	 */
	private static function fix_email_template_copy(): void {
		global $wpdb;

		if ( get_option( 'appointdash_fixed_cancel_emails_v2' ) ) {
			return;
		}

		$table    = Schema::table_name( 'email_templates' );
		$defaults = self::default_email_templates();
		$now      = gmdate( 'Y-m-d H:i:s' );

		$admin = $defaults['booking_cancelled_admin'] ?? null;
		if ( $admin ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
			$row = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT id, subject FROM %i WHERE template_key = %s',
					$table,
					'booking_cancelled_admin'
				)
			);

			// Only replace the known bad default (customer-facing subject), not custom admin edits.
			if ( $row && 'Your booking has been cancelled' === (string) $row->subject ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->update(
					$table,
					array(
						'subject'        => $admin['subject'],
						'body'           => $admin['body'],
						'updated_at_utc' => $now,
					),
					array( 'id' => (int) $row->id ),
					array( '%s', '%s', '%s' ),
					array( '%d' )
				);
			}
		}

		$customer = $defaults['booking_cancelled_customer'] ?? null;
		if ( $customer ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
			$row = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT id, body FROM %i WHERE template_key = %s',
					$table,
					'booking_cancelled_customer'
				)
			);

			$old_body = "Hi {customer_name},\n\nYour booking for {service} on {date} at {time} has been cancelled as requested.\n\n{business_name}";

			if ( $row && (string) $row->body === $old_body ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->update(
					$table,
					array(
						'body'           => $customer['body'],
						'updated_at_utc' => $now,
					),
					array( 'id' => (int) $row->id ),
					array( '%s', '%s' ),
					array( '%d' )
				);
			}
		}

		update_option( 'appointdash_fixed_cancel_emails_v2', '1', false );
	}

	/**
	 * Seed default settings, preserving any existing operator values.
	 */
	private static function seed_settings(): void {
		$defaults = self::default_settings();
		$existing = get_option( self::SETTINGS_OPTION );

		if ( ! is_array( $existing ) ) {
			add_option( self::SETTINGS_OPTION, $defaults );
			return;
		}

		// Add only missing keys so plugin updates never clobber saved settings.
		$merged = array_merge( $defaults, $existing );

		if ( $merged !== $existing ) {
			update_option( self::SETTINGS_OPTION, $merged );
		}
	}

	/**
	 * Default plugin settings.
	 *
	 * @return array<string,mixed>
	 */
	public static function default_settings(): array {
		return array(
			'business_name'                => get_bloginfo( 'name' ),
			'business_email'               => get_bloginfo( 'admin_email' ),
			'admin_notification_email'     => get_bloginfo( 'admin_email' ),
			'theme_color'                  => '#1e3a8a',
			'sidebar_bg_color'             => '#0ea5e9',
			'banner_bg_color'              => '#0284c7',
			'sidebar_text_color'           => '#000000',
			'sidebar_brand_text_color'     => '#000000',
			'sidebar_icon_color'           => '#000000',
			'widget_step_order'            => array( 'location', 'service', 'staff', 'datetime' ),
			'google_places_api_key'        => '',
			'default_timezone'             => self::default_timezone_string(),
			'default_currency'             => 'USD',
			'shortcode_slug'               => 'appointdash_booking_widget',
			'cancellation_cutoff_hours'    => 24,
			'booking_approval_mode'        => 'manual',
			'agent_can_add_customers'      => 0,
			'label_location_singular'      => 'Location',
			'label_location_plural'        => 'Locations',
			'label_service_singular'       => 'Service',
			'label_service_plural'         => 'Services',
			'label_staff_singular'         => 'Staff',
			'label_staff_plural'           => 'Staff',
			'spam_honeypot_enabled'        => 1,
			'spam_rate_limit_enabled'      => 1,
			'conversion_tracking_code'     => '',
			'reminder_hours_before'        => 24,
			'customer_payment_required'        => 0,
			'payment_return_url'               => '',
			'stripe_enabled'                   => 1,
			'stripe_mode'                      => 'test',
			'stripe_publishable_key'           => '',
			'stripe_secret_key_encrypted'      => '',
			'stripe_webhook_secret_encrypted'  => '',
			'notification_channels'            => array(),
			'week_starts_on'               => (int) get_option( 'start_of_week', 1 ),
			'date_format'                  => (string) get_option( 'date_format', 'F j, Y' ),
			'time_format'                  => (string) get_option( 'time_format', 'g:i A' ),
			'delete_data_on_uninstall'     => 0,
		);
	}

	/**
	 * Resolve the default business timezone for new installs.
	 */
	private static function default_timezone_string(): string {
		return 'America/New_York';
	}

	/**
	 * Show the prefixed booking shortcode in Settings. Sites still on the old default
	 * tag are updated once; a custom tag is left as saved. [booking_widget] stays registered.
	 */
	private static function migrate_default_shortcode_slug(): void {
		if ( get_option( 'appointdash_migrated_shortcode_slug_v110' ) ) {
			return;
		}

		$existing = get_option( self::SETTINGS_OPTION );
		if ( is_array( $existing ) ) {
			$current = (string) ( $existing['shortcode_slug'] ?? '' );
			if ( '' === $current || 'booking_widget' === $current ) {
				$existing['shortcode_slug'] = 'appointdash_booking_widget';
				update_option( self::SETTINGS_OPTION, $existing );
			}
		}

		update_option( 'appointdash_migrated_shortcode_slug_v110', '1', false );
	}

	/**
	 * Ensure the saved plugin default timezone is America/New_York when missing or UTC.
	 */
	private static function migrate_default_timezone(): void {
		$existing = get_option( self::SETTINGS_OPTION );
		if ( ! is_array( $existing ) ) {
			return;
		}

		$current = (string) ( $existing['default_timezone'] ?? '' );
		if ( '' === $current || 'UTC' === $current ) {
			$existing['default_timezone'] = 'America/New_York';
			update_option( self::SETTINGS_OPTION, $existing );
		}
	}

	/**
	 * Flag subscriber-only customer logins for Users-list hiding (role stays subscriber).
	 * Also converts any brief appointdash_customer role assignments back to subscriber.
	 */
	private static function migrate_customer_wp_roles(): void {
		if ( get_option( 'appointdash_migrated_customer_hide_meta_v1' ) ) {
			// Still clear hide flags off staff/managers (safe, cheap).
			self::clear_hide_flag_from_staff_users();
			return;
		}

		Capabilities::install();

		global $wpdb;
		$table = Schema::table_name( 'customers' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$ids = $wpdb->get_col(
			$wpdb->prepare( 'SELECT DISTINCT wp_user_id FROM %i
			WHERE wp_user_id IS NOT NULL AND wp_user_id > 0', $table )
		);

		if ( is_array( $ids ) ) {
			foreach ( $ids as $user_id ) {
				Capabilities::mark_portal_customer( (int) $user_id );
			}
		}

		// Anyone still on the rolled-back role (even without a customer row).
		$legacy = get_users(
			array(
				'role'   => 'appointdash_customer',
				'fields' => 'ID',
			)
		);
		foreach ( $legacy as $user_id ) {
			$user = get_userdata( (int) $user_id );
			if ( $user ) {
				$user->set_role( 'subscriber' );
				Capabilities::mark_portal_customer( (int) $user_id );
			}
		}

		self::clear_hide_flag_from_staff_users();

		update_option( 'appointdash_migrated_customer_hide_meta_v1', '1', false );
		delete_option( 'appointdash_migrated_customer_roles_v1' );
	}

	/**
	 * Agents/Managers must never carry the portal hide flag.
	 */
	private static function clear_hide_flag_from_staff_users(): void {
		foreach ( array( Capabilities::STAFF_ROLE, Capabilities::MANAGER_ROLE ) as $role ) {
			$users = get_users(
				array(
					'role'   => $role,
					'fields' => 'ID',
				)
			);
			foreach ( $users as $user_id ) {
				delete_user_meta( (int) $user_id, Capabilities::USER_META_HIDE_FROM_USERS );
			}
		}
	}

	/**
	 * Soft-migrate stock teal/slate colors to navy brand + sky menu when unchanged.
	 */
	private static function migrate_default_theme_colors(): void {
		if ( get_option( 'appointdash_migrated_theme_colors_navy_sky' ) ) {
			return;
		}

		$existing = get_option( self::SETTINGS_OPTION );
		if ( ! is_array( $existing ) ) {
			update_option( 'appointdash_migrated_theme_colors_navy_sky', '1', false );
			return;
		}

		$changed = false;

		if ( '#0f766e' === strtolower( trim( (string) ( $existing['theme_color'] ?? '' ) ) ) ) {
			$existing['theme_color'] = ThemeColor::DEFAULT;
			$changed                 = true;
		}

		$sidebar = strtolower( trim( (string) ( $existing['sidebar_bg_color'] ?? '' ) ) );
		if ( '' === $sidebar || '#0f172a' === $sidebar ) {
			$existing['sidebar_bg_color'] = ThemeColor::DEFAULT_SIDEBAR_BG;
			$changed                      = true;
		}

		$banner = strtolower( trim( (string) ( $existing['banner_bg_color'] ?? '' ) ) );
		if ( '' === $banner || '#0f172a' === $banner ) {
			$existing['banner_bg_color'] = ThemeColor::DEFAULT_BANNER_BG;
			$changed                     = true;
		}

		if ( $changed ) {
			update_option( self::SETTINGS_OPTION, $existing );
		}

		update_option( 'appointdash_migrated_theme_colors_navy_sky', '1', false );
	}

	/**
	 * Default SMS bodies keyed by template_key.
	 *
	 * The keys deliberately match the email templates, so one message type ("booking
	 * approved") reads the same across channels. Bodies are kept to roughly one SMS
	 * segment — an SMS is billed per 160 characters, unlike an email.
	 *
	 * @return array<string,string>
	 */
	private static function default_sms_templates(): array {
		return array(
			'booking_received'           => __( '{business_name}: we received your request for {service} with {staff} on {date} at {time}. We will text you once it is confirmed. {meeting_link}', 'appointdash' ),
			'booking_approved'           => __( '{business_name}: your {service} with {staff} on {date} at {time} is confirmed. See you then. {meeting_link}', 'appointdash' ),
			'booking_rejected'           => __( '{business_name}: we could not confirm your {service} with {staff} for {date} at {time}. Please contact us to rebook.', 'appointdash' ),
			'booking_cancelled_customer' => __( '{business_name}: your {service} with {staff} on {date} at {time} has been cancelled.', 'appointdash' ),
			'booking_rescheduled'        => __( '{business_name}: your {service} with {staff} has moved to {date} at {time}. {meeting_link}', 'appointdash' ),
			'appointment_reminder'       => __( '{business_name}: reminder — {service} with {staff} on {date} at {time}. {meeting_link}', 'appointdash' ),
		);
	}

	/**
	 * Default email templates keyed by template_key.
	 *
	 * Bodies use {placeholder} tokens resolved by EmailTemplateRenderer.
	 *
	 * @return array<string,array{subject:string,body:string}>
	 */
	private static function default_email_templates(): array {
		return array(
			'booking_received'                 => array(
				'subject' => __( 'We received your booking request', 'appointdash' ),
				'body'    => __( "Hi {customer_name},\n\nThank you for your booking request for {service} with {staff} on {date} at {time}.\n\nYour request is pending review. We will email you once it is confirmed.\n\n{meeting_link}\n{business_name}", 'appointdash' ),
			),
			'admin_new_booking'                => array(
				'subject' => __( 'New booking request received', 'appointdash' ),
				'body'    => __( "A new booking request has been submitted.\n\nCustomer: {customer_name}\nService: {service}\nStaff: {staff}\nWhen: {date} at {time}\n\n{meeting_link}\nReview it in the admin dashboard.", 'appointdash' ),
			),
			'booking_approved'                 => array(
				'subject' => __( 'Your booking is confirmed', 'appointdash' ),
				'body'    => __( "Hi {customer_name},\n\nYour booking for {service} with {staff} on {date} at {time} has been confirmed.\n\n{meeting_link}\nWe look forward to seeing you.\n\n{business_name}", 'appointdash' ),
			),
			'booking_rejected'                 => array(
				'subject' => __( 'Your booking request could not be approved', 'appointdash' ),
				'body'    => __( "Hi {customer_name},\n\nUnfortunately we are unable to confirm your booking for {service} with {staff} on {date} at {time}.\n\nPlease contact us or try another time.\n\n{business_name}", 'appointdash' ),
			),
			'booking_cancelled_customer'       => array(
				'subject' => __( 'Your booking has been cancelled', 'appointdash' ),
				'body'    => __( "Hi {customer_name},\n\nYour booking for {service} with {staff} on {date} at {time} has been cancelled.\n\n{series_note}\n\n{business_name}", 'appointdash' ),
			),
			'booking_cancelled_admin'          => array(
				'subject' => __( 'Booking cancelled', 'appointdash' ),
				'body'    => __( "A booking has been cancelled.\n\nCustomer: {customer_name}\nService: {service}\nStaff: {staff}\nWhen: {date} at {time}\n\nReview it in the admin dashboard.\n\n{business_name}", 'appointdash' ),
			),
			'appointment_reminder'             => array(
				'subject' => __( 'Reminder: your upcoming appointment', 'appointdash' ),
				'body'    => __( "Hi {customer_name},\n\nThis is a reminder for your appointment for {service} with {staff} on {date} at {time}.\n\n{meeting_link}\nWe look forward to seeing you.\n\n{business_name}", 'appointdash' ),
			),
			'admin_reschedule_request'         => array(
				'subject' => __( 'Reschedule request pending approval', 'appointdash' ),
				'body'    => __( "A customer has requested to reschedule a booking.\n\nCustomer: {customer_name}\nService: {service}\nStaff: {staff}\nCurrent: {date} at {time}\nRequested: {new_date} at {new_time}\n\nReview and approve or reject it in the admin dashboard.", 'appointdash' ),
			),
			'booking_rescheduled'              => array(
				'subject' => __( 'Your booking has been rescheduled', 'appointdash' ),
				'body'    => __( "Hi {customer_name},\n\nYour booking for {service} with {staff} has been rescheduled to {date} at {time}.\n\n{meeting_link}\nWe look forward to seeing you.\n\n{business_name}", 'appointdash' ),
			),
			'customer_account_setup'           => array(
				'subject' => __( 'Set up your account at {business_name}', 'appointdash' ),
				'body'    => __( "Hi {customer_name},\n\nAn account has been created for you at {business_name}.\n\nUse the link below to choose your password and access your bookings:\n{set_password_url}\n\nIf you did not expect this email, you can ignore it.\n\n{business_name}", 'appointdash' ),
			),
		);
	}
}

// phpcs:enable WordPress.DB.DirectDatabaseQuery.SchemaChange
