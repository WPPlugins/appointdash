<?php
/**
 * Plugin activation handler.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

/**
 * Runs on plugin activation.
 *
 * Database schema installation and seeding are added in Phase 1.2.
 */
final class Activator {

	/**
	 * Activation entry point.
	 */
	public static function activate(): void {
		// Record the installed plugin version for future update checks.
		if ( false === get_option( 'appointdash_version' ) ) {
			add_option( 'appointdash_version', APPOINTDASH_VERSION );
		} else {
			update_option( 'appointdash_version', APPOINTDASH_VERSION );
		}

		// Create/upgrade tables and seed default data.
		Installer::install();

		// Register roles and capabilities.
		Capabilities::install();

		/**
		 * Fires during plugin activation, after baseline setup.
		 */
		do_action( 'appointdash_activate' );

		flush_rewrite_rules();
	}
}
