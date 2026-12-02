<?php
/**
 * Admin URL helpers.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds admin URLs with optional tab state.
 */
final class AdminUrl {

	/**
	 * Reads the active tab submitted with a tabbed admin form.
	 */
	public static function posted_tab(): string {
		if ( ! isset( $_POST['appointdash_active_tab'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return '';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		return self::sanitize_tab( sanitize_text_field( wp_unslash( $_POST['appointdash_active_tab'] ) ) );
	}

	/**
	 * Appends a tab query arg when a valid tab is provided.
	 */
	public static function with_tab( string $url, ?string $tab = null ): string {
		if ( null === $tab ) {
			$tab = self::posted_tab();
		}

		$tab = self::sanitize_tab( $tab );
		if ( '' === $tab ) {
			return $url;
		}

		return add_query_arg( 'tab', $tab, $url );
	}

	/**
	 * @param mixed $value Raw tab id.
	 */
	private static function sanitize_tab( mixed $value ): string {
		$tab = sanitize_key( (string) $value );
		if ( '' === $tab || 0 !== strpos( $tab, 'tab-' ) ) {
			return '';
		}

		return $tab;
	}
}
