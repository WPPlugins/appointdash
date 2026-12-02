<?php
/**
 * Simple PSR-4 style autoloader for the AmtekBooking namespace.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Maps the AmtekBooking\ namespace to the includes/ directory.
 */
final class Autoloader {

	private const NAMESPACE_PREFIX = 'AmtekBooking\\';

	/**
	 * Register the autoloader with SPL.
	 */
	public static function register(): void {
		spl_autoload_register( array( self::class, 'load' ) );
	}

	/**
	 * Resolve a fully-qualified class name to a file and require it.
	 *
	 * @param string $class_name Fully-qualified class name.
	 */
	public static function load( string $class_name ): void {
		if ( 0 !== strpos( $class_name, self::NAMESPACE_PREFIX ) ) {
			return;
		}

		$relative = substr( $class_name, strlen( self::NAMESPACE_PREFIX ) );
		$relative = str_replace( '\\', DIRECTORY_SEPARATOR, $relative );
		$file     = APPOINTDASH_INCLUDES_DIR . $relative . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}
