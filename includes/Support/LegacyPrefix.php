<?php
/**
 * Kept so existing call sites stay valid.
 *
 * There are no released installs on an older prefix, so this does not copy
 * or alias anything.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * No-op prefix helper.
 */
final class LegacyPrefix {

	public static function migrate(): void {
	}

	public static function register_bridges(): void {
	}

	/**
	 * Previous admin page slugs are not redirected. New installs use the current slugs.
	 */
	public static function admin_page( string $page ): string {
		unset( $page );

		return '';
	}
}
