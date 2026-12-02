<?php
/**
 * AppointDash data removal when the plugin is deleted.
 *
 * Business data is only removed when uninstall is explicitly authorized,
 * either via the APPOINTDASH_REMOVE_ALL_DATA constant or the plugin setting
 * `delete_data_on_uninstall`. Otherwise tables and options are preserved.
 *
 * Some distributions cannot ship uninstall.php, and call this from
 * the SDK after_uninstall hook. The free package calls it from
 * register_uninstall_hook().
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Core;

use AmtekBooking\Database\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Uninstall {

	/**
	 * Drop plugin data when the site owner allowed it.
	 */
	public static function run(): void {
		// uninstall.php is the only path where WordPress defines WP_UNINSTALL_PLUGIN.
		// Hook uninstalls fire pre_uninstall_plugin and leave that constant unset.
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) && ! did_action( 'pre_uninstall_plugin' ) ) {
			return;
		}

		if ( ! self::should_remove_data() ) {
			return;
		}

		global $wpdb;

		if ( class_exists( Schema::class ) ) {
			foreach ( Schema::table_names() as $table ) {
				// Table names come from the schema allow-list, not from user input.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
			}
		}

		foreach ( self::option_names() as $option ) {
			delete_option( $option );
		}

		if ( class_exists( Capabilities::class ) ) {
			Capabilities::remove();
		} elseif ( get_role( 'appointdash_staff' ) ) {
			remove_role( 'appointdash_staff' );
		}
	}

	/**
	 * Whether the operator authorized full data removal.
	 */
	private static function should_remove_data(): bool {
		if ( defined( 'APPOINTDASH_REMOVE_ALL_DATA' ) && APPOINTDASH_REMOVE_ALL_DATA ) {
			return true;
		}

		$settings = get_option( 'appointdash_settings' );

		return is_array( $settings ) && ! empty( $settings['delete_data_on_uninstall'] );
	}

	/**
	 * Plugin options removed with the tables.
	 *
	 * @return string[]
	 */
	private static function option_names(): array {
		return array(
			'appointdash_settings',
			'appointdash_version',
			'appointdash_db_version',
			'appointdash_secret_key',
			'appointdash_migrated_customer_hide_meta_v1',
			'appointdash_migrated_shortcode_slug_v110',
			'appointdash_retired_notification_template_switch',
		);
	}
}
