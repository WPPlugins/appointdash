<?php
/**
 * Database schema definitions for all plugin tables.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Central registry of plugin table names and their dbDelta CREATE statements.
 */
final class Schema {

	/**
	 * Unprefixed table keys this plugin creates itself.
	 *
	 * @var string[]
	 */
	private const TABLES = array(
		'staff',
		'services',
		'locations',
		'staff_services',
		'location_staff',
		'location_services',
		'working_hours',
		'breaks',
		'availability_exceptions',
		'customers',
		'customer_tags',
		'customer_tag_map',
		'bookings',
		'booking_status_log',
		'email_templates',
		'email_log',
		'import_jobs',
		'payments',
		'notification_log',
		'activity_log',
	);

	/**
	 * Build the fully-qualified table name for a schema key.
	 *
	 * @param string $key Unprefixed table key, e.g. "bookings".
	 */
	public static function table_name( string $key ): string {
		global $wpdb;

		return $wpdb->prefix . 'appointdash_' . $key;
	}

	/**
	 * Return every fully-qualified plugin table name.
	 *
	 * @return string[]
	 */
	public static function table_names(): array {
		/**
		 * Unprefixed table keys this install should drop on uninstall.
		 *
		 * @param string[] $keys Table keys.
		 */
		$keys = apply_filters( 'appointdash_schema_table_keys', self::TABLES );

		return array_map(
			static fn ( string $key ): string => self::table_name( $key ),
			$keys
		);
	}

	/**
	 * Build the array of CREATE TABLE statements for dbDelta().
	 *
	 * @return string[]
	 */
	public static function get_create_statements(): array {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();

		$statements = array();

		$statements['staff'] = "CREATE TABLE " . self::table_name( 'staff' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  wp_user_id bigint(20) unsigned DEFAULT NULL,
  display_name varchar(190) NOT NULL DEFAULT '',
  email varchar(190) DEFAULT NULL,
  phone varchar(50) DEFAULT NULL,
  photo_id bigint(20) unsigned DEFAULT NULL,
  bio text DEFAULT NULL,
  status varchar(20) NOT NULL DEFAULT 'active',
  sort_order int(10) unsigned NOT NULL DEFAULT 0,
  created_at_utc datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  updated_at_utc datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY wp_user_id (wp_user_id),
  KEY email (email),
  KEY status (status)
) $charset_collate;";

		$statements['services'] = "CREATE TABLE " . self::table_name( 'services' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(190) NOT NULL DEFAULT '',
  slug varchar(190) NOT NULL DEFAULT '',
  description text DEFAULT NULL,
  photo_id bigint(20) unsigned DEFAULT NULL,
  duration_minutes int(10) unsigned NOT NULL DEFAULT 30,
  buffer_before_minutes int(10) unsigned NOT NULL DEFAULT 0,
  buffer_after_minutes int(10) unsigned NOT NULL DEFAULT 0,
  slot_interval_minutes int(10) unsigned NOT NULL DEFAULT 30,
  price_amount decimal(10,2) DEFAULT NULL,
  price_currency char(3) NOT NULL DEFAULT 'USD',
  deposit_type varchar(20) NOT NULL DEFAULT 'none',
  deposit_value decimal(10,2) NOT NULL DEFAULT 0.00,
  capacity int(10) unsigned NOT NULL DEFAULT 1,
  max_per_booking int(10) unsigned NOT NULL DEFAULT 1,
  is_virtual tinyint(1) NOT NULL DEFAULT 0,
  status varchar(20) NOT NULL DEFAULT 'active',
  sort_order int(10) unsigned NOT NULL DEFAULT 0,
  created_at_utc datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  updated_at_utc datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY slug (slug),
  KEY name (name),
  KEY status (status)
) $charset_collate;";

		$statements['locations'] = "CREATE TABLE " . self::table_name( 'locations' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(190) NOT NULL DEFAULT '',
  slug varchar(190) NOT NULL DEFAULT '',
  address_line_1 varchar(190) DEFAULT NULL,
  address_line_2 varchar(190) DEFAULT NULL,
  city varchar(100) DEFAULT NULL,
  state varchar(100) DEFAULT NULL,
  postal_code varchar(30) DEFAULT NULL,
  country varchar(2) DEFAULT NULL,
  timezone varchar(64) DEFAULT NULL,
  status varchar(20) NOT NULL DEFAULT 'active',
  sort_order int(10) unsigned NOT NULL DEFAULT 0,
  created_at_utc datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  updated_at_utc datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY slug (slug),
  KEY name (name),
  KEY status (status)
) $charset_collate;";

		$statements['staff_services'] = "CREATE TABLE " . self::table_name( 'staff_services' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  staff_id bigint(20) unsigned NOT NULL DEFAULT 0,
  service_id bigint(20) unsigned NOT NULL DEFAULT 0,
  status varchar(20) NOT NULL DEFAULT 'active',
  created_at_utc datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  updated_at_utc datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY staff_service (staff_id,service_id),
  KEY service_id (service_id)
) $charset_collate;";

		$statements['location_staff'] = "CREATE TABLE " . self::table_name( 'location_staff' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  location_id bigint(20) unsigned NOT NULL DEFAULT 0,
  staff_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at_utc datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  updated_at_utc datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY location_staff (location_id,staff_id),
  KEY staff_id (staff_id)
) $charset_collate;";

		$statements['location_services'] = "CREATE TABLE " . self::table_name( 'location_services' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  location_id bigint(20) unsigned NOT NULL DEFAULT 0,
  service_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at_utc datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  updated_at_utc datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY location_service (location_id,service_id),
  KEY service_id (service_id)
) $charset_collate;";

		$statements['working_hours'] = "CREATE TABLE " . self::table_name( 'working_hours' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  owner_type varchar(20) NOT NULL DEFAULT 'staff',
  owner_id bigint(20) unsigned NOT NULL DEFAULT 0,
  weekday tinyint(3) unsigned NOT NULL DEFAULT 0,
  start_time time NOT NULL DEFAULT '00:00:00',
  end_time time NOT NULL DEFAULT '00:00:00',
  timezone varchar(64) DEFAULT NULL,
  is_active tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY  (id),
  KEY owner (owner_type,owner_id),
  KEY weekday (weekday)
) $charset_collate;";

		$statements['breaks'] = "CREATE TABLE " . self::table_name( 'breaks' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  staff_id bigint(20) unsigned NOT NULL DEFAULT 0,
  weekday tinyint(3) unsigned NOT NULL DEFAULT 0,
  start_time time NOT NULL DEFAULT '00:00:00',
  end_time time NOT NULL DEFAULT '00:00:00',
  is_active tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY  (id),
  KEY staff_id (staff_id),
  KEY weekday (weekday)
) $charset_collate;";

		$statements['availability_exceptions'] = "CREATE TABLE " . self::table_name( 'availability_exceptions' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  owner_type varchar(20) NOT NULL DEFAULT 'staff',
  owner_id bigint(20) unsigned DEFAULT NULL,
  exception_type varchar(30) NOT NULL DEFAULT 'day_off',
  starts_at_utc datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  ends_at_utc datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  local_date date DEFAULT NULL,
  reason varchar(255) DEFAULT NULL,
  created_by bigint(20) unsigned DEFAULT NULL,
  created_at_utc datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY  (id),
  KEY owner (owner_type,owner_id),
  KEY exception_type (exception_type),
  KEY starts_at_utc (starts_at_utc),
  KEY ends_at_utc (ends_at_utc),
  KEY local_date (local_date)
) $charset_collate;";

		$statements['customers'] = "CREATE TABLE " . self::table_name( 'customers' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  wp_user_id bigint(20) unsigned DEFAULT NULL,
  first_name varchar(100) NOT NULL DEFAULT '',
  last_name varchar(100) DEFAULT NULL,
  email varchar(190) NOT NULL DEFAULT '',
  phone varchar(50) DEFAULT NULL,
  address_line_1 varchar(190) DEFAULT NULL,
  address_line_2 varchar(190) DEFAULT NULL,
  city varchar(100) DEFAULT NULL,
  state varchar(100) DEFAULT NULL,
  postal_code varchar(30) DEFAULT NULL,
  country char(2) DEFAULT NULL,
  timezone varchar(64) DEFAULT NULL,
  status varchar(20) NOT NULL DEFAULT 'active',
  notes text DEFAULT NULL,
  created_at_utc datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  updated_at_utc datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY wp_user_id (wp_user_id),
  KEY email (email),
  KEY status (status)
) $charset_collate;";

		$statements['customer_tags'] = "CREATE TABLE " . self::table_name( 'customer_tags' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(100) NOT NULL DEFAULT '',
  color varchar(20) DEFAULT NULL,
  created_at_utc datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY  (id),
  UNIQUE KEY name (name)
) $charset_collate;";

		$statements['customer_tag_map'] = "CREATE TABLE " . self::table_name( 'customer_tag_map' ) . " (
  customer_id bigint(20) unsigned NOT NULL DEFAULT 0,
  tag_id bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (customer_id,tag_id),
  KEY tag_id (tag_id)
) $charset_collate;";

		$statements['bookings'] = "CREATE TABLE " . self::table_name( 'bookings' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  public_uuid char(36) NOT NULL DEFAULT '',
  location_id bigint(20) unsigned DEFAULT NULL,
  service_id bigint(20) unsigned NOT NULL DEFAULT 0,
  staff_id bigint(20) unsigned NOT NULL DEFAULT 0,
  customer_id bigint(20) unsigned NOT NULL DEFAULT 0,
  status varchar(20) NOT NULL DEFAULT 'pending',
  starts_at_utc datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  ends_at_utc datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  customer_timezone varchar(64) DEFAULT NULL,
  staff_timezone varchar(64) DEFAULT NULL,
  duration_minutes int(10) unsigned NOT NULL DEFAULT 0,
  buffer_before_minutes int(10) unsigned NOT NULL DEFAULT 0,
  buffer_after_minutes int(10) unsigned NOT NULL DEFAULT 0,
  price_amount decimal(10,2) DEFAULT NULL,
  price_currency char(3) NOT NULL DEFAULT 'USD',
  payment_status varchar(30) NOT NULL DEFAULT 'unpaid',
  payment_method varchar(50) DEFAULT NULL,
  payment_reference varchar(190) DEFAULT NULL,
  seats int(10) unsigned NOT NULL DEFAULT 1,
  customer_note text DEFAULT NULL,
  admin_note text DEFAULT NULL,
  cancellation_reason text DEFAULT NULL,
  reschedule_requested_at_utc datetime DEFAULT NULL,
  proposed_starts_at_utc datetime DEFAULT NULL,
  proposed_ends_at_utc datetime DEFAULT NULL,
  cancelled_at_utc datetime DEFAULT NULL,
  cancelled_by bigint(20) unsigned DEFAULT NULL,
  approved_at_utc datetime DEFAULT NULL,
  approved_by bigint(20) unsigned DEFAULT NULL,
  created_by bigint(20) unsigned DEFAULT NULL,
  created_at_utc datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  updated_at_utc datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY public_uuid (public_uuid),
  KEY status_starts (status,starts_at_utc),
  KEY staff_time (staff_id,starts_at_utc,ends_at_utc),
  KEY service_time (service_id,starts_at_utc),
  KEY location_time (location_id,starts_at_utc),
  KEY customer_time (customer_id,starts_at_utc),
  KEY group_slot (service_id,staff_id,starts_at_utc,status)
) $charset_collate;";

		$statements['booking_status_log'] = "CREATE TABLE " . self::table_name( 'booking_status_log' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  booking_id bigint(20) unsigned NOT NULL DEFAULT 0,
  old_status varchar(20) DEFAULT NULL,
  new_status varchar(20) NOT NULL DEFAULT '',
  changed_by bigint(20) unsigned DEFAULT NULL,
  note text DEFAULT NULL,
  created_at_utc datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY  (id),
  KEY booking_id (booking_id),
  KEY new_status (new_status)
) $charset_collate;";

		$statements['email_templates'] = "CREATE TABLE " . self::table_name( 'email_templates' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  template_key varchar(100) NOT NULL DEFAULT '',
  subject varchar(255) NOT NULL DEFAULT '',
  body longtext NOT NULL,
  is_enabled tinyint(1) NOT NULL DEFAULT 1,
  updated_at_utc datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY template_key (template_key)
) $charset_collate;";

		$statements['email_log'] = "CREATE TABLE " . self::table_name( 'email_log' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  booking_id bigint(20) unsigned DEFAULT NULL,
  template_key varchar(100) NOT NULL DEFAULT '',
  recipient_email varchar(190) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL DEFAULT 'sent',
  error_message text DEFAULT NULL,
  sent_at_utc datetime DEFAULT NULL,
  created_at_utc datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY  (id),
  KEY booking_id (booking_id),
  KEY template_key (template_key),
  KEY recipient_email (recipient_email),
  KEY status (status)
) $charset_collate;";

		$statements['import_jobs'] = "CREATE TABLE " . self::table_name( 'import_jobs' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  import_type varchar(30) NOT NULL DEFAULT 'customers',
  filename varchar(255) DEFAULT NULL,
  status varchar(20) NOT NULL DEFAULT 'pending',
  total_rows int(10) unsigned NOT NULL DEFAULT 0,
  successful_rows int(10) unsigned NOT NULL DEFAULT 0,
  failed_rows int(10) unsigned NOT NULL DEFAULT 0,
  error_log longtext DEFAULT NULL,
  created_by bigint(20) unsigned DEFAULT NULL,
  created_at_utc datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY  (id),
  KEY import_type (import_type),
  KEY status (status)
) $charset_collate;";

		$statements['payments'] = "CREATE TABLE " . self::table_name( 'payments' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  booking_id bigint(20) unsigned NOT NULL DEFAULT 0,
  parent_payment_id bigint(20) unsigned DEFAULT NULL,
  gateway varchar(30) NOT NULL DEFAULT 'manual',
  type varchar(20) NOT NULL DEFAULT 'payment',
  status varchar(20) NOT NULL DEFAULT 'pending',
  amount decimal(10,2) NOT NULL DEFAULT 0.00,
  currency char(3) NOT NULL DEFAULT 'USD',
  context_type varchar(20) NOT NULL DEFAULT 'booking',
  context_id bigint(20) unsigned NOT NULL DEFAULT 0,
  external_id varchar(190) DEFAULT NULL,
  external_customer_id varchar(190) DEFAULT NULL,
  checkout_url varchar(500) DEFAULT NULL,
  meta longtext DEFAULT NULL,
  created_by bigint(20) unsigned DEFAULT NULL,
  created_at_utc datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  updated_at_utc datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY booking_id (booking_id),
  KEY parent_payment_id (parent_payment_id),
  KEY context (context_type,context_id),
  KEY gateway (gateway),
  KEY status (status),
  KEY external_id (external_id)
) $charset_collate;";

		// Milestone 07 Phase 7.3 — one log across every channel, including email, so
		// "what did we send this booking?" is a single query. The existing appointdash_email_log
		// is left in place for the email path that already writes to it.
		$statements['notification_log'] = "CREATE TABLE " . self::table_name( 'notification_log' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  booking_id bigint(20) unsigned DEFAULT NULL,
  channel varchar(20) NOT NULL DEFAULT 'sms',
  template_key varchar(100) NOT NULL DEFAULT '',
  recipient varchar(190) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL DEFAULT 'sent',
  error_message text DEFAULT NULL,
  provider_message_id varchar(190) DEFAULT NULL,
  sent_at_utc datetime DEFAULT NULL,
  created_at_utc datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY  (id),
  KEY booking_id (booking_id),
  KEY channel (channel),
  KEY template_key (template_key),
  KEY status (status),
  KEY booking_channel_template (booking_id,channel,template_key)
) $charset_collate;";

		// Milestone 08 Phase 8.7 — admin / manager / agent activity trail.
		$statements['activity_log'] = "CREATE TABLE " . self::table_name( 'activity_log' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  actor_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  actor_role varchar(60) NOT NULL DEFAULT '',
  action varchar(80) NOT NULL DEFAULT '',
  object_type varchar(40) NOT NULL DEFAULT '',
  object_id bigint(20) unsigned NOT NULL DEFAULT 0,
  summary varchar(255) NOT NULL DEFAULT '',
  meta_json longtext DEFAULT NULL,
  created_at_utc datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY  (id),
  KEY actor_user_id (actor_user_id),
  KEY action (action),
  KEY object_lookup (object_type,object_id),
  KEY created_at_utc (created_at_utc)
) $charset_collate;";

		/**
		 * Tables added by an optional package. This plugin creates only its own.
		 *
		 * @param array<string,string> $statements Table key => CREATE TABLE SQL.
		 * @param string               $charset_collate Charset clause for dbDelta.
		 */
		$statements = apply_filters( 'appointdash_schema_statements', $statements, $charset_collate );

		return array_values( $statements );
	}
}
