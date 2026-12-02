<?php
/**
 * Debug logger.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Writes plugin log lines when WP_DEBUG_LOG is enabled.
 */
final class Logger {

	public static function info( string $message, array $context = array() ): void {
		self::log( 'INFO', $message, $context );
	}

	public static function error( string $message, array $context = array() ): void {
		self::log( 'ERROR', $message, $context );
	}

	private static function log( string $level, string $message, array $context ): void {
		if ( ! ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) ) {
			return;
		}
		$line = sprintf( '[AppointDash][%s] %s', $level, $message );
		if ( ! empty( $context ) ) {
			$line .= ' ' . wp_json_encode( $context );
		}
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		error_log( $line );
	}
}
