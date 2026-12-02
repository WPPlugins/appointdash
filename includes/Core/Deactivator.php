<?php
/**
 * Plugin deactivation handler.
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
 * Runs on plugin deactivation.
 *
 * Deactivation must never delete business data; it only clears transient
 * runtime state such as scheduled events and rewrite rules.
 */
final class Deactivator {

	/**
	 * Deactivation entry point.
	 */
	public static function deactivate(): void {
		/**
		 * Fires during plugin deactivation, before rewrite rules are flushed.
		 */
		do_action( 'appointdash_deactivate' );

		$hooks = array(
			Cron::REMINDER_HOOK,
		);

		foreach ( $hooks as $hook ) {
			while ( $timestamp = wp_next_scheduled( $hook ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition
				wp_unschedule_event( $timestamp, $hook );
			}
		}

		flush_rewrite_rules();
	}
}
